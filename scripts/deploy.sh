#!/bin/bash
set -e

cd /home/ubuntu/dev/symfony-product-api

echo "Syncing deploy files..."
git pull origin main

source /home/ubuntu/.deploy-secrets

SHA=$(echo "$SSH_ORIGINAL_COMMAND" | sed -n 's/^SHA=//p')

if [ -z "$SHA" ]; then
  echo "No SHA provided, aborting"
  exit 1
fi

echo "Logging into GHCR..."
echo "$GHCR_PULL_TOKEN" | docker login ghcr.io -u alihashemzadeh --password-stdin

echo "Pulling image for $SHA..."
docker pull ghcr.io/alihashemzadeh/symfony-product-api:$SHA

echo "Restarting containers..."
IMAGE_TAG=$SHA docker compose --env-file .env.docker up -d
# restart, not reload: git pull replaces default.conf, and the running container still mounts the old file.
docker compose --env-file .env.docker restart nginx

echo "Running migrations..."
docker compose --env-file .env.docker exec app php bin/console doctrine:migrations:migrate --no-interaction

echo "Clearing cache..."
docker compose --env-file .env.docker exec app php bin/console cache:clear

echo "Checking health..."
for attempt in $(seq 1 15); do
  curl -fsS http://localhost/health && break
  [ "$attempt" -eq 15 ] && exit 1
  sleep 2
done

echo "Deployment completed successfully."

# Cleanup only runs after a healthy deploy (a failed health check exits above).
# "|| true" keeps set -e from turning a cleanup failure into a failed deploy.
echo "Pruning unused images..."
docker image prune -a -f || true
df -h / || true
