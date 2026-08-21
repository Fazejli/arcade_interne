<?php

declare(strict_types=1);

namespace App\Blocs;

// Bouton "Reconnaître les blocs" : construit une regex à la volée depuis le
// gabarit `texte_exact` de chaque bloc (les [placeholders] deviennent des
// groupes de capture génériques), déclenché à la demande. Déterministe,
// pas de LLM. Mode "texte exact" : correspondance sensible à la casse,
// aucune table d'alias (voir décisions verrouillées).
class BlockRecognizer
{
    /**
     * @param array<int, array<string, mixed>> $blocs chaque bloc doit au moins contenir 'texte_exact'
     * @return array<int, array<string, mixed>> les mêmes blocs enrichis de 'position' et 'texte_trouve',
     *                                          triés par position d'apparition dans le texte
     */
    public function reconnaitre(string $contenuMarkdown, array $blocs): array
    {
        $trouvailles = [];

        foreach ($blocs as $bloc) {
            $motif = $this->gabaritVersRegex((string) $bloc['texte_exact']);

            if (preg_match_all($motif, $contenuMarkdown, $correspondances, PREG_OFFSET_CAPTURE) > 0) {
                foreach ($correspondances[0] as [$texteTrouve, $position]) {
                    $trouvailles[] = $bloc + ['position' => $position, 'texte_trouve' => $texteTrouve];
                }
            }
        }

        usort($trouvailles, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return $trouvailles;
    }

    private function gabaritVersRegex(string $gabarit): string
    {
        // Découpe sur les [placeholders], échappe chaque segment littéral,
        // puis rejoint avec un joker non-gourmand (ne traverse pas les lignes).
        $segments = preg_split('/\[[^\]]*\]/', $gabarit) ?: [$gabarit];
        $motif = implode('(.+?)', array_map(static fn (string $s): string => preg_quote($s, '#'), $segments));

        return '#' . $motif . '#u';
    }
}
