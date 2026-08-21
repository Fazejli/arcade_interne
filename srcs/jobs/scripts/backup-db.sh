#!/usr/bin/env bash
set -euo pipefail

# Déclenché par Ofelia (@daily) dans le conteneur "jobs".
#
# Intention :
#   1. mysqldump via mariadb-client vers mariadb:3306 (identifiants dans
#      DB_USER / DB_PASSWORD_FILE)
#   2. Chiffrement du dump (gnupg symétrique, passphrase via secret dédié
#      à ajouter — pas encore dans docker-compose.yml)
#   3. rsync du dump chiffré vers ${STORAGE_VM_USER}@${STORAGE_VM_HOST}:/sauvegardes/
#   4. Rotation locale/distante selon la politique de rétention actée
#      (7 jours + 4 semaines + 3 mois)

echo "[backup-db] TODO: implémentation métier (étape 4 du plan)"
