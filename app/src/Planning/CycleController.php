<?php

declare(strict_types=1);

namespace App\Planning;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;
use PDO;

// Un cycle regroupe généralement une dizaine d'ateliers (voir `ateliers.cycle_id`).
class CycleController
{
    public function list(Request $request): Response
    {
        $cycles = Database::connection()
            ->query('SELECT id, nom, cree_le FROM cycles ORDER BY cree_le DESC')
            ->fetchAll();

        return new Response(['cycles' => $cycles]);
    }

    public function create(Request $request): Response
    {
        $nom = trim((string) ($request->body['nom'] ?? ''));
        if ($nom === '') {
            return new Response(['erreur' => 'Le nom du cycle est requis'], 422);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('INSERT INTO cycles (nom) VALUES (:nom)');
        $stmt->execute(['nom' => $nom]);

        return new Response(['id' => (int) $pdo->lastInsertId()], 201);
    }

    public function update(Request $request): Response
    {
        $pdo = Database::connection();
        $id = (int) $request->params['id'];

        if (!$this->existe($pdo, $id)) {
            return new Response(['erreur' => 'Cycle introuvable'], 404);
        }

        $nom = trim((string) ($request->body['nom'] ?? ''));
        if ($nom === '') {
            return new Response(['erreur' => 'Le nom ne peut pas être vide'], 422);
        }

        $pdo->prepare('UPDATE cycles SET nom = :nom WHERE id = :id')->execute(['nom' => $nom, 'id' => $id]);

        return new Response(['ok' => true]);
    }

    public function delete(Request $request): Response
    {
        // ON DELETE SET NULL sur ateliers.cycle_id : les ateliers survivent, détachés.
        Database::connection()
            ->prepare('DELETE FROM cycles WHERE id = :id')
            ->execute(['id' => (int) $request->params['id']]);

        return new Response(['ok' => true]);
    }

    private function existe(PDO $pdo, int $id): bool
    {
        $stmt = $pdo->prepare('SELECT 1 FROM cycles WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }
}
