# Load test

Only against our own program on our own machine, with made-up centres. `tools/load.mjs` refuses every other address, and `load:fill` refuses every database whose name does not end in `_load`.

## Ten cells with 1 000 centres each (30 and 31 December 2026)

```
tools/ten-cells.sh make 10          ten databases bwm_c01_load to bwm_c10_load, each with its own keys
tools/ten-check.sh                  is every cell closed, and does nothing stand in two of them?
tools/ten-cells.sh serve 1          the website of cell 1 on 127.0.0.1:8501
tools/ten-cells.sh as 1 php artisan ...
tools/ten-cells.sh drop             throws all of it away
```
Everything on one computer with 2 cores and 8 GB, database, websites and visitors together. Cell 1 has the full mix (5.6 GB, filled in 15 minutes), the others a lighter one (186 MB each). 631 670 patients in all.

| Test | 28 December, one cell | Now |
|---|---|---|
| Every page of a centre alone, half under / 95% under / slowest | 114 / 195 / 320 ms | **49 / 118 / 260 ms** (156 pages) |
| Every page of HQ alone | not kept | 50 / 206 / 408 ms (43 pages) |
| 350 people, five pages in a row | 0.4 s / 1.2 s | **0.08 / 0.21 s**, slowest 0.4 s |
| 1 000 people, one page each two minutes | | 0.2 / 0.6 s |
| 1 000 people, one page each minute | | **2.7 / 11 s: too much for two cores** |
| 60 people without a pause | | 26 pages a second |
| 350 people in ten cells at once, 35 in each | | 0.05 / 0.09 to 0.28 s, no error |

Work of the program itself in the full cell: each minute under 0.3 s each, every five minutes at most 5.4 s, each hour at most 9 s, at night at most 12 s. The first warning of late invoices to all centres at once took 59 s, a normal morning 7 s.

**What it does not say:** one computer is not ten servers. The visitors read, they did not write. There was no real line. Nine of the ten cells were light.

## 1 000 centres in one cell (28 December 2026)

### How to run it again
```
createdb and roles: database/setup/roles.sql with -v db=bwm_load, then migrate
export DB_DATABASE=bwm_load REDIS_PREFIX=load_ APP_DEBUG=false APP_CONFIG_CACHE=/tmp/lc/config.php APP_ROUTES_CACHE=/tmp/lc/routes.php
php artisan load:fill 1000 --mix --out=/tmp/s.json        (14 minutes)
php artisan config:cache && php artisan route:cache       (into /tmp, so the program for developing keeps its own)
cd public && PHP_CLI_SERVER_WORKERS=4 php -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -S 127.0.0.1:8300 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
node tools/load.mjs /tmp/s.json --each=paths.txt          (every page, one person alone: finds slow questions)
node tools/load.mjs /tmp/s.json --at=350 --seconds=200 --pause=180000 --burst=5
php artisan load:fill 0 --out=/tmp/hq.json                (somebody of HQ, and phones for the API)
Afterwards: drop the database, delete the keys load_* in Redis.
```

### What was in it
The mix is our own choice, there are no real numbers yet. 600 solo doctors with 150 patients, 300 centres with 500, 70 hospitals with 2 000, 30 laboratories with 800 patients and 2 400 tests each. The first centre has 30 000 patients. Every new function was on. Together 434 000 patients, 1.3 million visits, 828 000 bills, 2.6 million lines in the log, 8.9 million rows, **5.5 GB**. That is about 13 KB for each patient with three visits.

**Row security was on, and the program came in as `bwm_app`, as on a real system.**

### What it found, one person alone
| What | Before | After | Why |
|---|---|---|---|
| Income of the centre with 60 000 bills | **70 seconds** | 0.3 s | The database hoped to find five open bills soon, and went through all payments again for each paid bill. Now it works out everything first |
| My day, and the log | 0.6 to 5 s | 0.1 to 0.2 s | To find the newest lines of one centre it went back through the lines of all centres. Now there is an index |
| Every page | about 200 ms | about 115 ms | The numbers in the menu take about 100 questions. They are kept for a minute, and forgotten when anything is written in the centre |
| Messages | broke | works | One old message without all its words closed the whole page. It came up with our invented data. It could have happened for real after a change of a text |
| HQ, list of centres | the newest 50, the others could not be found | a search | |

After that: 112 pages of a centre, half under 114 ms, 95% under 195 ms, the slowest 320 ms. 30 pages of HQ, the slowest 470 ms (check of 24 000 invoices). 26 steps of the phone apps, the slowest 221 ms.

**The 300 centres of sprint 12 did not show the first two.** They had fewer rows, and with them the database chose another way.

### Many at once
Two processor cores for everything: website, database, Redis and the test itself.

