<?php

declare(strict_types=1);

namespace App\Charte;

use App\Http\Request;
use App\Http\Response;
use App\Support\Database;

// Document unique de charte DA (table `charte`, une seule ligne, id figé à 1).
class CharteController
{
    public function show(Request $request): Response
    {
        $charte = Database::connection()
            ->query('SELECT contenu_markdown, maj_par, maj_le FROM charte WHERE id = 1')
            ->fetch();

        return new Response(['charte' => $charte]);
    }

    public function update(Request $request): Response
    {
        $stmt = Database::connection()->prepare(
            'UPDATE charte SET contenu_markdown = :contenu, maj_par = :maj_par WHERE id = 1'
        );
        $stmt->execute([
            'contenu' => (string) ($request->body['contenu_markdown'] ?? ''),
            'maj_par' => $request->utilisateur['id'],
        ]);

        return new Response(['ok' => true]);
    }
}
