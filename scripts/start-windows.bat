@echo off
:: OldPipe Windows Start Script

:: Check Docker Engine
echo Checking Docker Engine status...
docker info >nul 2>&1
if %errorLevel% neq 0 (
    echo Docker Engine is not running.
    echo Please start Docker Desktop first.
    pause
    exit /b
)
echo Docker Engine is running.

:: Copy .env.example to .env if .env doesn't exist
if not exist .env (
    if exist .env.example (
        copy .env.example .env
        echo Created .env from .env.example
    ) else (
        echo .env.example not found!
        pause
        exit /b
    )
)

echo Starting OldPipe containers...
docker compose up -d --build
echo OldPipe is starting. Open http://localhost in your browser.

:: Node.js proxy (optional, port 3000)
echo.
echo "Want the extra Node.js proxy running?"
echo "It'll be available at http://localhost:3000/api/youtube/proxy"
echo "Just make sure the 'node' service is in docker-compose.yml"
echo "And set PROXY_TYPE=socks5 in .env if using SOCKS5"
echo.

:: Wait a moment and check
timeout /t 5 /nobreak >nul
docker compose ps