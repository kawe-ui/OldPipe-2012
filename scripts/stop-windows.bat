@echo off
:: OldPipe Windows Stop Script

echo Stopping OldPipe containers...
docker compose down

echo OldPipe containers stopped.
echo Run docker compose up -d to restart.