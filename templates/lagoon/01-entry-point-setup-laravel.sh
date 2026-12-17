#!/bin/sh

# Loading environment variables from .env and friends
source /lagoon/entrypoints/50-dotenv.sh

# Generate some additional environment variables
source /lagoon/entrypoints/55-generate-env.sh

if [ -z "$APP_URL" ]; then
      echo "Setting APP_URL to $LAGOON_ROUTE"
      export APP_URL=$LAGOON_ROUTE

      if [ -f "/app/.env" ]; then
        APP_URL_EXISTS=`grep APP_URL .env || echo`
      fi

      if [ -z "$APP_URL_EXISTS" ]; then
        echo "APP_URL=$LAGOON_ROUTE" >> /app/.env
      fi
fi

if [ "$APP_ENV" == "local" ]; then
      echo "Setting local APP_ENV to $LAGOON_ENVIRONMENT"
      export APP_ENV=$LAGOON_ENVIRONMENT

      if [ -f "/app/.env" ]; then
        APP_ENV_EXISTS=`grep APP_ENV .env || echo`
      fi

      if [ -z "$APP_ENV_EXISTS" ]; then
      	echo "APP_ENV=$LAGOON_ENVIRONMENT" >> /app/.env
      fi
fi

if [ -z "$APP_ENV" ]; then
      echo "Setting empty APP_ENV to $LAGOON_ENVIRONMENT"
      export APP_ENV=$LAGOON_ENVIRONMENT

      if [ -f "/app/.env" ]; then
        APP_ENV_EXISTS=`grep APP_ENV .env || echo`
      fi

      if [ -z "$APP_ENV_EXISTS" ]; then
      	echo "APP_ENV=$LAGOON_ENVIRONMENT" >> /app/.env
      fi
fi

mkdir -p /app/storage/framework/sessions
mkdir -p /app/storage/framework/views
mkdir -p /app/storage/framework/cache
mkdir -p /app/storage/framework/cache/data
mkdir -p /app/storage/app/public
mkdir -p /app/storage/logs
mkdir -p /app/storage/debugbar

cd /app

if [ -f "artisan" ] && [ -f "vendor/autoload.php" ] && [ -z "$APP_KEY" ]; then
      echo "WARNING: APP_KEY not set as environment variable. This will invalidate sessions on each deployment."
      echo "Please set APP_KEY as environment variable in Lagoon."

      # Only generate if absolutely necessary (for initial setup)
      # The key stays out of the output: the container log is collected and readable beyond who may hold the key.
      APP_KEY=`php artisan key:generate --show --no-ansi`
      export APP_KEY=$APP_KEY

      if [ -f "/app/.env" ]; then
        APP_KEY_EXISTS=`grep APP_KEY .env || echo`
      fi

      if [ -z "$APP_KEY_EXISTS" ]; then
        echo "APP_KEY=$APP_KEY" >> /app/.env
      fi
fi

# bootstrap/cache is not on the shared volume, so every container builds its own caches,
# from its own environment. The views are compiled once into the shared volume by the
# post-rollout task in .lagoon.yml.
if [ "$LAGOON_ENVIRONMENT_TYPE" = "production" ] && [ -f "artisan" ] && [ -f "vendor/autoload.php" ]; then
      # optimize exits 0 even when one of its tasks fails, so the cache files are the real result.
      # The "|| true" keeps a crash or timeout from ending the entrypoint, which runs under set -e in the cli image.
      OPTIMIZE_OUTPUT=`timeout 120 php artisan optimize --except=views --no-interaction --no-ansi 2>&1` || true

      if [ ! -f "bootstrap/cache/config.php" ] || [ ! -f "bootstrap/cache/routes-v7.php" ] || [ ! -f "bootstrap/cache/events.php" ]; then
            echo "WARNING: php artisan optimize failed, this container runs without some of the config, route and event caches."
            echo "$OPTIMIZE_OUTPUT"
      fi

      unset OPTIMIZE_OUTPUT
fi
