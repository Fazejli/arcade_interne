<?php

declare(strict_types=1);

namespace App\Videos;

use App\Auth\SessionManager;
use App\Http\Request;
use App\Http\Response;
use App\Support\Database;

// Le dépôt du fichier lui-même passe par tusd (upload résumable, /files/) ;
// ce contrôleur gère les métadonnées et sert de webhook pour tusd (hooks-http).
// Le transfert réel vers la VM de stockage est fait par le conteneur `jobs`
// (srcs/jobs/scripts/transfer-videos.sh), pas ici.
class VideoController
{
    public function list(Request $request): Response
    {
        $stmt = Database::connection()->prepare(
            'SELECT id, nom_fichier, taille_octets, statut_transfert, depose_par, depose_le, transfere_le
             FROM videos WHERE script_id = :script_id ORDER BY depose_le DESC'
        );
        $stmt->execute(['script_id' => (int) $request->params['id']]);

        return new Response(['videos' => $stmt->fetchAll()]);
    }

    public function show(Request $request): Response
    {
        $stmt = Database::connection()->prepare('SELECT * FROM videos WHERE id = :id');
        $stmt->execute(['id' => (int) $request->params['id']]);
        $video = $stmt->fetch();

        if ($video === false) {
            return new Response(['erreur' => 'Vidéo introuvable'], 404);
        }

        return new Response(['video' => $video]);
    }

    public function tusdWebhook(Request $request): Response
    {
        return match ($request->body['Type'] ?? null) {
            'pre-create' => $this->preCreate($request->body['Event'] ?? []),
            'post-finish' => $this->postFinish($request->body['Event'] ?? []),
            default => new Response([]),
        };
    }

    /** @param array<string, mixed> $event */
    private function preCreate(array $event): Response
    {
        $metaData = $event['Upload']['MetaData'] ?? [];
        $scriptId = isset($metaData['script_id']) ? (int) $metaData['script_id'] : null;

        $jeton = $this->extraireJeton($event);
        $utilisateur = $jeton !== null ? SessionManager::utilisateurPourJeton($jeton) : null;

        if ($utilisateur === null) {
            return $this->rejet(401, 'Authentification requise pour déposer une vidéo');
        }
        if (!$utilisateur['est_root'] && !in_array('deposer_video', $utilisateur['permissions'], true)) {
            return $this->rejet(403, "Permission 'deposer_video' requise");
        }
        if ($scriptId === null || !$this->scriptExiste($scriptId)) {
            return $this->rejet(422, "Métadonnée 'script_id' manquante ou invalide");
        }

        // On grave l'auteur dans les métadonnées de l'upload : post-finish s'y
        // fiera plutôt que de re-vérifier un jeton qui pourrait ne plus être
        // présent sur la requête finale (dernier chunk de l'upload résumable).
        return new Response([
            'ChangeFileInfo' => [
                'MetaData' => array_merge($metaData, ['depose_par_id' => (string) $utilisateur['id']]),
            ],
        ]);
    }

    /** @param array<string, mixed> $event */
    private function postFinish(array $event): Response
    {
        $upload = $event['Upload'] ?? [];
        $metaData = $upload['MetaData'] ?? [];

        $scriptId = isset($metaData['script_id']) ? (int) $metaData['script_id'] : null;
        $deposeParId = isset($metaData['depose_par_id']) ? (int) $metaData['depose_par_id'] : null;

        if ($scriptId === null || $deposeParId === null) {
            // Ne devrait pas arriver : pre-create a rejeté tout upload non conforme.
            return new Response([]);
        }

        $stmt = Database::connection()->prepare(
            'INSERT INTO videos (script_id, upload_id, nom_fichier, taille_octets, depose_par)
             VALUES (:script_id, :upload_id, :nom_fichier, :taille, :depose_par)'
        );
        $stmt->execute([
            'script_id' => $scriptId,
            'upload_id' => (string) ($upload['ID'] ?? ''),
            'nom_fichier' => $metaData['filename'] ?? ($upload['ID'] ?? 'video'),
            'taille' => (int) ($upload['Size'] ?? 0),
            'depose_par' => $deposeParId,
        ]);

        return new Response([]);
    }

    /** @param array<string, mixed> $event */
    private function extraireJeton(array $event): ?string
    {
        $valeurs = $event['HTTPRequest']['Header']['Authorization'] ?? null;
        $entete = is_array($valeurs) ? ($valeurs[0] ?? null) : $valeurs;

        if ($entete === null || !str_starts_with($entete, 'Bearer ')) {
            return null;
        }

        return substr($entete, strlen('Bearer '));
    }

    private function rejet(int $statut, string $message): Response
    {
        return new Response([
            'RejectUpload' => true,
            'HTTPResponse' => [
                'StatusCode' => $statut,
                'Body' => json_encode(['erreur' => $message], JSON_UNESCAPED_UNICODE),
                'Header' => ['Content-Type' => 'application/json'],
            ],
        ]);
    }

    private function scriptExiste(int $id): bool
    {
        $stmt = Database::connection()->prepare('SELECT 1 FROM scripts WHERE id = :id');
        $stmt->execute(['id' => $id]);

        return $stmt->fetchColumn() !== false;
    }
}
