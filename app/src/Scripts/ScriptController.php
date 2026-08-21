<?php

declare(strict_types=1);

namespace App\Scripts;

use App\Blocs\BlockRecognizer;
use App\Http\Request;
use App\Http\Response;
use App\Support\Database;
use PDO;

class ScriptController
{
    private const STATUTS_VALIDES = ['brouillon', 'en_relecture', 'valide', 'envoye_monteur', 'monte'];

    public function list(Request $request): Response
    {
        $conditions = [];
        $valeurs = [];

        if (isset($request->query['dossier_id'])) {
            $conditions[] = 'dossier_id = :dossier_id';
            $valeurs['dossier_id'] = (int) $request->query['dossier_id'];
        }
        if (isset($request->query['atelier_id'])) {
            $conditions[] = 'atelier_id = :atelier_id';
            $valeurs['atelier_id'] = (int) $request->query['atelier_id'];
        }
        if (isset($request->query['statut']) && in_array($request->query['statut'], self::STATUTS_VALIDES, true)) {
            $conditions[] = 'statut = :statut';
            $valeurs['statut'] = $request->query['statut'];
        }
        // Par défaut, les scripts archivés n'apparaissent pas dans la liste courante.
        $conditions[] = 'archive = :archive';
        $valeurs['archive'] = isset($request->query['archive']) ? (int) (bool) $request->query['archive'] : 0;

        $sql = 'SELECT id, atelier_id, dossier_id, titre, statut, archive, cree_par, cree_le, maj_le FROM scripts';
        $sql .= ' WHERE ' . implode(' AND ', $conditions) . ' ORDER BY maj_le DESC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($valeurs);

        return new Response(['scripts' => $stmt->fetchAll()]);
    }

    public function show(Request $request): Response
    {
        $script = $this->trouver(Database::connection(), (int) $request->params['id']);
        if ($script === null) {
            return new Response(['erreur' => 'Script introuvable'], 404);
        }

        return new Response(['script' => $script]);
    }

