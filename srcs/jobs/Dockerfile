FROM alpine:3.20

RUN apk add --no-cache bash openssh-client rsync mariadb-client gnupg coreutils tzdata

COPY scripts/ /scripts/
RUN chmod +x /scripts/*.sh

# Conteneur maintenu en vie pour qu'Ofelia puisse y exécuter les jobs
# (ofelia.job-exec = docker exec dans un conteneur déjà démarré).
CMD ["sleep", "infinity"]
