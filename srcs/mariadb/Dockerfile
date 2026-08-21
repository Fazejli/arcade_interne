FROM mariadb:11.4

# Contexte de build = racine du projet (voir docker-compose.yml) pour pouvoir
# copier db/schema.sql sans le dupliquer dans srcs/mariadb/.
# Exécuté automatiquement par l'image officielle au premier démarrage
# (volume mariadb_data vide uniquement — pas de ré-exécution ensuite).
COPY db/schema.sql /docker-entrypoint-initdb.d/01-schema.sql
