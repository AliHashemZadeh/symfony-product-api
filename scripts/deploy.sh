#!/bin/bash
set -e

echo "Pulling latest code..."
git pull origin main

echo "Rebuilding and restarting containers..."
docker compose --env-file .env.docker up -d --build

echo "Running migrations..."
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction

echo "Clearing cache..."
docker compose exec app php bin/console cache:clear

echo "Done."
