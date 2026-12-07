# Production Deployment Guide (`wendecosmetics.com`)

This guide covers deploying `laravel-backend/` for **`wendecosmetics.com`** behind **Cloudflare**, supporting both:
- **Option A — cPanel Shared/Managed Hosting** (Apache + PHP 8.3+ + MySQL)
- **Option B — Docker Production Hosting** (VPS / container host using `Dockerfile.prod` + `docker-compose.prod.yml`)

> **Important Platform Compatibility Notes**
> - **Cloudflare Workers / Pages cannot run PHP/Laravel directly.** Cloudflare acts as DNS, SSL/TLS, WAF, and reverse proxy in front of your origin server (`api.wendecosmetics.com`).
> - **Standard cPanel shared hosting does not run Docker.** Use **Option A** on shared/managed cPanel, and **Option B** only on a VPS/cloud host with Docker Engine.

---

## 1. Option A: cPanel Hosting (Recommended for Shared/Managed cPanel)

### Server Requirements
- **PHP:** `8.3+` via cPanel MultiPHP Manager
- **Required PHP Extensions:** `pdo_mysql`, `mbstring`, `exif`, `bcmath`, `intl`, `gd` (with JPEG & WebP), `fileinfo`, `openssl`, `curl`, `zip`
- **PHP INI Limits (`MultiPHP INI Editor`):**
  - `memory_limit = 256M` (or `512M` if available)
  - `upload_max_filesize = 32M` (admin chunked uploads send `<= 4MB` chunks; direct image uploads allow `<= 5MB`)
  - `post_max_size = 32M`
  - `max_execution_time = 120`
- **Document Root:** Point `api.wendecosmetics.com` to **`<repo_path>/laravel-backend/public`** (never the project root, so `.env`, `vendor/`, and `storage/` remain private).
- **Writable Directories:** `storage/`, `bootstrap/cache/`, and `public/uploads/` (`755` / `775`).

### Environment & Build Commands (cPanel Terminal / SSH)
1. Copy `.env.production.example` to `.env` and fill in your cPanel MySQL credentials, `CHAPA_SECRET_KEY`, `CHAPA_WEBHOOK_SECRET`, and `IMAGEKIT_PRIVATE_KEY`:
   ```bash
   cp .env.production.example .env
   ```
   Verify these cPanel-safe defaults in `.env`:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://api.wendecosmetics.com`
   - `FRONTEND_URL=https://wendecosmetics.com`
   - `CORS_ALLOWED_ORIGINS=https://wendecosmetics.com,https://www.wendecosmetics.com`
   - `SANCTUM_STATEFUL_DOMAINS=wendecosmetics.com,www.wendecosmetics.com`
   - `SESSION_DOMAIN=.wendecosmetics.com`
   - `SESSION_SECURE_COOKIE=true`
   - `TRUSTED_PROXIES=*`
   - `CACHE_STORE=database`
   - `SESSION_DRIVER=database`
   - `QUEUE_CONNECTION=sync`

2. Install dependencies, migrate, link storage, and optimize caches:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --force
   php artisan storage:link
   php artisan optimize
   ```
   *(If `symlink()` is disabled by your cPanel host, create `public/storage -> ../storage/app/public` manually via SSH `ln -s ../storage/app/public public/storage`.)*

3. **cPanel Cron Job** (for daily stale unpaid order pruning via `Order::prunable()`):
   ```bash
   * * * * * cd /home/CPANEL_USER/laravel-backend && php artisan schedule:run >> /dev/null 2>&1
   ```

---

## 2. Option B: Production Docker (`Dockerfile.prod` + `docker-compose.prod.yml`)

Use this on a VPS or container host (not shared cPanel). `Dockerfile` and `docker-compose.yml` remain untouched for local development.

1. Copy `.env.production.example` to `.env`, set `DB_HOST=mysql`, `REDIS_HOST=redis`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, and set `DB_ROOT_PASSWORD`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, Chapa, and ImageKit secrets.
2. Start the production stack (`app` on Apache/PHP 8.3, `horizon`, `scheduler`, `redis`, `mysql`):
   ```bash
   docker compose -f docker-compose.prod.yml up -d --build
   docker compose -f docker-compose.prod.yml exec app php artisan key:generate
   docker compose -f docker-compose.prod.yml exec app php artisan migrate --force
   docker compose -f docker-compose.prod.yml exec app php artisan storage:link
   docker compose -f docker-compose.prod.yml exec app php artisan optimize
   ```
3. Place Nginx/Caddy (or Cloudflare Tunnel) in front of port `${APP_PORT:-8080}`.

---

## 3. Cloudflare Configuration (`wendecosmetics.com`)

1. **DNS:**
   - `wendecosmetics.com` & `www.wendecosmetics.com` -> your frontend host
   - `api.wendecosmetics.com` -> your cPanel/VPS IP (Proxied / Orange Cloud)
2. **SSL/TLS:** Set SSL/TLS encryption mode to **Full (strict)** (ensure AutoSSL or a Cloudflare Origin Certificate is installed on cPanel/origin).
3. **Cache Rules (Bypass Dynamic API & Auth):**
   - Create a Cache Rule to **Bypass cache** for `api.wendecosmetics.com/api/*` and `api.wendecosmetics.com/sanctum/csrf-cookie` so CSRF/Sanctum cookies, checkout verification, and `206` Range video streaming (`/api/media/videos/*`) are never cached at the edge.
4. **Chapa Webhook Protection:**
   - Ensure Cloudflare Bot Fight Mode / WAF does **not** challenge `POST https://api.wendecosmetics.com/api/webhooks/chapa`.
   - Set `CHAPA_WEBHOOK_SECRET` to your Chapa dashboard webhook secret hash (not a URL).

---

## 4. Known Hosting Limitations

- **Shared cPanel & Redis/Horizon:** Most shared cPanel plans do not provide Redis or Supervisor for `php artisan horizon`. Keeping `CACHE_STORE=database` and `QUEUE_CONNECTION=sync` avoids Redis runtime errors while preserving synchronous stock deduction inside `DB::transaction()`.
- **Local Disk Media (`public/uploads`):** Uploaded product/homepage images and videos are stored on local disk (`public/uploads`). If you later scale to multiple backend instances, move uploads to shared object storage.
- **Cross-Domain Cookies:** Because `wendecosmetics.com` and `api.wendecosmetics.com` share the `.wendecosmetics.com` root domain, `SESSION_SAME_SITE=lax` and `SESSION_SECURE_COOKIE=true` work cleanly. If your frontend ever uses a separate domain (e.g., `*.workers.dev`), set `SESSION_SAME_SITE=none` and `SESSION_SECURE_COOKIE=true`.
