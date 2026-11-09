#!/usr/bin/env sh
# Deploy or update on the server, from the project folder:
#   APP_DOMAIN=app.example.com ./deploy.sh
# With Postgres on the same server instead of a managed database:
#   APP_DOMAIN=app.example.com LOCAL_DB=1 ./deploy.sh
set -eu

: "${APP_DOMAIN:?Set APP_DOMAIN, e.g. APP_DOMAIN=app.example.com ./deploy.sh}"
export APP_DOMAIN

COMPOSE="docker compose -f docker-compose.prod.yml"
if [ "${LOCAL_DB:-0}" = "1" ]; then
  COMPOSE="$COMPOSE --profile local-db"
fi

$COMPOSE build
if [ "${LOCAL_DB:-0}" = "1" ]; then
  $COMPOSE up -d db
fi
$COMPOSE run --rm php php artisan migrate --force
$COMPOSE up -d --force-recreate php queue scheduler caddy   # workers restart and load the new code

echo "Deployed to https://$APP_DOMAIN"
