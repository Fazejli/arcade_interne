<?php

declare(strict_types=1);

// Bootstrap : crée le compte root, à exécuter une seule fois après le premier
// démarrage de la stack (aucune route API ne peut créer ce premier compte,
// puisque POST /api/comptes exige déjà d'être connecté en root).
//
// Usage : docker compose exec php-fpm php bin/creer-compte-root.php <email> <mot_de_passe> <nom_affiche>

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Support\Database;

[, $email, $motDePasse, $nomAffiche] = array_pad($argv, 4, null);

if ($email === null || $motDePasse === null || $nomAffiche === null) {
    fwrite(STDERR, "Usage: php bin/creer-compte-root.php <email> <mot_de_passe> <nom_affiche>\n");
    exit(1);
}

$pdo = Database::connection();

$existeDeja = (int) $pdo->query('SELECT COUNT(*) FROM utilisateurs WHERE est_root = TRUE')->fetchColumn();
if ($existeDeja > 0) {
    fwrite(STDERR, "Un compte root existe déjà — rien à faire.\n");
    exit(1);
}

$stmt = $pdo->prepare(
    'INSERT INTO utilisateurs (email, mot_de_passe_hash, nom_affiche, est_root, actif)
     VALUES (:email, :hash, :nom, TRUE, TRUE)'
);
$stmt->execute([
    'email' => $email,
    'hash' => password_hash($motDePasse, PASSWORD_DEFAULT),
    'nom' => $nomAffiche,
]);

echo "Compte root créé (id " . $pdo->lastInsertId() . ").\n";
