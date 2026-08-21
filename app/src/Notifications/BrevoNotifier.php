<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Support\Config;
use RuntimeException;

// Envoie un email via l'API Brevo (clé dans le secret brevo_api_key).
// Utilisé par MessageController — l'email est un simple relais du message
// enregistré en base, pas une notification automatique de statut de script
// (cf. le point encore en attente : portée du bouton "fin de cycle").
class BrevoNotifier
{
    public function envoyer(string $emailDestinataire, string $nomDestinataire, string $sujet, string $corps): void
    {
        $cle = Config::get('BREVO_API_KEY');
        if ($cle === null || $cle === '') {
            throw new RuntimeException('Clé API Brevo manquante (secrets/brevo_api_key.txt)');
        }

        $expediteurEmail = Config::get('BREVO_SENDER_EMAIL', 'noreply@example.com');
        $expediteurNom = Config::get('BREVO_SENDER_NOM', 'La Kompagnie');

        $corpsRequete = json_encode([
            'sender' => ['email' => $expediteurEmail, 'name' => $expediteurNom],
            'to' => [['email' => $emailDestinataire, 'name' => $nomDestinataire]],
            'subject' => $sujet,
            'textContent' => $corps,
        ], JSON_UNESCAPED_UNICODE);

        $contexte = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\napi-key: {$cle}\r\nAccept: application/json\r\n",
                'content' => $corpsRequete,
                'ignore_errors' => true,
                'timeout' => 10,
            ],
        ]);

        $reponse = @file_get_contents('https://api.brevo.com/v3/smtp/email', false, $contexte);
        $statut = $this->extraireStatut($http_response_header ?? []);

        if ($statut === null || $statut >= 300) {
            throw new RuntimeException(
                'Échec envoi Brevo (statut ' . ($statut ?? '?') . ') : ' . ($reponse !== false ? $reponse : 'pas de réponse')
            );
        }
    }

    /** @param array<int, string> $entetes */
    private function extraireStatut(array $entetes): ?int
    {
        foreach ($entetes as $entete) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $entete, $correspondance) === 1) {
                return (int) $correspondance[1];
            }
        }

        return null;
    }
}
