#!/bin/bash
set -e

echo "Pulling latest code..."
git pull origin main

echo "Rebuilding containers..."
docker compose --env-file .env.docker up -d --build

echo "Running migrations..."
docker compose --env-file .env.docker exec app php bin/console doctrine:migrations:migrate --no-interaction

echo "Clearing cache..."
docker compose --env-file .env.docker exec app php bin/console cache:clear

echo "Checking health..."
sleep 2
curl -f http://localhost/health || exit 1

echo "Deployment completed successfully."
