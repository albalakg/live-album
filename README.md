# SnapShare

## How to run locally

```bash
pnpm install
pnpm dev
```

`pnpm dev` prints the two URLs:

- Marketing site (homepage and public pages): http://localhost:4321
- App (login, order, events, albums): http://localhost:8080

http://localhost:8080/ redirects to the marketing site. In production, `/` is the Astro build and the Vue app is only the app paths. See `docs/routing-and-deploy.md`.

The Laravel API lives in `apps/api` (imported from [snapshare-server](https://github.com/albalakg/snapshare-server)). For a local stack, do not point it at production:

```bash
cd apps/api
composer install
cp .env.example .env
# SQLite, mail to the log, moderation off, public disk. No production keys.
php artisan key:generate
php artisan migrate
php artisan passport:keys
php artisan passport:client --personal --name="SnapShare Personal" --no-interaction
php artisan storage:link
cd ../..
bash scripts/seed-local.sh
pnpm dev:api
```

`apps/web/.env` should set `VUE_APP_SERVER_BASE_URL=http://localhost:8000`. Seeded accounts (local only): `host@snapshare.test` / `Test1234!` (event `amit-gal`) and `empty@snapshare.test` / `Test1234!` (no event). PayPlus sandbox keys are not in the repo, so the paid checkout iframe cannot load. Rekognition stays off (`MODERATION_ENABLED=false`).

