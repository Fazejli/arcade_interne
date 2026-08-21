<?php

declare(strict_types=1);

namespace App\Auth;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;
use PDO;
use PDOException;

// Gestion des comptes (max 5, permissions granulaires) — réservée à root.
// Le compte root lui-même n'est jamais listé comme configurable ici.
class AccountController
{
    private const MAX_COMPTES = 5;

    private const PERMISSIONS_CONNUES = [
        'ecrire_scripts',
        'commenter',
        'editer_charte',
        'gerer_planning',
        'editer_lien_frameio',
        'deposer_video',
        'consulter_blocs',
        'envoyer_message',
    ];

    // Pré-remplissage à la création ; root ajuste librement ensuite.
    private const MODELES = [
        'monteur' => [
            'commenter' => true,
            'gerer_planning' => true,
            'deposer_video' => true,
            'consulter_blocs' => true,
        ],
        'user' => [
            'ecrire_scripts' => true,
            'commenter' => true,
            'editer_charte' => true,
            'gerer_planning' => true,
            'editer_lien_frameio' => true,
            'consulter_blocs' => true,
        ],
    ];

    // Annuaire minimal (id/nom/email des comptes actifs) — utilisé pour
    // choisir un destinataire de message sans exposer la gestion complète
    // des comptes (réservée à root, voir list()/show()).
    public function annuaire(Request $request): Response
    {
        $comptes = Database::connection()
            ->query('SELECT id, nom_affiche, email FROM utilisateurs WHERE actif = TRUE ORDER BY nom_affiche')
            ->fetchAll();

        return new Response(['comptes' => $comptes]);
    }

    public function list(Request $request): Response
    {
        $pdo = Database::connection();
        $comptes = $pdo->query(
            'SELECT id, email, nom_affiche, est_root, actif, cree_le FROM utilisateurs ORDER BY cree_le'
        )->fetchAll();

        foreach ($comptes as &$compte) {
            $compte = $this->formate($pdo, $compte);
        }

        return new Response(['comptes' => $comptes]);
    }

    public function show(Request $request): Response
    {
        $pdo = Database::connection();
        $compte = $this->trouver($pdo, (int) $request->params['id']);

        if ($compte === null) {
            return new Response(['erreur' => 'Compte introuvable'], 404);
        }

        return new Response(['compte' => $this->formate($pdo, $compte)]);
    }

    public function create(Request $request): Response
    {
        $pdo = Database::connection();

        $total = (int) $pdo->query('SELECT COUNT(*) FROM utilisateurs')->fetchColumn();
        if ($total >= self::MAX_COMPTES) {
            return new Response(['erreur' => 'Limite de ' . self::MAX_COMPTES . ' comptes atteinte'], 422);
        }

        $email = trim((string) ($request->body['email'] ?? ''));
        $motDePasse = (string) ($request->body['mot_de_passe'] ?? '');
        $nomAffiche = trim((string) ($request->body['nom_affiche'] ?? ''));
        $modele = (string) ($request->body['modele'] ?? 'user');

        if ($email === '' || $motDePasse === '' || $nomAffiche === '') {
            return new Response(['erreur' => 'Email, mot de passe et nom sont requis'], 422);
        }

        $permissions = self::MODELES[$modele] ?? [];
        foreach ((array) ($request->body['permissions'] ?? []) as $cle => $autorise) {
            if (in_array($cle, self::PERMISSIONS_CONNUES, true)) {
                $permissions[$cle] = (bool) $autorise;
            }
        }

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO utilisateurs (email, mot_de_passe_hash, nom_affiche, est_root, actif)
                 VALUES (:email, :hash, :nom, FALSE, TRUE)'
            );
            $stmt->execute([
                'email' => $email,
                'hash' => password_hash($motDePasse, PASSWORD_DEFAULT),
                'nom' => $nomAffiche,
            ]);
            $utilisateurId = (int) $pdo->lastInsertId();

            $this->enregistrerPermissions($pdo, $utilisateurId, $permissions);

