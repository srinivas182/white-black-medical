# Black and White Medicals

One platform for the whole medical visit. Sprint 0: clickable screens, shared design and the base of the code. It is not ready for real patients.

![Owner](docs/previews/owner-desktop.png)

## Start
Needs PHP 8.3 or newer (8.4 recommended), Composer, Node 22, pnpm 10 and Docker.

```sh
echo "POSTGRES_PASSWORD=choose-one" > .env && docker compose up -d
pnpm install
cd apps/web && composer install && cp .env.example .env && php artisan key:generate
psql -h 127.0.0.1 -U postgres -v owner_password=OWNER -v app_password=APP -v db=bwm -f database/setup/roles.sql
# put both passwords in apps/web/.env, then:
php artisan migrate --database=pgsql_owner
php artisan serve        # and in a second window, from the main folder: pnpm dev
```
Open http://localhost:8000 and choose a role.

## Folders
| Folder | What |
|---|---|
| `apps/web` | API and website (Laravel, Inertia, React) |
| `packages/design` | Colours and tokens for website and phone apps |
| `packages/domain` | The 68 roles, their menus and their app |
| `docs` | Sprints, decisions, rules, safety, previews |

The phone apps (`apps/patient`, `apps/care`) start in sprint 1.
