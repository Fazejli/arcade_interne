<?php

declare(strict_types=1);

namespace App\Http;

class Request
{
    /** @var array<string, mixed>|null compte connecté, injecté par le Router — null si non authentifié */
    public ?array $utilisateur = null;

    /**
     * @param array<string, string> $params  paramètres extraits du chemin ({id} etc.)
     * @param array<string, mixed>  $query   $_GET
     * @param array<string, mixed>  $body    corps JSON décodé, ou $_POST pour un formulaire multipart
     * @param array<string, mixed>  $fichiers $_FILES (upload d'images — les vidéos passent par tusd, pas par ici)
     * @param array<string, string> $headers en-têtes HTTP, clés en minuscules
     */
    private function __construct(
        public readonly array $params,
        public readonly array $query,
        public readonly array $body,
        public readonly array $fichiers,
        public readonly array $headers,
    ) {
    }

    public static function fromGlobals(array $params): self
    {
        $corpsBrut = file_get_contents('php://input') ?: '';
        $corps = json_decode($corpsBrut, true);

        return new self(
            params: $params,
            query: $_GET,
            body: is_array($corps) ? $corps : $_POST,
            fichiers: $_FILES,
            headers: self::headersDepuisServer($_SERVER),
        );
    }

    public function bearerToken(): ?string
    {
        $entete = $this->headers['authorization'] ?? null;
        if ($entete === null || !str_starts_with($entete, 'Bearer ')) {
            return null;
        }

        return substr($entete, strlen('Bearer '));
    }

    /** @param array<string, mixed> $server */
    private static function headersDepuisServer(array $server): array
    {
        $headers = [];
        foreach ($server as $cle => $valeur) {
            if (str_starts_with($cle, 'HTTP_')) {
                $nom = strtolower(str_replace('_', '-', substr($cle, 5)));
                $headers[$nom] = (string) $valeur;
            }
        }
        if (isset($server['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $server['CONTENT_TYPE'];
        }

        return $headers;
    }
}
