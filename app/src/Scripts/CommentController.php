<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;
use PDO;

// Commentaires/annotations sur un script (Fadwa + monteur).
class CommentController
{
    public function list(Request $request): Response
    {
        $stmt = Database::connection()->prepare(
            'SELECT c.id, c.script_id, c.auteur_id, u.nom_affiche AS auteur_nom, c.contenu, c.resolu, c.cree_le
             FROM commentaires_script c
             JOIN utilisateurs u ON u.id = c.auteur_id
             WHERE c.script_id = :script_id
             ORDER BY c.cree_le'
        );
        $stmt->execute(['script_id' => (int) $request->params['id']]);

        return new Response(['commentaires' => $stmt->fetchAll()]);
    }

    public function create(Request $request): Response
    {
        $contenu = trim((string) ($request->body['contenu'] ?? ''));
        if ($contenu === '') {
            return new Response(['erreur' => 'Le commentaire ne peut pas être vide'], 422);
        }

        $pdo = Database::connection();
        $scriptId = (int) $request->params['id'];

        if (!$this->scriptExiste($pdo, $scriptId)) {
            return new Response(['erreur' => 'Script introuvable'], 404);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO commentaires_script (script_id, auteur_id, contenu) VALUES (:script_id, :auteur_id, :contenu)'
        );
        $stmt->execute([
            'script_id' => $scriptId,
            'auteur_id' => $request->utilisateur['id'],
            'contenu' => $contenu,
        ]);

        return new Response(['id' => (int) $pdo->lastInsertId()], 201);
    }

    public function update(Request $request): Response
    {
        $pdo = Database::connection();
        $commentaire = $this->trouver($pdo, (int) $request->params['id']);

        if ($commentaire === null) {
            return new Response(['erreur' => 'Commentaire introuvable'], 404);
        }

        $estAuteurOuRoot = $commentaire['auteur_id'] === $request->utilisateur['id'] || $request->utilisateur['est_root'];

        $champs = [];
        $valeurs = ['id' => $commentaire['id']];

        // Marquer résolu : ouvert à quiconque a la permission "commenter" (discussion partagée).
        if (isset($request->body['resolu'])) {
            $champs[] = 'resolu = :resolu';
            $valeurs['resolu'] = (int) (bool) $request->body['resolu'];
        }

        // Modifier le texte : réservé à l'auteur (ou root).
        if (isset($request->body['contenu'])) {
            if (!$estAuteurOuRoot) {
                return new Response(['erreur' => "Seul l'auteur peut modifier ce commentaire"], 403);
            }
            $contenu = trim((string) $request->body['contenu']);
            if ($contenu === '') {
                return new Response(['erreur' => 'Le commentaire ne peut pas être vide'], 422);
            }
            $champs[] = 'contenu = :contenu';
            $valeurs['contenu'] = $contenu;
        }

        if ($champs !== []) {
            $pdo->prepare('UPDATE commentaires_script SET ' . implode(', ', $champs) . ' WHERE id = :id')
                ->execute($valeurs);
        }

        return new Response(['ok' => true]);
    }

    public function delete(Request $request): Response
    {
        $pdo = Database::connection();
        $commentaire = $this->trouver($pdo, (int) $request->params['id']);

        if ($commentaire === null) {
            return new Response(['erreur' => 'Commentaire introuvable'], 404);
        }

        if ($commentaire['auteur_id'] !== $request->utilisateur['id'] && !$request->utilisateur['est_root']) {
            return new Response(['erreur' => "Seul l'auteur peut supprimer ce commentaire"], 403);
        }

        $pdo->prepare('DELETE FROM commentaires_script WHERE id = :id')->execute(['id' => $commentaire['id']]);

        return new Response(['ok' => true]);
    }

    private function scriptExiste(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM scripts WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    /** @return array<string, mixed>|null */
    private function trouver(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM commentaires_script WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $commentaire = $stmt->fetch();

        if ($commentaire === false) {
            return null;
        }

        $commentaire['auteur_id'] = (int) $commentaire['auteur_id'];

        return $commentaire;
    }
}
