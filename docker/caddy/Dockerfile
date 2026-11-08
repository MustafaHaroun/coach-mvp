# Builds both Angular apps and serves them with Caddy, which also proxies the API to php-fpm.

FROM node:24-alpine AS coach
WORKDIR /app
COPY coach/package.json coach/package-lock.json ./
RUN npm ci
COPY coach/ ./
RUN npx ng build

FROM node:24-alpine AS client
WORKDIR /app
COPY client/package.json client/package-lock.json ./
RUN npm ci
COPY client/ ./
RUN npx ng build

FROM caddy:2-alpine
COPY docker/caddy/Caddyfile /etc/caddy/Caddyfile
COPY --from=coach /app/dist/coach/browser /srv/coach
COPY --from=client /app/dist/client/browser /srv/client
# Caddy only needs Laravel's public/ folder to route requests to php-fpm.
COPY api/public /var/www/api/public
