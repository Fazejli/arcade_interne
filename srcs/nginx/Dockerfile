FROM nginx:1.27-alpine

RUN apk add --no-cache openssl

COPY conf/default.conf.template /etc/nginx/templates/default.conf.template
COPY docker-entrypoint.d/10-certificat-local.sh /docker-entrypoint.d/10-certificat-local.sh
RUN chmod +x /docker-entrypoint.d/10-certificat-local.sh

EXPOSE 80 443
