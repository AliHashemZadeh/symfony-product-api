#!/bin/bash
set -e

docker compose -f compose.yaml -f compose.dev.yaml --env-file .env.docker up -d --build
