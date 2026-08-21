#!/bin/sh
set -e

# Le volume Docker tusd_buffer appartient à root par défaut ; l'image
# officielle tusd tourne en utilisateur non-root (tusd:tusd) et doit
# pouvoir y écrire (même correctif que pour images_data côté php-fpm).
chown -R tusd:tusd /data

exec su-exec tusd /usr/local/bin/tusd "$@"
