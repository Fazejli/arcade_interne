<?php

declare(strict_types=1);

namespace App\Images;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;
use PDO;

// Upload/liste/suppression des images (stockage local disque VPS app,
// sous storage/images, sauvegardé chaque nuit). Aucune permission dédiée
// pour la gestion : réservée à root (voir routes.php).
class ImageController
{
    private const DOSSIER_STOCKAGE = __DIR__ . '/../../storage/images';
    private const EXTENSIONS_AUTORISEES = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'svg' => 'image/svg+xml'];

    public function list(Request $request): Response
    {
        $sql = 'SELECT id, nom_fichier, categorie, description, depose_par, cree_le FROM images';
        $valeurs = [];

        if (isset($request->query['categorie']) && trim((string) $request->query['categorie']) !== '') {
            $sql .= ' WHERE categorie = :categorie';
            $valeurs['categorie'] = $request->query['categorie'];
        }
        $sql .= ' ORDER BY cree_le DESC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($valeurs);

        return new Response(['images' => $stmt->fetchAll()]);
    }

    public function upload(Request $request): Response
    {
        $fichier = $request->fichiers['fichier'] ?? null;
        if ($fichier === null || ($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return new Response(['erreur' => 'Aucun fichier reçu (champ "fichier" requis)'], 422);
        }

        $extension = strtolower((string) pathinfo((string) $fichier['name'], PATHINFO_EXTENSION));
        if (!isset(self::EXTENSIONS_AUTORISEES[$extension])) {
            return new Response(['erreur' => 'Format non autorisé (png, jpg, jpeg, gif, svg uniquement)'], 422);
        }

        $nomFichier = bin2hex(random_bytes(16)) . '.' . $extension;
        $cheminDestination = self::DOSSIER_STOCKAGE . '/' . $nomFichier;

        if (!is_dir(self::DOSSIER_STOCKAGE) && !mkdir(self::DOSSIER_STOCKAGE, 0755, true) && !is_dir(self::DOSSIER_STOCKAGE)) {
            return new Response(['erreur' => 'Impossible de créer le dossier de stockage'], 500);
        }

        if (!move_uploaded_file((string) $fichier['tmp_name'], $cheminDestination)) {
            return new Response(['erreur' => "Échec de l'enregistrement du fichier"], 500);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO images (nom_fichier, chemin, categorie, description, depose_par)
             VALUES (:nom_fichier, :chemin, :categorie, :description, :depose_par)'
        );
        $stmt->execute([
            'nom_fichier' => $nomFichier,
            'chemin' => $cheminDestination,
            'categorie' => $request->body['categorie'] ?? null,
            'description' => $request->body['description'] ?? null,
            'depose_par' => $request->utilisateur['id'],
        ]);

        return new Response(['id' => (int) $pdo->lastInsertId(), 'nom_fichier' => $nomFichier], 201);
    }

    public function delete(Request $request): Response
    {
        $pdo = Database::connection();
        $image = $this->trouver($pdo, (int) $request->params['id']);

        if ($image === null) {
            return new Response(['erreur' => 'Image introuvable'], 404);
        }

        // ON DELETE SET NULL sur blocs.image_id / entrees_catalogue.image_id :
        // les blocs qui référençaient cette image restent, juste sans image.
        $pdo->prepare('DELETE FROM images WHERE id = :id')->execute(['id' => $image['id']]);

        if (is_file($image['chemin'])) {
            unlink($image['chemin']);
        }

        return new Response(['ok' => true]);
    }

    /** @return array<string, mixed>|null */
    private function trouver(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM images WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $image = $stmt->fetch();

        return $image === false ? null : $image;
    }
}
