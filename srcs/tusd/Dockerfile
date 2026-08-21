FROM tusproject/tusd:v2.10.0

USER root
RUN apk add --no-cache su-exec

COPY docker-entrypoint.sh /docker-entrypoint.sh
RUN chmod +x /docker-entrypoint.sh

ENTRYPOINT ["/docker-entrypoint.sh"]
