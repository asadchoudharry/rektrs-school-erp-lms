# syntax=docker/dockerfile:1.7

FROM caddy:2.10.2-alpine
COPY docker/gateway/Caddyfile /etc/caddy/Caddyfile
EXPOSE 8080
HEALTHCHECK --interval=10s --timeout=4s --start-period=20s --retries=8 \
  CMD wget -qO- http://127.0.0.1:8080/ >/dev/null || exit 1
