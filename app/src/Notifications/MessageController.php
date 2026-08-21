<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;
use PDO;
use Throwable;

// Messages libres entre comptes de l'outil (destinataire = compte existant,
// pas d'adresse libre). root voit tout ; les autres ne voient que les
// messages où ils sont expéditeur ou destinataire. L'envoi effectif passe
// par Brevo (BrevoNotifier) ; le peaufinage par IA reste en attente
// (décision fournisseur/flux reportée par Fadwa).
class MessageController
{
    public function list(Request $request): Response
    {
        $pdo = Database::connection();
        $utilisateur = $request->utilisateur;

        $sql = 'SELECT m.*, ue.nom_affiche AS expediteur_nom, ud.nom_affiche AS destinataire_nom
                FROM messages m
                JOIN utilisateurs ue ON ue.id = m.expediteur_id
                JOIN utilisateurs ud ON ud.id = m.destinataire_id';

        if ($utilisateur['est_root']) {
            $stmt = $pdo->query($sql . ' ORDER BY m.cree_le DESC');
        } else {
            // :id1/:id2 plutôt que :id réutilisé deux fois : avec les vraies
            // requêtes préparées MySQL (PDO::ATTR_EMULATE_PREPARES = false),
            // un même paramètre nommé ne peut pas être lié deux fois.
            $stmt = $pdo->prepare($sql . ' WHERE m.expediteur_id = :id1 OR m.destinataire_id = :id2 ORDER BY m.cree_le DESC');
            $stmt->execute(['id1' => $utilisateur['id'], 'id2' => $utilisateur['id']]);
        }

        return new Response(['messages' => $stmt->fetchAll()]);
    }

    public function show(Request $request): Response
    {
        $pdo = Database::connection();
        $message = $this->trouver($pdo, (int) $request->params['id']);

        if ($message === null) {
            return new Response(['erreur' => 'Message introuvable'], 404);
        }

        $utilisateur = $request->utilisateur;
        $estParticipant = in_array($utilisateur['id'], [$message['expediteur_id'], $message['destinataire_id']], true);

        if (!$utilisateur['est_root'] && !$estParticipant) {
            return new Response(['erreur' => 'Accès refusé'], 403);
        }

        return new Response(['message' => $message]);
    }

    public function create(Request $request): Response
    {
        $sujet = trim((string) ($request->body['sujet'] ?? ''));
        $contenu = trim((string) ($request->body['contenu'] ?? ''));
        $destinataireId = (int) ($request->body['destinataire_id'] ?? 0);

        if ($sujet === '' || $contenu === '') {
            return new Response(['erreur' => 'Le sujet et le contenu sont requis'], 422);
        }

        $pdo = Database::connection();
        $destinataire = $this->trouverUtilisateurActif($pdo, $destinataireId);
        if ($destinataire === null) {
            return new Response(['erreur' => 'Destinataire introuvable'], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO messages (expediteur_id, destinataire_id, sujet, contenu)
             VALUES (:expediteur_id, :destinataire_id, :sujet, :contenu)'
        );
        $stmt->execute([
            'expediteur_id' => $request->utilisateur['id'],
            'destinataire_id' => $destinataireId,
            'sujet' => $sujet,
            'contenu' => $contenu,
        ]);
        $messageId = (int) $pdo->lastInsertId();

        $emailEnvoye = false;
        $erreurEnvoi = null;
        try {
            (new BrevoNotifier())->envoyer($destinataire['email'], $destinataire['nom_affiche'], $sujet, $contenu);
            $emailEnvoye = true;
        } catch (Throwable $e) {
            // Le message reste enregistré même si l'envoi échoue — visible via email_envoye.
            // Le détail de l'erreur est renvoyé pour diagnostiquer (pas une donnée sensible).
            $erreurEnvoi = $e->getMessage();
        }

        $pdo->prepare('UPDATE messages SET email_envoye = :envoye WHERE id = :id')
            ->execute(['envoye' => (int) $emailEnvoye, 'id' => $messageId]);

        return new Response(['id' => $messageId, 'email_envoye' => $emailEnvoye, 'erreur_envoi' => $erreurEnvoi], 201);
    }

    /** @return array<string, mixed>|null */
    private function trouver(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM messages WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $message = $stmt->fetch();

        if ($message === false) {
            return null;
        }

        $message['expediteur_id'] = (int) $message['expediteur_id'];
        $message['destinataire_id'] = (int) $message['destinataire_id'];

        return $message;
    }

    /** @return array<string, mixed>|null */
    private function trouverUtilisateurActif(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT email, nom_affiche FROM utilisateurs WHERE id = :id AND actif = TRUE');
        $stmt->execute(['id' => $id]);
        $utilisateur = $stmt->fetch();

        return $utilisateur === false ? null : $utilisateur;
    }
}
