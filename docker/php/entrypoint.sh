#!/bin/sh
# Production entrypoint: cache config/routes/views (env comes from env_file), then run the command.
set -e
php artisan optimize >/dev/null
exec "$@"