            $pdo->commit();
        } catch (PDOException $e) {
            $pdo->rollBack();
            if ((int) $e->errorInfo[1] === 1062) {
                return new Response(['erreur' => 'Cet email est déjà utilisé'], 422);
            }
            throw $e;
        }

        return new Response(['id' => $utilisateurId], 201);
    }

    public function update(Request $request): Response
    {
        $pdo = Database::connection();
        $compte = $this->trouver($pdo, (int) $request->params['id']);

        if ($compte === null) {
            return new Response(['erreur' => 'Compte introuvable'], 404);
        }

        $estRoot = (bool) $compte['est_root'];

        // Le compte root peut changer son propre nom/mot de passe, mais ses
        // permissions (bypass total) et son activation ne sont pas configurables :
        // le désactiver couperait tout accès admin à l'outil.
        if ($estRoot && (isset($request->body['actif']) || isset($request->body['permissions']))) {
            return new Response(['erreur' => "Le statut et les permissions du compte root ne sont pas configurables"], 422);
        }

        $champs = [];
        $valeurs = ['id' => $compte['id']];

        if (isset($request->body['nom_affiche'])) {
            $champs[] = 'nom_affiche = :nom_affiche';
            $valeurs['nom_affiche'] = (string) $request->body['nom_affiche'];
        }
        if (isset($request->body['actif'])) {
            $champs[] = 'actif = :actif';
            $valeurs['actif'] = (int) (bool) $request->body['actif'];
        }
        if (!empty($request->body['mot_de_passe'])) {
            $champs[] = 'mot_de_passe_hash = :hash';
            $valeurs['hash'] = password_hash((string) $request->body['mot_de_passe'], PASSWORD_DEFAULT);
        }

        if ($champs !== []) {
            $pdo->prepare('UPDATE utilisateurs SET ' . implode(', ', $champs) . ' WHERE id = :id')
                ->execute($valeurs);
        }

        if (!$estRoot && isset($request->body['permissions']) && is_array($request->body['permissions'])) {
            $this->enregistrerPermissions($pdo, (int) $compte['id'], $request->body['permissions']);
        }

        return new Response(['ok' => true]);
    }

    public function delete(Request $request): Response
    {
        $pdo = Database::connection();
        $compte = $this->trouver($pdo, (int) $request->params['id']);

        if ($compte === null) {
            return new Response(['erreur' => 'Compte introuvable'], 404);
        }
        if ((bool) $compte['est_root']) {
            return new Response(['erreur' => 'Le compte root ne peut pas être supprimé'], 422);
        }

        try {
            // sessions et permissions_utilisateur partent en cascade (FK ON
            // DELETE CASCADE) ; scripts/commentaires/vidéos/images/messages
            // n'ont pas de cascade — la suppression échoue proprement si ce
            // compte a laissé une trace, pour ne jamais perdre de contenu.
            $pdo->prepare('DELETE FROM utilisateurs WHERE id = :id')->execute(['id' => $compte['id']]);
        } catch (PDOException $e) {
            if ((int) $e->errorInfo[1] === 1451) {
                return new Response([
                    'erreur' => "Ce compte a des données associées (scripts, commentaires, vidéos, images ou messages) : "
                        . "désactive-le plutôt que de le supprimer, pour ne pas perdre ce contenu.",
                ], 422);
            }
            throw $e;
        }

        return new Response(['ok' => true]);
    }

    // Historique d'activité agrégé depuis les données existantes (pas de
    // table de journal dédiée) : scripts créés, commentaires, vidéos
    // déposées, messages envoyés/reçus.
    public function activite(Request $request): Response
    {
        $pdo = Database::connection();
        $id = (int) $request->params['id'];

        if ($this->trouver($pdo, $id) === null) {
            return new Response(['erreur' => 'Compte introuvable'], 404);
        }

        $scripts = $pdo->prepare(
            'SELECT id, titre, statut, cree_le FROM scripts WHERE cree_par = :id ORDER BY cree_le DESC'
        );
        $scripts->execute(['id' => $id]);

        $commentaires = $pdo->prepare(
            'SELECT id, script_id, contenu, cree_le FROM commentaires_script WHERE auteur_id = :id ORDER BY cree_le DESC'
        );
        $commentaires->execute(['id' => $id]);

        $videos = $pdo->prepare(
            'SELECT id, script_id, nom_fichier, statut_transfert, depose_le FROM videos WHERE depose_par = :id ORDER BY depose_le DESC'
        );
        $videos->execute(['id' => $id]);

        $messages = $pdo->prepare(
            'SELECT id, sujet, expediteur_id, destinataire_id, cree_le FROM messages
             WHERE expediteur_id = :id1 OR destinataire_id = :id2 ORDER BY cree_le DESC'
        );
        $messages->execute(['id1' => $id, 'id2' => $id]);

        return new Response([
            'scripts' => $scripts->fetchAll(),
            'commentaires' => $commentaires->fetchAll(),
            'videos' => $videos->fetchAll(),
            'messages' => $messages->fetchAll(),
        ]);
    }

    /** @param array<string, mixed> $permissions */
    private function enregistrerPermissions(PDO $pdo, int $utilisateurId, array $permissions): void
    {
        $stmt = $pdo->prepare(
            'INSERT INTO permissions_utilisateur (utilisateur_id, cle, autorise)
             VALUES (:utilisateur_id, :cle, :autorise)
             ON DUPLICATE KEY UPDATE autorise = VALUES(autorise)'
        );

        foreach (self::PERMISSIONS_CONNUES as $cle) {
            $stmt->execute([
                'utilisateur_id' => $utilisateurId,
                'cle' => $cle,
                'autorise' => (int) (bool) ($permissions[$cle] ?? false),
            ]);
        }
    }

    /** @return array<string, mixed>|null */
    private function trouver(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT id, email, nom_affiche, est_root, actif, cree_le FROM utilisateurs WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
        $compte = $stmt->fetch();

        return $compte === false ? null : $compte;
    }

    /** @param array<string, mixed> $compte @return array<string, mixed> */
    private function formate(PDO $pdo, array $compte): array
    {
        $compte['id'] = (int) $compte['id'];
        $compte['est_root'] = (bool) $compte['est_root'];
        $compte['actif'] = (bool) $compte['actif'];
        $compte['permissions'] = $compte['est_root'] ? null : $this->permissionsDe($pdo, $compte['id']);

        return $compte;
    }

    /** @return array<string, bool> */
    private function permissionsDe(PDO $pdo, int $utilisateurId): array
    {
        $stmt = $pdo->prepare('SELECT cle, autorise FROM permissions_utilisateur WHERE utilisateur_id = :id');
        $stmt->execute(['id' => $utilisateurId]);

        $permissions = array_fill_keys(self::PERMISSIONS_CONNUES, false);
        foreach ($stmt->fetchAll() as $ligne) {
            $permissions[$ligne['cle']] = (bool) $ligne['autorise'];
        }

        return $permissions;
    }
}
