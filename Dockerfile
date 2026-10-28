FROM dunglas/frankenphp:php8.5-alpine

LABEL maintainer="Lumen Pink <hi@lumen.pink>"
LABEL org.opencontainers.image.title="Biruta"
LABEL org.opencontainers.image.description="Telemetria PWA pessoal e ingestão para Obsidian Vault"

ENV SERVER_NAME=":8080" \
    CADDYFILE="/etc/caddy/Caddyfile" \
    VAULT_DIR="/vault"

# Ponto de montagem para o vault de telemetria
RUN mkdir -p /vault && \
    chown -R 1000:1000 /vault

WORKDIR /app

# Biruta opera com zero dependências externas em runtime
COPY index.php /app/index.php
COPY Caddyfile /etc/caddy/Caddyfile

# Healthcheck nativo
HEALTHCHECK --interval=30s --timeout=3s --start-period=5s --retries=3 \
    CMD curl -f http://localhost:8080/?manifest=1 || exit 1

EXPOSE 8080

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
