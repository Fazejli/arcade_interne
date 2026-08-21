<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;
use PDO;

// CRUD de l'arborescence libre de dossiers (table `dossiers`, auto-référencée).
class FolderController
{
    public function tree(Request $request): Response
    {
        $dossiers = Database::connection()
            ->query('SELECT id, parent_id, nom FROM dossiers ORDER BY nom')
            ->fetchAll();

        return new Response(['dossiers' => $this->construireArbre($dossiers, null)]);
    }

    public function create(Request $request): Response
    {
        $nom = trim((string) ($request->body['nom'] ?? ''));
        if ($nom === '') {
            return new Response(['erreur' => 'Le nom du dossier est requis'], 422);
        }

        $pdo = Database::connection();
        $parentId = $this->parentIdValide($request->body['parent_id'] ?? null);

        if ($parentId !== null && !$this->existe($pdo, $parentId)) {
            return new Response(['erreur' => 'Dossier parent introuvable'], 422);
        }

        $stmt = $pdo->prepare('INSERT INTO dossiers (parent_id, nom) VALUES (:parent_id, :nom)');
        $stmt->execute(['parent_id' => $parentId, 'nom' => $nom]);

        return new Response(['id' => (int) $pdo->lastInsertId()], 201);
    }

    public function update(Request $request): Response
    {
        $pdo = Database::connection();
        $id = (int) $request->params['id'];

        if (!$this->existe($pdo, $id)) {
            return new Response(['erreur' => 'Dossier introuvable'], 404);
        }

        $champs = [];
        $valeurs = ['id' => $id];

        if (isset($request->body['nom'])) {
            $nom = trim((string) $request->body['nom']);
            if ($nom === '') {
                return new Response(['erreur' => 'Le nom ne peut pas être vide'], 422);
            }
            $champs[] = 'nom = :nom';
            $valeurs['nom'] = $nom;
        }

        if (array_key_exists('parent_id', $request->body)) {
            $parentId = $this->parentIdValide($request->body['parent_id']);

            if ($parentId === $id) {
                return new Response(['erreur' => "Un dossier ne peut pas être son propre parent"], 422);
            }
            if ($parentId !== null && !$this->existe($pdo, $parentId)) {
                return new Response(['erreur' => 'Dossier parent introuvable'], 422);
            }

            $champs[] = 'parent_id = :parent_id';
            $valeurs['parent_id'] = $parentId;
        }

        if ($champs !== []) {
            $pdo->prepare('UPDATE dossiers SET ' . implode(', ', $champs) . ' WHERE id = :id')->execute($valeurs);
        }

        return new Response(['ok' => true]);
    }

    public function delete(Request $request): Response
    {
        // ON DELETE CASCADE sur parent_id (sous-dossiers) et ON DELETE SET NULL
        // sur scripts.dossier_id : les scripts survivent, remontent à la racine.
        Database::connection()
            ->prepare('DELETE FROM dossiers WHERE id = :id')
            ->execute(['id' => (int) $request->params['id']]);

        return new Response(['ok' => true]);
    }

    private function parentIdValide(mixed $valeur): ?int
    {
        return $valeur === null || $valeur === '' ? null : (int) $valeur;
    }

    private function existe(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM dossiers WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param array<int, array<string, mixed>> $dossiers
     * @return array<int, array<string, mixed>>
     */
    private function construireArbre(array $dossiers, ?int $parentId): array
    {
        $enfants = [];
        foreach ($dossiers as $dossier) {
            $dossierParentId = $dossier['parent_id'] === null ? null : (int) $dossier['parent_id'];
            if ($dossierParentId !== $parentId) {
                continue;
            }

            $enfants[] = [
                'id' => (int) $dossier['id'],
                'nom' => $dossier['nom'],
                'enfants' => $this->construireArbre($dossiers, (int) $dossier['id']),
            ];
        }

        return $enfants;
    }
}
