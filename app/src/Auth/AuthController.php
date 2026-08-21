<?php

declare(strict_types=1);

namespace App\Auth;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;

class AuthController
{
    public function login(Request $request): Response
    {
        $email = trim((string) ($request->body['email'] ?? ''));
        $motDePasse = (string) ($request->body['mot_de_passe'] ?? '');

        if ($email === '' || $motDePasse === '') {
            return new Response(['erreur' => 'Email et mot de passe requis'], 422);
        }

        $stmt = Database::connection()->prepare(
            'SELECT id, email, nom_affiche, est_root, mot_de_passe_hash FROM utilisateurs
             WHERE email = :email AND actif = TRUE'
        );
        $stmt->execute(['email' => $email]);
        $utilisateur = $stmt->fetch();

        if ($utilisateur === false || !password_verify($motDePasse, $utilisateur['mot_de_passe_hash'])) {
            return new Response(['erreur' => 'Identifiants invalides'], 401);
        }

        $jeton = SessionManager::creer((int) $utilisateur['id']);

        return new Response([
            'jeton' => $jeton,
            'utilisateur' => [
                'id' => (int) $utilisateur['id'],
                'email' => $utilisateur['email'],
                'nom_affiche' => $utilisateur['nom_affiche'],
                'est_root' => (bool) $utilisateur['est_root'],
            ],
        ]);
    }

    public function logout(Request $request): Response
    {
        $jeton = $request->bearerToken();
        if ($jeton !== null) {
            SessionManager::revoquer($jeton);
        }

        return new Response(['ok' => true]);
    }

    public function me(Request $request): Response
    {
        return new Response(['utilisateur' => $request->utilisateur]);
    }

    // Self-service : chaque compte (y compris root) change son propre mot de
    // passe en confirmant l'ancien. Distinct de AccountController::update
    // (root modifiant un autre compte) — ici on vérifie l'ancien mot de passe
    // plutôt que de faire confiance à la permission d'administration.
    public function changerMotDePasse(Request $request): Response
    {
        $ancien = (string) ($request->body['ancien_mot_de_passe'] ?? '');
        $nouveau = (string) ($request->body['nouveau_mot_de_passe'] ?? '');

        if ($nouveau === '' || strlen($nouveau) < 8) {
            return new Response(['erreur' => 'Le nouveau mot de passe doit faire au moins 8 caractères'], 422);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT mot_de_passe_hash FROM utilisateurs WHERE id = :id');
        $stmt->execute(['id' => $request->utilisateur['id']]);
        $hashActuel = $stmt->fetchColumn();

        if ($hashActuel === false || !password_verify($ancien, $hashActuel)) {
            return new Response(['erreur' => 'Mot de passe actuel incorrect'], 401);
        }

        $pdo->prepare('UPDATE utilisateurs SET mot_de_passe_hash = :hash WHERE id = :id')->execute([
            'hash' => password_hash($nouveau, PASSWORD_DEFAULT),
            'id' => $request->utilisateur['id'],
        ]);

        return new Response(['ok' => true]);
    }
}
