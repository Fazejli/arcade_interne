<?php

declare(strict_types=1);

namespace App\Blocs;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;
use PDO;
use PDOException;

// Catalogues additionnels, créés librement par root (ex. "Icônes matériel"),
// distincts du catalogue de blocs Scratch (types_bloc/blocs) qui reste figé.
// Chaque catalogue contient des entrées (texte_exact, description, image)
// utilisables par le même mécanisme de reconnaissance que les blocs Scratch.
class CatalogueController
{
    public function listCatalogues(Request $request): Response
    {
        $catalogues = Database::connection()
            ->query('SELECT id, nom, description, cree_le FROM catalogues ORDER BY nom')
            ->fetchAll();

        return new Response(['catalogues' => $catalogues]);
    }

    public function createCatalogue(Request $request): Response
    {
        $nom = trim((string) ($request->body['nom'] ?? ''));
        if ($nom === '') {
            return new Response(['erreur' => 'Le nom du catalogue est requis'], 422);
        }

        $pdo = Database::connection();

        try {
            $stmt = $pdo->prepare('INSERT INTO catalogues (nom, description) VALUES (:nom, :description)');
            $stmt->execute(['nom' => $nom, 'description' => $request->body['description'] ?? null]);
        } catch (PDOException $e) {
            if ((int) $e->errorInfo[1] === 1062) {
                return new Response(['erreur' => 'Un catalogue porte déjà ce nom'], 422);
            }
            throw $e;
        }

        return new Response(['id' => (int) $pdo->lastInsertId()], 201);
    }

    public function updateCatalogue(Request $request): Response
    {
        $pdo = Database::connection();
        $id = (int) $request->params['id'];

        if (!$this->catalogueExiste($pdo, $id)) {
            return new Response(['erreur' => 'Catalogue introuvable'], 404);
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
        if (array_key_exists('description', $request->body)) {
            $champs[] = 'description = :description';
            $valeurs['description'] = $request->body['description'];
        }

        if ($champs !== []) {
            $pdo->prepare('UPDATE catalogues SET ' . implode(', ', $champs) . ' WHERE id = :id')->execute($valeurs);
        }

        return new Response(['ok' => true]);
    }

    public function deleteCatalogue(Request $request): Response
    {
        // ON DELETE CASCADE sur entrees_catalogue.catalogue_id.
        Database::connection()
            ->prepare('DELETE FROM catalogues WHERE id = :id')
            ->execute(['id' => (int) $request->params['id']]);

        return new Response(['ok' => true]);
    }

    public function listEntries(Request $request): Response
    {
        $stmt = Database::connection()->prepare(
            'SELECT e.*, i.nom_fichier AS image_nom_fichier
             FROM entrees_catalogue e
             LEFT JOIN images i ON i.id = e.image_id
             WHERE e.catalogue_id = :catalogue_id
             ORDER BY e.texte_exact'
        );
        $stmt->execute(['catalogue_id' => (int) $request->params['id']]);

        return new Response(['entrees' => $stmt->fetchAll()]);
    }

    public function createEntry(Request $request): Response
    {
        $pdo = Database::connection();
        $catalogueId = (int) $request->params['id'];

        if (!$this->catalogueExiste($pdo, $catalogueId)) {
            return new Response(['erreur' => 'Catalogue introuvable'], 404);
        }

        $texteExact = trim((string) ($request->body['texte_exact'] ?? ''));
        if ($texteExact === '') {
            return new Response(['erreur' => 'Le texte exact est requis'], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO entrees_catalogue (catalogue_id, texte_exact, description, image_id)
             VALUES (:catalogue_id, :texte_exact, :description, :image_id)'
        );
        $stmt->execute([
            'catalogue_id' => $catalogueId,
            'texte_exact' => $texteExact,
            'description' => $request->body['description'] ?? null,
            'image_id' => $this->idOptionnel($request->body['image_id'] ?? null),
        ]);

        return new Response(['id' => (int) $pdo->lastInsertId()], 201);
    }

    public function updateEntry(Request $request): Response
    {
        $pdo = Database::connection();
        $id = (int) $request->params['id'];

        if (!$this->entreeExiste($pdo, $id)) {
            return new Response(['erreur' => 'Entrée introuvable'], 404);
        }

        $champs = [];
        $valeurs = ['id' => $id];

        if (isset($request->body['texte_exact'])) {
            $texteExact = trim((string) $request->body['texte_exact']);
            if ($texteExact === '') {
                return new Response(['erreur' => 'Le texte exact ne peut pas être vide'], 422);
            }
            $champs[] = 'texte_exact = :texte_exact';
            $valeurs['texte_exact'] = $texteExact;
        }
        if (array_key_exists('description', $request->body)) {
            $champs[] = 'description = :description';
            $valeurs['description'] = $request->body['description'];
        }
        if (array_key_exists('image_id', $request->body)) {
            $champs[] = 'image_id = :image_id';
            $valeurs['image_id'] = $this->idOptionnel($request->body['image_id']);
        }

        if ($champs !== []) {
            $pdo->prepare('UPDATE entrees_catalogue SET ' . implode(', ', $champs) . ' WHERE id = :id')
                ->execute($valeurs);
        }

        return new Response(['ok' => true]);
    }

    public function deleteEntry(Request $request): Response
    {
        Database::connection()
            ->prepare('DELETE FROM entrees_catalogue WHERE id = :id')
            ->execute(['id' => (int) $request->params['id']]);

        return new Response(['ok' => true]);
    }

    private function catalogueExiste(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM catalogues WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    private function entreeExiste(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM entrees_catalogue WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    private function idOptionnel(mixed $valeur): ?int
    {
        return $valeur === null || $valeur === '' ? null : (int) $valeur;
    }
}
