FROM certbot/certbot:v2.11.0

# L'image officielle certbot/certbot exécute une commande puis s'arrête ;
# on la garde en vie pour que le renouvellement soit déclenché par Ofelia
# via ofelia.job-exec (docker exec) plutôt que par un cron interne.
ENTRYPOINT []
CMD ["sh", "-c", "trap exit TERM; while :; do sleep 3600 & wait; done"]
