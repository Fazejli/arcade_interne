<?php

declare(strict_types=1);

namespace App\Planning;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;
use DateTimeImmutable;
use PDO;

// Tableau de planning : statut, date butoir (alerte calculée à la lecture,
// jamais stockée), notes. Module indépendant du catalogue de blocs.
class AtelierController
{
    private const STATUTS_VALIDES = ['a_faire', 'en_cours', 'en_attente', 'termine'];

    public function list(Request $request): Response
    {
        $sql = 'SELECT * FROM ateliers';
        $valeurs = [];

        if (isset($request->query['sans_cycle'])) {
            $sql .= ' WHERE cycle_id IS NULL';
        } elseif (isset($request->query['cycle_id'])) {
            $sql .= ' WHERE cycle_id = :cycle_id';
            $valeurs['cycle_id'] = (int) $request->query['cycle_id'];
        }
        $sql .= ' ORDER BY (date_butoir IS NULL), date_butoir, nom';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($valeurs);

        return new Response(['ateliers' => array_map($this->avecAlerte(...), $stmt->fetchAll())]);
    }

    public function show(Request $request): Response
    {
        $atelier = $this->trouver(Database::connection(), (int) $request->params['id']);
        if ($atelier === null) {
            return new Response(['erreur' => 'Atelier introuvable'], 404);
        }

        return new Response(['atelier' => $this->avecAlerte($atelier)]);
    }

    public function create(Request $request): Response
    {
        $nom = trim((string) ($request->body['nom'] ?? ''));
        if ($nom === '') {
            return new Response(['erreur' => 'Le nom est requis'], 422);
        }

        $statut = (string) ($request->body['statut_planning'] ?? 'a_faire');
        if (!in_array($statut, self::STATUTS_VALIDES, true)) {
            return new Response(['erreur' => 'Statut de planning invalide'], 422);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO ateliers (cycle_id, nom, statut_planning, date_butoir, notes)
             VALUES (:cycle_id, :nom, :statut, :date_butoir, :notes)'
        );
        $stmt->execute([
            'cycle_id' => empty($request->body['cycle_id']) ? null : (int) $request->body['cycle_id'],
            'nom' => $nom,
            'statut' => $statut,
            'date_butoir' => $request->body['date_butoir'] ?? null,
            'notes' => $request->body['notes'] ?? null,
        ]);

        return new Response(['id' => (int) $pdo->lastInsertId()], 201);
    }

    public function update(Request $request): Response
    {
        $pdo = Database::connection();
        $id = (int) $request->params['id'];

        if ($this->trouver($pdo, $id) === null) {
            return new Response(['erreur' => 'Atelier introuvable'], 404);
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

        if (isset($request->body['statut_planning'])) {
            if (!in_array($request->body['statut_planning'], self::STATUTS_VALIDES, true)) {
                return new Response(['erreur' => 'Statut de planning invalide'], 422);
            }
            $champs[] = 'statut_planning = :statut_planning';
            $valeurs['statut_planning'] = $request->body['statut_planning'];
        }

        if (array_key_exists('date_butoir', $request->body)) {
            $champs[] = 'date_butoir = :date_butoir';
            $valeurs['date_butoir'] = $request->body['date_butoir'] ?: null;
        }

        if (array_key_exists('notes', $request->body)) {
            $champs[] = 'notes = :notes';
            $valeurs['notes'] = $request->body['notes'];
        }

        if (array_key_exists('cycle_id', $request->body)) {
            $champs[] = 'cycle_id = :cycle_id';
            $valeurs['cycle_id'] = empty($request->body['cycle_id']) ? null : (int) $request->body['cycle_id'];
        }

        if ($champs !== []) {
            $pdo->prepare('UPDATE ateliers SET ' . implode(', ', $champs) . ' WHERE id = :id')->execute($valeurs);
        }

        return new Response(['ok' => true]);
    }

    public function delete(Request $request): Response
    {
        // ON DELETE SET NULL sur scripts.atelier_id : les scripts liés sont
        // simplement détachés, jamais supprimés.
        Database::connection()
            ->prepare('DELETE FROM ateliers WHERE id = :id')
            ->execute(['id' => (int) $request->params['id']]);

        return new Response(['ok' => true]);
    }

    /** @return array<string, mixed>|null */
    private function trouver(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM ateliers WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $atelier = $stmt->fetch();

        return $atelier === false ? null : $atelier;
    }

    /** @param array<string, mixed> $atelier @return array<string, mixed> */
    private function avecAlerte(array $atelier): array
    {
        $atelier['en_retard'] = $atelier['date_butoir'] !== null
            && $atelier['statut_planning'] !== 'termine'
            && $atelier['date_butoir'] < (new DateTimeImmutable())->format('Y-m-d');

        return $atelier;
    }
}
