#!/bin/sh
set -e

if [ ! -f /var/www/html/vendor/autoload.php ]; then
    composer install --no-interaction --optimize-autoloader --no-progress
fi

# Le volume Docker images_data appartient à root par défaut ; php-fpm tourne
# en www-data et doit pouvoir y écrire (upload d'images).
mkdir -p /var/www/html/storage/images
chown -R www-data:www-data /var/www/html/storage/images

exec php-fpm
