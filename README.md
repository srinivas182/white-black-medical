# Black and White Medicals

One platform for the whole medical visit. Sprint 1: real sign-in, separate centres, teams and roles, beside the clickable test screens. It is not ready for real patients.

![Owner](docs/previews/owner-desktop.png)

## Start
Needs PHP 8.3 or newer (8.4 recommended), Composer, Node 22, pnpm 10 and Docker.

```sh
echo "POSTGRES_PASSWORD=choose-one" > .env && docker compose up -d
pnpm install
cd apps/web && composer install && cp .env.example .env && php artisan key:generate
psql -h 127.0.0.1 -U postgres -v owner_password=OWNER -v app_password=APP -v db=bwm -f database/setup/roles.sql
psql -h 127.0.0.1 -U postgres -v backup_password=BACKUP -v restore_password=RESTORE -f database/setup/backup-roles.sql
# put the four passwords in apps/web/.env, then:
php artisan migrate --database=pgsql_owner
php artisan serve        # and in a second window, from the main folder: pnpm dev
```
Fill `PHONE_INDEX_KEY` in `apps/web/.env` with `openssl rand -hex 32` before the first sign-in.

- Test screens with made-up people: http://localhost:8000/demo
- A filled centre to try: `php artisan demo:centre 0821234567`, then sign in with that number.
- The real sign-in: http://localhost:8000. Give yourself HQ access first: `php artisan hq:add 0821234567 "Your name"`. The code shows on the screen, because no SMS service is connected yet.

## Tests
The server tests need a second database, `bwm_test`: run `roles.sql` again with `-v db=bwm_test`, then `DB_DATABASE=bwm_test php artisan migrate --database=pgsql_owner`.

The backup tests need `pg_dump` and `pg_restore` of the same version as the database, or a newer one. More in `docs/safety/backup.md`.

## Calls
Test systems have a "Test service" for calls: straight from browser to browser, on one network. For a real one run `docker run --rm --network host livekit/livekit-server --dev` and connect it under Settings with `ws://localhost:7880`, `devkey` and `secret`. `php artisan demo:centre 0821234567 "My centre" --call=0834567890` makes an online visit that begins now. With `--helped` it has drafts by a test service and a clinical associate. With `--ahead` it is a solo doctor with evening hours and visits paid ahead. With `--scripts --shelf` it has an own shelf and dispensary. With `--talks` doctors ask each other, and an interpreter can join the call. With `--scripts` it has prescriptions, and test services for signature and medicine check (PIN 0000 is wrong, any other works). `php artisan demo:shop 0841234567 "Ubuntu" --branches=0851234567` makes a vendor with three branches, and a manager for the first one. With `--crew=0861234567 --centre=0821234567` that phone packs, drives and sets up in the delivery app, for the demo centre of that owner.

## Folders
| Folder | What |
|---|---|
| `apps/web` | API and website (Laravel, Inertia, React) |
| `packages/design` | Colours and tokens for website and phone apps |
| `packages/domain` | The 68 roles and the packages that open them |
| `packages/api`, `packages/mobile` | What the phone apps share |
| `apps/patient`, `apps/care`, `apps/delivery` | Phone apps (React Native, Expo) |
| `docs` | Sprints, decisions, rules, safety, previews |

## Phone apps
Start the server so a phone can reach it: `php artisan serve --host=0.0.0.0`. Then, in `apps/patient`, `apps/care` or `apps/delivery`:
```sh
EXPO_PUBLIC_API_URL=http://YOUR-COMPUTER:8000 pnpm start
```
Scan the picture with Expo Go. In a browser on this computer: `pnpm preview`, then `php -S localhost:8091 -t dist-web` (patient) port 8092 (care) or port 8093 (delivery).

