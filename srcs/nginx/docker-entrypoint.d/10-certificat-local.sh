#!/bin/sh
# Exécuté automatiquement par l'entrypoint standard de l'image nginx
# officielle (tout script dans /docker-entrypoint.d/ est lancé avant nginx).
#
# En production, certbot dépose le vrai certificat à ce chemin avant que
# nginx n'en ait besoin. En local (pas de domaine public, pas de certbot
# fonctionnel), on génère un certificat auto-signé jetable pour que nginx
# démarre quand même — navigateur/curl afficheront un avertissement TLS,
# ce qui est normal et sans conséquence pour un test local.
set -e

DOMAIN_NAME="${DOMAIN_NAME:-localhost}"
CERT_DIR="/etc/letsencrypt/live/${DOMAIN_NAME}"

if [ ! -f "${CERT_DIR}/fullchain.pem" ]; then
    echo "[nginx] Aucun certificat trouvé pour ${DOMAIN_NAME}, génération d'un certificat auto-signé local."
    mkdir -p "${CERT_DIR}"
    openssl req -x509 -nodes -days 1 -newkey rsa:2048 \
        -subj "/CN=${DOMAIN_NAME}" \
        -keyout "${CERT_DIR}/privkey.pem" \
        -out "${CERT_DIR}/fullchain.pem"
fi
