#!/usr/bin/env bash
set -euo pipefail

# Déclenché par Ofelia (@every 5m) dans le conteneur "jobs".
# Pousse vers la VM de stockage les vidéos dont le transfert est en attente,
# et purge le tampon local tusd (/data, volume partagé avec le conteneur tusd)
# une fois le transfert réussi.

DB_PASSWORD="$(cat "$DB_PASSWORD_FILE")"

requete() {
    mariadb -h "$DB_HOST" -u "$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" -N -e "$1"
}

requete "SELECT id, upload_id, nom_fichier FROM videos WHERE statut_transfert = 'en_attente'" \
    | while IFS=$'\t' read -r id upload_id nom_fichier; do
        fichier_local="/data/${upload_id}"

        if [ ! -f "$fichier_local" ]; then
            echo "[transfer-videos] fichier introuvable pour la vidéo ${id} (upload ${upload_id}), ignoré"
            continue
        fi

        destination="script-${id}-${nom_fichier}"

        if scp -i "$STORAGE_VM_SSH_KEY_FILE" -o StrictHostKeyChecking=accept-new \
            "$fichier_local" "${STORAGE_VM_USER}@${STORAGE_VM_HOST}:/videos/${destination}"; then
            requete "UPDATE videos SET statut_transfert = 'transfere', chemin_stockage = '/videos/${destination}', transfere_le = NOW() WHERE id = ${id}"
            rm -f "$fichier_local" "${fichier_local}.info"
            echo "[transfer-videos] vidéo ${id} transférée et purgée du tampon local"
        else
            requete "UPDATE videos SET statut_transfert = 'echec' WHERE id = ${id}"
            echo "[transfer-videos] échec du transfert pour la vidéo ${id}"
        fi
    done
