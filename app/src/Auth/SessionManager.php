<?php

declare(strict_types=1);

namespace App\Auth;

use App\Support\Database;
use DateTimeImmutable;
use PDO;

// Création/validation/révocation des jetons de la table `sessions`.
// Jeton "Bearer" opaque : seul son hash SHA-256 est stocké en base.
class SessionManager
{
    private const DUREE_SESSION_SECONDES = 60 * 60 * 24 * 7; // 7 jours

    public static function creer(int $utilisateurId): string
    {
        $jeton = bin2hex(random_bytes(32));
        $expireLe = (new DateTimeImmutable())->modify('+' . self::DUREE_SESSION_SECONDES . ' seconds');

        $stmt = Database::connection()->prepare(
            'INSERT INTO sessions (utilisateur_id, jeton_hash, expire_le)
             VALUES (:utilisateur_id, :jeton_hash, :expire_le)'
        );
        $stmt->execute([
            'utilisateur_id' => $utilisateurId,
            'jeton_hash' => hash('sha256', $jeton),
            'expire_le' => $expireLe->format('Y-m-d H:i:s'),
        ]);

        return $jeton;
    }

    public static function revoquer(string $jeton): void
    {
        $stmt = Database::connection()->prepare('DELETE FROM sessions WHERE jeton_hash = :jeton_hash');
        $stmt->execute(['jeton_hash' => hash('sha256', $jeton)]);
    }

    /** @return array<string, mixed>|null */
    public static function utilisateurPourJeton(string $jeton): ?array
    {
        $pdo = Database::connection();

        $stmt = $pdo->prepare(
            'SELECT u.id, u.email, u.nom_affiche, u.est_root, u.actif
             FROM sessions s
             JOIN utilisateurs u ON u.id = s.utilisateur_id
             WHERE s.jeton_hash = :jeton_hash AND s.expire_le > NOW()'
        );
        $stmt->execute(['jeton_hash' => hash('sha256', $jeton)]);
        $utilisateur = $stmt->fetch();

        if ($utilisateur === false || !(bool) $utilisateur['actif']) {
            return null;
        }

        $utilisateur['id'] = (int) $utilisateur['id'];
        $utilisateur['est_root'] = (bool) $utilisateur['est_root'];
        $utilisateur['permissions'] = $utilisateur['est_root']
            ? []
            : self::permissionsAutorisees($pdo, $utilisateur['id']);

        return $utilisateur;
    }

    /** @return list<string> */
    private static function permissionsAutorisees(PDO $pdo, int $utilisateurId): array
    {
        $stmt = $pdo->prepare(
            'SELECT cle FROM permissions_utilisateur WHERE utilisateur_id = :id AND autorise = TRUE'
        );
        $stmt->execute(['id' => $utilisateurId]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
