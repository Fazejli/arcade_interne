<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\SessionManager;

// Routeur minimal (pas de framework) : fait correspondre méthode+chemin à un
// contrôleur d'après app/src/Http/routes.php, authentifie via le jeton
// "Bearer", puis vérifie le niveau d'accès de la route avant d'appeler l'action.
class Router
{
    /** @var array<int, array{0: string, 1: string, 2: class-string, 3: string, 4: string}> */
    private array $routes;

    public function __construct(?array $routes = null)
    {
        $this->routes = $routes ?? require __DIR__ . '/routes.php';
    }

    public function dispatch(string $method, string $uri): void
    {
        $chemin = rtrim((string) (parse_url($uri, PHP_URL_PATH) ?? '/'), '/');
        $chemin = $chemin === '' ? '/' : $chemin;

        foreach ($this->routes as [$routeMethod, $routePath, $controllerClass, $action, $acces]) {
            if ($routeMethod !== $method) {
                continue;
            }

            $params = $this->correspond($routePath, $chemin);
            if ($params === null) {
                continue;
            }

            $request = Request::fromGlobals($params);
            $utilisateur = $this->authentifie($request);

            if (!$this->autorise($acces, $utilisateur)) {
                $this->repondNonAutorise($utilisateur === null);

                return;
            }

            $request->utilisateur = $utilisateur;

            $controleur = new $controllerClass();
            $controleur->$action($request)->send();

            return;
        }

        (new Response(['erreur' => 'Route inconnue'], 404))->send();
    }

    /** @return array<string, string>|null */
    private function correspond(string $routePath, string $chemin): ?array
    {
        $motif = preg_replace('#\{[a-zA-Z_]+\}#', '([^/]+)', $routePath);
        if (!preg_match('#^' . $motif . '$#', $chemin, $captures)) {
            return null;
        }

        preg_match_all('#\{([a-zA-Z_]+)\}#', $routePath, $noms);
        array_shift($captures);

        return array_combine($noms[1], $captures);
    }

    /** @return array<string, mixed>|null */
    private function authentifie(Request $request): ?array
    {
        $jeton = $request->bearerToken();

        return $jeton === null ? null : SessionManager::utilisateurPourJeton($jeton);
    }

    /** @param array<string, mixed>|null $utilisateur */
    private function autorise(string $acces, ?array $utilisateur): bool
    {
        if ($acces === 'public') {
            return true;
        }

        if ($utilisateur === null) {
            return false;
        }

        if ($acces === 'auth') {
            return true;
        }

        if ($acces === 'root') {
            return $utilisateur['est_root'] === true;
        }

        if (str_starts_with($acces, 'perm:')) {
            if ($utilisateur['est_root'] === true) {
                return true;
            }

            return in_array(substr($acces, strlen('perm:')), $utilisateur['permissions'], true);
        }

        return false;
    }

    private function repondNonAutorise(bool $nonAuthentifie): void
    {
        $status = $nonAuthentifie ? 401 : 403;
        $message = $nonAuthentifie ? 'Non authentifié' : 'Accès refusé';

        (new Response(['erreur' => $message], $status))->send();
    }
}
