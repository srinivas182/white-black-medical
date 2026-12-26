# Load test

Only against our own program on our own machine, with made-up centres. `tools/load.mjs` refuses every other address, and `load:fill` refuses every database whose name does not end in `_load`.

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
Not measured. When three people in each centre open a page every 60 seconds, that is 50 pages a second, 2.5 times the most of this machine. **Our guess: 6 to 8 cores for the website and an own machine for the database. Measure again on the real hosting before the second hundred centres.**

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
