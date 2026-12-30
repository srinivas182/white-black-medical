# Backup and restore

A backup counts only after it was put back once. HQ, page Safety, is red when there is no backup of the last 26 hours, or no good restore test of the last 31 days.

## How it works
| Step | What | Where |
|---|---|---|
| `backup:make`, each night at 01:30 | Reads the whole database at one moment, counts the rows of every table at that same moment, locks the file and stores it | Live server |
| `backup:test` | Opens the newest backup, restores it into a new empty database, checks six things, writes the result down, removes the database | A closed server, never the live one |

The six checks: the file is the one that was made, it opens and restores, every table has as many rows, **every amount of money adds up to the same cent**, no centre can read another centre, and a locked name can be read with the key of its centre.

## Keys
`php artisan backup:key /safe/place/backup.key` makes a pair. The public one goes into `BACKUP_PUBLIC_KEY` of the live server: with it a backup can be locked, not opened. The private file goes to two people of HQ, each with one copy in a safe place, and to the closed server. **If all copies are lost, no backup can ever be opened.** The `APP_KEY` of the live server is needed too, to read locked words. It is kept with the private key, not in the backup.

## Database accounts
`bwm_backup` can only read, but reads every centre: without that a backup would be silently empty. `bwm_restore` can make databases, and belongs only on the closed server. Both come from `database/setup/backup-roles.sql`.

## When it is really needed
1. Stop the website, so nobody writes. Tell HQ.
2. Find out what happened first. A criminal can still be inside: then use a new server and new passwords.
3. `backup:test` on the closed server with the backup you want to use. Only go on when all six are good.
4. Restore into the new database as `bwm_owner`, run `analyze` in it (without it simple questions can take many minutes, seen on 30 December 2026), run `migrate`, then `separation:check`, then **`accounts:erase-again`**: it erases the people again who were erased after this backup.
5. Two people look at three centres. Then open the website.
6. If data of patients was lost or stolen it is a breach: HQ, Safety, Tell centres.

## A second site is no backup
It copies a mistake within a second. See `docs/second-site.md`.

## Not there yet
- Up to 24 hours of work can be lost. The hosting must keep the log of the database, so we can go back to any minute. Aim: 5 minutes. Comes with the hosting account.
- Papers of patients are not in this file. The backup checks that each of them is on the disk. The copies have to be made by the storage of the hosting.
- Storage that nobody can delete from: a setting of the hosting.
- The time was measured with made-up data: 300 centres, 872,000 rows, a file of 85 MB: 4 seconds to make, 21 seconds to put back and check. A test system with 179 MB: 10 and 13 seconds. On a small machine, from its own disk. **A full cell of 1,000 centres with years of work was not measured.**