| People, one in each centre | Pages a second | Half under | 95% under |
|---|---|---|---|
| 1 000, a page about every 2 minutes | 8.9 | 0.3 s | 2.5 s |
| 1 000, a page every 90 seconds | 10.7 to 11.3 | 0.5 to 2.7 s | 5 to 13 s |
| 1 000, a page every minute | **12.7, the most it can do** | 21 s | 24 s |
| 350, five pages in a row and then a patient, menu counted each time | 8.1 | 3.1 s | 12 s |
| The same, menu kept for a minute | 9.6 | **0.4 s** | **1.2 s** |

- No page broke in these runs. With too many people everybody waits.
- **When a person opens only one page in 90 seconds, keeping the menu does not help:** 10.9 and 10.7 pages a second. It helps when somebody opens several in a row.
- The first run of the same day with 12.4 pages a second is left out: it was more than the machine can do.
- **In sprint 12 this machine did 20 pages a second.** Pages have become heavier since then: many new functions, and here all of them were on.

### Regular work over 1 000 centres
| Work | How often | Took |
|---|---|---|
| All that comes every 5 minutes, together | 5 minutes | about 13 s |
| claims:carry | 5 minutes | 4.3 s |
| online:remind | 5 minutes | 3.9 to 5.4 s |
| starts:watch, all 1 000 centres new | hour | 10 s |
| safety:watch | day | 13 s |
| cell:measure | day | 2.4 s |

**There was nearly nothing to do in it:** no claim on its way and no reminder. It shows what it costs only to look into 1 000 centres. With real work it takes longer. The page Room and cost of HQ now measures it each day.

### What it means
**This machine is too small for 1 000 centres.** When three people in each centre open a page every minute, that is 50 pages a second, four times what it can do. Our guess: 8 to 12 cores for the website, and an own machine for the database with 32 GB of memory. It is a guess: **measure again on the real hosting, and type the number into Room and cost.**

### What this test does not say
- Only reading. Nobody saved anything while the others read.
- One database without a second one, no copy to another place, no real network.
- No files, pictures or video.
- The invented centres look alike. Real ones do not.

# The first test: 300 centres (26 December 2026)

## How to run it again
```
createdb and roles: database/setup/roles.sql with -v db=bwm_load, then migrate
DB_DATABASE=bwm_load php artisan load:fill 300 --big=30000 --patients=200 --out=/tmp/s.json
DB_DATABASE=bwm_load APP_DEBUG=false PHP_CLI_SERVER_WORKERS=4 (with config, route and opcode cache) php -S 127.0.0.1:8300 ...
node tools/load.mjs /tmp/s.json --at=300 --seconds=70 --pause=15000
```

## What was in it (26 December 2026)
300 centres: 299 with 200 patients, one with 30 000. 89 800 patients, 269 400 visits, 167 600 bills, 7 200 invoices of HQ. 872 000 rows in all.

**The machine is small: 2 processor cores for everything, the website, the database and the test itself.** The server is the simple one of PHP with 4 workers.

## 300 centres at once
Each centre is one person who opens a page, reads, and opens the next one: queue, diary, patients, a file, bills, income.

| People at once | A new page every | Pages a second | Half are faster than | 95% are faster than | Slowest |
|---|---|---|---|---|---|
| 300 | 20 seconds | 11 | 63 ms | 189 ms | 505 ms |
| 300 | 15 seconds | 15 | 83 ms | 286 ms | 640 ms |
| 100 | 5 seconds | 16 | 79 ms | 218 ms | 364 ms |
| 200 | 5 seconds | **20, the most it can do** | 2.6 s | 3.4 s | 4.1 s |
| 300 | 5 seconds | 21 | 6.5 s | 7.1 s | 7.6 s |

The last two rows were measured before the settings were cached, so they are a little too bad. No page failed in any run, also not when it was far too much: people wait, nothing breaks.

## What it means for a cell of 1 000 centres
Not measured then, see the top of this page. When three people in each centre open a page every 60 seconds, that is 50 pages a second, 2.5 times the most of this machine. **Our guess: 6 to 8 cores for the website and an own machine for the database. Measure again on the real hosting before the second hundred centres.**

## The big centre with 30 000 patients, one person
| Page | Before | After | Why it was slow |
|---|---|---|---|
| Bills | 447 ms | 139 ms | For every bill the payments were added up again |
| Income | 410 ms | 351 ms | The same |
| Diary | 162 ms | 128 ms | A week with 840 visits was put in order seven times |
| Queue | 66 ms | 41 ms | It read all visits to find who arrived today |
| Patients, file, front page | 70 to 112 ms | 71 to 112 ms | |
| HQ, Money check with 7 200 invoices | 547 ms | 128 ms | The database made machine code for each question. Switched off |
| Money check of the centre with 60 000 bills | | 45 ms | |

## What this test does not say
- Only reading. Saving many things at once is tested elsewhere: two people for one appointment, one bill twice, one drawer twice.
- No video, no pictures, no phone apps, no slow internet of a real clinic.
- Not on the hosting that will be used.