    public function create(Request $request): Response
    {
        $titre = trim((string) ($request->body['titre'] ?? ''));
        if ($titre === '') {
            return new Response(['erreur' => 'Le titre est requis'], 422);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare(
            'INSERT INTO scripts (atelier_id, dossier_id, titre, contenu_markdown, contenu_brut_markdown, cree_par)
             VALUES (:atelier_id, :dossier_id, :titre, :contenu, :contenu_brut, :cree_par)'
        );
        $stmt->execute([
            'atelier_id' => $this->idOptionnel($request->body['atelier_id'] ?? null),
            'dossier_id' => $this->idOptionnel($request->body['dossier_id'] ?? null),
            'titre' => $titre,
            'contenu' => (string) ($request->body['contenu_markdown'] ?? ''),
            'contenu_brut' => $request->body['contenu_brut_markdown'] ?? null,
            'cree_par' => $request->utilisateur['id'],
        ]);

        return new Response(['id' => (int) $pdo->lastInsertId()], 201);
    }

    // Champs volontairement exclus ici : `statut` (-> changeStatus, déclenche la
    // notification) et `lien_frameio` (-> updateFrameioLink, permission séparée).
    public function update(Request $request): Response
    {
        $pdo = Database::connection();
        $id = (int) $request->params['id'];

        if ($this->trouver($pdo, $id) === null) {
            return new Response(['erreur' => 'Script introuvable'], 404);
        }

        $champsModifiables = [
            'titre' => 'string',
            'contenu_markdown' => 'string',
            'contenu_brut_markdown' => 'string',
            'dossier_id' => 'id',
            'atelier_id' => 'id',
            'lien_drive_contenu_video' => 'string',
            'lien_statut_production' => 'string',
            'lien_periodes_production' => 'string',
        ];

        $champs = [];
        $valeurs = ['id' => $id];

        foreach ($champsModifiables as $nom => $type) {
            if (!array_key_exists($nom, $request->body)) {
                continue;
            }
            $champs[] = "{$nom} = :{$nom}";
            $valeurs[$nom] = $type === 'id'
                ? $this->idOptionnel($request->body[$nom])
                : (string) $request->body[$nom];
        }

        if ($champs === []) {
            return new Response(['ok' => true]);
        }

        $pdo->prepare('UPDATE scripts SET ' . implode(', ', $champs) . ' WHERE id = :id')->execute($valeurs);

        return new Response(['ok' => true]);
    }

    public function changeStatus(Request $request): Response
    {
        $statut = (string) ($request->body['statut'] ?? '');
        if (!in_array($statut, self::STATUTS_VALIDES, true)) {
            return new Response(['erreur' => 'Statut invalide'], 422);
        }

        $pdo = Database::connection();
        $script = $this->trouver($pdo, (int) $request->params['id']);
        if ($script === null) {
            return new Response(['erreur' => 'Script introuvable'], 404);
        }

        $pdo->prepare('UPDATE scripts SET statut = :statut WHERE id = :id')
            ->execute(['statut' => $statut, 'id' => $script['id']]);

        if ($statut === 'valide') {
            // TODO: appeler App\Notifications\BrevoNotifier une fois ce module
            // écrit — email automatique au monteur (fonctionnalité 7 du plan).
        }

        return new Response(['ok' => true]);
    }

    public function updateFrameioLink(Request $request): Response
    {
        $pdo = Database::connection();
        $id = (int) $request->params['id'];

        if ($this->trouver($pdo, $id) === null) {
            return new Response(['erreur' => 'Script introuvable'], 404);
        }

        $pdo->prepare('UPDATE scripts SET lien_frameio = :lien WHERE id = :id')
            ->execute(['lien' => (string) ($request->body['lien_frameio'] ?? ''), 'id' => $id]);

        return new Response(['ok' => true]);
    }

    public function archive(Request $request): Response
    {
        $pdo = Database::connection();
        $id = (int) $request->params['id'];

        if ($this->trouver($pdo, $id) === null) {
            return new Response(['erreur' => 'Script introuvable'], 404);
        }

        $pdo->prepare('UPDATE scripts SET archive = TRUE, archive_le = NOW() WHERE id = :id')
            ->execute(['id' => $id]);

        return new Response(['ok' => true]);
    }

    public function recognizeBlocs(Request $request): Response
    {
        $pdo = Database::connection();
        $script = $this->trouver($pdo, (int) $request->params['id']);
        if ($script === null) {
            return new Response(['erreur' => 'Script introuvable'], 404);
        }

        // Les deux sources reconnaissables : le catalogue de blocs Scratch
        // (figé) et tous les catalogues additionnels créés par root.
        $blocs = $pdo->query(
            'SELECT b.texte_exact, i.nom_fichier
             FROM blocs b LEFT JOIN images i ON i.id = b.image_id'
        )->fetchAll();
        $entrees = $pdo->query(
            'SELECT e.texte_exact, i.nom_fichier
             FROM entrees_catalogue e LEFT JOIN images i ON i.id = e.image_id'
        )->fetchAll();

        $trouvailles = (new BlockRecognizer())->reconnaitre($script['contenu_markdown'], [...$blocs, ...$entrees]);

        $contenu = $script['contenu_markdown'];
        $decalage = 0;
        $insertions = 0;

        foreach ($trouvailles as $trouvaille) {
            if ($trouvaille['nom_fichier'] === null) {
                continue; // reconnu, mais aucune image associée à insérer
            }

            $position = $trouvaille['position'] + strlen($trouvaille['texte_trouve']) + $decalage;
            $balise = "\n![{$trouvaille['texte_trouve']}](/images/{$trouvaille['nom_fichier']})\n";
            $contenu = substr_replace($contenu, $balise, $position, 0);
            $decalage += strlen($balise);
            $insertions++;
        }

        if ($insertions > 0) {
            $pdo->prepare('UPDATE scripts SET contenu_markdown = :contenu WHERE id = :id')
                ->execute(['contenu' => $contenu, 'id' => $script['id']]);
        }

        return new Response([
            'blocs_reconnus' => count($trouvailles),
            'images_inserees' => $insertions,
            'contenu_markdown' => $contenu,
        ]);
    }

    public function delete(Request $request): Response
    {
        // Suppression manuelle et définitive, réservée à root (voir routes.php).
        // ON DELETE CASCADE sur commentaires_script et videos.
        Database::connection()
            ->prepare('DELETE FROM scripts WHERE id = :id')
            ->execute(['id' => (int) $request->params['id']]);

        return new Response(['ok' => true]);
    }

    /** @return array<string, mixed>|null */
    private function trouver(PDO $pdo, int $id): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM scripts WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $script = $stmt->fetch();

        return $script === false ? null : $script;
    }

    private function idOptionnel(mixed $valeur): ?int
    {
        return $valeur === null || $valeur === '' ? null : (int) $valeur;
    }
}
