#!/usr/bin/env bash
set -euo pipefail

# Déclenché par Ofelia (@daily) dans le conteneur "jobs".
# Nettoyage de secours : un fichier qui traîne encore dans le tampon tusd
# après ce délai a forcément un transfert resté bloqué ou en échec répété
# (le cas normal est déjà purgé par transfer-videos.sh juste après succès).

JOURS_RETENTION=2

find /data -maxdepth 1 -type f -mtime "+${JOURS_RETENTION}" -print -delete
echo "[purge-buffer] fichiers du tampon plus vieux que ${JOURS_RETENTION} jours supprimés"
