#!/usr/bin/env sh
# Deploy or update on the server, from the project folder:
#   APP_DOMAIN=app.example.com ./deploy.sh
set -eu

: "${APP_DOMAIN:?Set APP_DOMAIN, e.g. APP_DOMAIN=app.example.com ./deploy.sh}"
export APP_DOMAIN

COMPOSE="docker compose -f docker-compose.prod.yml"

$COMPOSE build
$COMPOSE up -d db
$COMPOSE run --rm php php artisan migrate --force
$COMPOSE up -d --force-recreate php queue scheduler caddy

echo "Deployed to https://$APP_DOMAIN"
