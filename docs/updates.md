# Updates

Why it works like this: [decision 0004](decisions/0004-safe-updates.md).

## A new function
1. Add it to `packages/domain/updates.json`: key, title, words for the centre, `back` (what happens when it goes away), `care` (does it change how care is given), `law` (what a lawyer or accountant has to say yes to first; HQ has to tick it).
2. In the code: `app(Updates::class)->has('key', $centre)`, on a page `frame.new.includes('key')`. Write a test for "off" too.
3. Bring the program to all cells. Nobody notices anything.
4. HQ, page Updates: choose the first centres, call them, start.
5. After "finished": take the switch and the old way out of the code in the next release.

| Rule (in `updates.json`) | Number |
|---|---|
| Updates at the same time | 3 |
| First centres | 1 to 10 |
| Rest after each step | 24 hours and 200 pages |
| Goes back by itself | 5 errors, 2 points more and twice as many as without it |
| Pauses | 2 centres complain, or 10 points more slow pages (3 seconds) |
| Functions of results | wait also when a number on the page Results is too much, not decided, or older than 2 days. They pause by themselves |

`updates:watch` looks each minute. When it goes back or pauses, the super admins of HQ get a message.

## A new version of the program
`node deploy/update-cells.mjs 2027.2 --cells cells.json --tool ./tool`

For each cell: `before`, `tables`, `switch`, `after` three times good in a row. If not: the old version comes back and nobody else gets the new one.

**Order:** the test cell, one live cell of the country with most cells, then one cell of each other country, then a tenth, half and the rest. With `--night 1-5` each cell waits until it is night there.

`cells.json`: `[{"name": "test", "version": "2027.1", "test": true}, {"name": "za-1", "version": "2027.1"}]`

`php artisan cells:list` writes this list from the page Cells. A cell that is silent is not on it.

**Try it without hosting:** `deploy/practice/cells.sh` is such a tool for three cells on one computer. `new <version> <folder>` for each version, `start <version>`, then `node deploy/update-cells.mjs <new version> --cells cells.json --tool deploy/practice/cells.sh --rest 5`. The databases come from `database/setup/roles.sql`.

**Still to write: `tool` for the real hosting.** It is the only part that knows the hosting, so it needs the hosting account. It gets `<step> <cell> <version>` and answers with exit 0 or 1:

| Step | Does |
|---|---|
| `before` | starts the new program next to the old one, runs `php artisan release:check before <version>` |
| `tables` | `php artisan migrate --database=pgsql_owner --force` with the new program |
| `switch` | sends people to this version, and restarts the workers |
| `after` | `php artisan release:check after <version>` |

A repair of a security hole goes the same way, with `--rest 0`.

## Updates for vendors
With `"who": "vendor"` in `updates.json` an update goes to vendors: HQ chooses vendors first, the waves count vendors, and centres hear nothing of it. Ask with `app(Updates::class)->has('key', $vendor)`. A vendor chooses under Company how early it wants new functions. Pages and errors of vendors are counted the same way. Vendors cannot say "it works" or "there is a mistake" with one tap yet, so call the first ones.

A new cell: `docs/cells.md`.
