<?php

declare(strict_types=1);

namespace App\Blocs;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;
use PDO;

// Catalogue de blocs Scratch : 9 familles figées (types_bloc, seedées dans
// schema.sql), consultation ouverte, édition réservée à root (ajout/édition
// ponctuels, jamais de suppression/édition en masse).
class BlocController
{
    public function listTypes(Request $request): Response
    {
        $types = Database::connection()
            ->query('SELECT id, nom, couleur_hex FROM types_bloc ORDER BY id')
            ->fetchAll();

        return new Response(['types_bloc' => $types]);
    }

    public function list(Request $request): Response
    {
        $conditions = [];
        $valeurs = [];

        if (isset($request->query['type_bloc_id'])) {
            $conditions[] = 'b.type_bloc_id = :type_bloc_id';
            $valeurs['type_bloc_id'] = (int) $request->query['type_bloc_id'];
        }
        if (isset($request->query['recherche']) && trim((string) $request->query['recherche']) !== '') {
            $conditions[] = 'b.texte_exact LIKE :recherche';
            $valeurs['recherche'] = '%' . $request->query['recherche'] . '%';
        }

        $sql = 'SELECT b.*, t.nom AS type_nom, t.couleur_hex
                FROM blocs b JOIN types_bloc t ON t.id = b.type_bloc_id';
        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY t.id, b.texte_exact';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($valeurs);

        return new Response(['blocs' => $stmt->fetchAll()]);
    }

    public function create(Request $request): Response
    {
        $texteExact = trim((string) ($request->body['texte_exact'] ?? ''));
        if ($texteExact === '') {
            return new Response(['erreur' => 'Le texte exact du bloc est requis'], 422);
        }

        $pdo = Database::connection();
        $typeBlocId = (int) ($request->body['type_bloc_id'] ?? 0);

        if (!$this->typeExiste($pdo, $typeBlocId)) {
            return new Response(['erreur' => 'Type de bloc invalide'], 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO blocs (type_bloc_id, texte_exact, description, image_id)
             VALUES (:type_bloc_id, :texte_exact, :description, :image_id)'
        );
        $stmt->execute([
            'type_bloc_id' => $typeBlocId,
            'texte_exact' => $texteExact,
            'description' => $request->body['description'] ?? null,
            'image_id' => $this->idOptionnel($request->body['image_id'] ?? null),
        ]);

        return new Response(['id' => (int) $pdo->lastInsertId()], 201);
    }

    public function update(Request $request): Response
    {
        $pdo = Database::connection();
        $id = (int) $request->params['id'];

        if (!$this->blocExiste($pdo, $id)) {
            return new Response(['erreur' => 'Bloc introuvable'], 404);
        }

        $champs = [];
        $valeurs = ['id' => $id];

        if (isset($request->body['type_bloc_id'])) {
            $typeBlocId = (int) $request->body['type_bloc_id'];
            if (!$this->typeExiste($pdo, $typeBlocId)) {
                return new Response(['erreur' => 'Type de bloc invalide'], 422);
            }
            $champs[] = 'type_bloc_id = :type_bloc_id';
            $valeurs['type_bloc_id'] = $typeBlocId;
        }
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
            $pdo->prepare('UPDATE blocs SET ' . implode(', ', $champs) . ' WHERE id = :id')->execute($valeurs);
        }

        return new Response(['ok' => true]);
    }

    public function delete(Request $request): Response
    {
        // Suppression unitaire volontaire (jamais en masse) — réservé à root (routes.php).
        Database::connection()
            ->prepare('DELETE FROM blocs WHERE id = :id')
            ->execute(['id' => (int) $request->params['id']]);

        return new Response(['ok' => true]);
    }

    private function typeExiste(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM types_bloc WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    private function blocExiste(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM blocs WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }

    private function idOptionnel(mixed $valeur): ?int
    {
        return $valeur === null || $valeur === '' ? null : (int) $valeur;
    }
}
