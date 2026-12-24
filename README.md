# OldPipe

OldPipe is a 2012 Cosmic Panda (YouTube 2012) Frontend project that is built using the InnerTube API, and also uses `yt-dlp`, `ffmpeg`, proxy with router and a lot of other stuff.

![OldPipe logo](assets/logo/OldPipe.png)

![PHP](https://img.shields.io/badge/PHP-8.5.8-blue?style=for-the-badge)
![Docker](https://img.shields.io/badge/Docker-20.10-green?style=for-the-badge)

## Table of Contents

1. [Quick Start](#quick-start)
2. [Windows Installation](#windows-installation)
3. [XAMPP + Fiddler (Alternative)](#xampp--fiddler-alternative)
4. [Linux/macOS Installation](#linuxmacos-installation)
5. [Manual Installation](#manual-installation)
6. [HTTPS Configuration](#https-configuration)
7. [Troubleshooting](#troubleshooting)


## Quick Start

### Using Docker (recommended)

```bash
# 1. Copy environment file (Windows cmd; on Linux/macOS use: cp .env.example .env)
copy .env.example .env

# 2. Start the stack (includes optional Node.js proxy server)
docker compose up -d --build

# 3. Open your browser (Windows; on Linux/macOS open http://localhost)
start http://localhost
```
In Docker, you don't need to download PHP separately—it comes with the image when you run `docker compose up -d --build` (or `docker compose pull`, if the image is already built).

If you need a specific version or tag, check `docker-compose.yml` (or `Dockerfile`) and change the image there (for example, to `8.5` or your own). If exact `8.5.8` isn't available in pre-built images, use the closest `8.5` tag or build it manually in a `Dockerfile`—though it's usually easier to stick with a pre-built image and save yourself the hassle.

### Environment Variables

| Variable | Default | Description |
|----------|---------|-------------|
| `APP_URL` | `http://localhost` | Base application URL |
| `PHP_UPSTREAM_ADDRESS` | `php-fpm:9000` | PHP-FPM network address |
| `PROXY_TYPE` | `direct` | Proxy mode (direct\|nginx\|socks5) |
| `HTTP_PROXY` | _(empty)_ | Optional HTTP proxy URL |
| `HTTPS_PROXY` | _(empty)_ | Optional HTTPS proxy URL |
## Windows Installation

<details>
<summary>Click to expand Windows instructions</summary>

### Prerequisites
- Git (installed via winget or installer)
- Docker Desktop
- Node.js (optional, via winget)

### Installation Steps
1. Run `scripts\install-windows.ps1` (auto-elevates to admin for hosts file)
2. Run `scripts\start-windows.bat` to start Docker containers
3. Visit http://localhost in your browser

### Uninstalling Hosts
Run `scripts\uninstall-hosts-windows.ps1` to remove OldPipe hosts entries.

</details>


## XAMPP + Fiddler (Alternative)

First method: You need to download xampp and fiddler. (and it's best to download php 8.5.8 yourself from the official websites) 

Second method: To install it, you need to put the oldpipe source code in the htdocs folder, and then in Fiddler Classic, u need to go on the tools, options, and u should turn the 3 options, and also you should set up the protocol shown in the screenshot.

<img width="997" height="452" alt="image" src="https://github.com/user-attachments/assets/c9d6dafc-fd70-46c7-8967-31b4a2cebed5" />
<img width="1513" height="755" alt="Screenshot 2026-09-12 185516" src="https://github.com/user-attachments/assets/a840972b-81c6-450f-99b5-f2e7940c0517" />

 - Match:    REGEX:^https://www.youtube.com/(.*)
 - Action:   http://127.0.0.1/$1


## Linux/macOS Installation

<details>
<summary>Click to expand Unix instructions</summary>

## Requirements
- Git
- Docker (Docker Desktop, Colima, or OrbStack)
- Node.js (optional)
- XAMPP | Fiddler 
- php 8.5.8

### Installation Steps
1. Run `scripts/install-unix.sh` (idempotent, checks prerequisites)
2. Run `scripts/start-unix.sh` to start Docker containers
3. Visit http://localhost in your browser

### Uninstalling Hosts
Run `scripts/uninstall-unix.sh` to remove OldPipe hosts entries and restore original /etc/hosts.

</details>

## Manual Installation

---

<details>
<summary>Click to expand manual installation details</summary>

If you prefer not to use the automated scripts, here's what you need to do manually:

### Docker Manual Setup

1. Build and start containers:
   ```bash
   docker compose up -d --build
   ```

2. Manual hosts file update:
   Add to `/etc/hosts` or `C:\Windows\System32\drivers\etc\hosts`:
   ```
   # BEGIN OLDPIPE
   127.0.0.1 localhost
   ::1 localhost
   # END OLDPIPE
   ```

3. Ensure vendor directory exists:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```

4. Configure nginx proxy to YouTube/InnerTube API as specified in `docker/nginx/default.conf`.

</details>

---

## HTTPS Configuration

### Using mkcert (recommended)

1. Install mkcert:
   - macOS: `brew install mkcert`
   - Or download from https://github.com/FiloSottile/mkcert

2. Trust the local CA:
   ```bash
   mkcert -install
   ```

3. Generate certificates for localhost:
   ```bash
   mkcert localhost 127.0.0.1 ::1
   ```

   This creates:
   - `localhost.pem`
   - `localhost-key.pem`

4. Place certificates in `docker/nginx/certs/`

5. The nginx config already references these certificates in `docker/nginx/default.conf`

6. Restart the stack:
   ```bash
   docker compose down
   docker compose up -d --build
   ```

7. Visit `https://localhost` in your browser

### Self-Signed Certificates (fallback, without mkcert)

If mkcert is not available, you can generate self-signed certificates with OpenSSL:

```bash
openssl req -x509 -newkey rsa:2048 \
    -keyout docker/nginx/certs/localhost-key.pem \
    -out docker/nginx/certs/localhost.pem \
    -days 365 -nodes \
    -subj "/CN=localhost"
```

Then restart the stack:
```bash
docker compose down
docker compose up -d --build
```

Visit `https://localhost` (you'll see a browser security warning, but it will work).

### Verification Checklist

- [ ] `docker compose up` - running without errors
- [ ] `nginx -t` - configuration test passes
- [ ] `curl -i -H "Range: bytes=0-1023" http://localhost/proxy/` - Range request returns 206
- [ ] `curl -i http://localhost` - Main page loads
- [ ] Browser opens at http://localhost or https://localhost (with mkcert)
- [ ] `/etc/hosts` or `C:\Windows\System32\drivers\etc\hosts` has `# BEGIN OLDPIPE` / `# END OLDPIPE` markers
- [ ] DNS cache flushed (`ipconfig /flushdns` on Windows, `resolvectl flush-caches` on modern Linux)
- [ ] `vendor` directory exists (composer install ran successfully)
- [ ] No duplicate hosts entries

---

## Troubleshooting

### Port 80/443 Already in Use

If ports 80 or 443 are occupied by other services:

1. Stop the conflicting service
2. Or change the port mapping in `docker-compose.yml`
3. Or use the SOCKS5/HTTP proxy configuration in `.env`

### Hosts File Not Updating

- Run the script as administrator (Windows) or with `sudo` (Linux/macOS)
- Check that `# BEGIN OLDPIPE` and `# END OLDPIPE` markers are not duplicated
- Verify the backup file exists and hasn't been modified

### Docker Won't Start

- Ensure Docker Desktop/Colima/OrbStack is running
- Check system resources (RAM, CPU)
- Review container logs: `docker compose logs`

### Range Requests (206) Not Working

- Verify `proxy_pass` and `proxy_buffering` are correctly set in `docker/nginx/default.conf` (see the `/video/` location block for Range request support)
- Test with: `curl -i -H "Range: bytes=0-1023" http://localhost/proxy/` — a 206 response means Range requests work
- Ensure the `/video/` location in nginx passes the `Range` header and doesn't buffer the full response

### SSL/Certificate Errors

- If using mkcert: ensure `mkcert -install` was run
- If using self-signed certs: accept the security warning in your browser
- Rotate certificates if they've expired (365-day validity)

### Proxy Not Working

- Check `PROXY_TYPE` in `.env` matches your setup
- Verify `HTTP_PROXY`/`HTTPS_PROXY` variables if using a proxy
- Ensure the upstream proxy is reachable from the Docker network


If you want to report a bug, please report bugs on this link. (https://github.com/kawe-ui/OldPipe-2012/issues)
