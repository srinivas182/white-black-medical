# A second site

One site writes. The other one follows it and waits. When the first one fails, two people switch to the second. Aim: the emergency board is back within **5 minutes**.

**It is built and practised on one computer. There is no second site yet: it needs a hosting.** Without `PLATFORM_OTHER_SITE` nothing of this is on.

## When it is needed, and when not
| What fails | What helps |
|---|---|
| One machine | Two machines behind the load balancer, and the pair of databases of the hosting. Nobody has to do anything |
| The whole place, or the website and the database together | **This page** |
| Somebody deletes or destroys data | **Not this.** The second site copies the mistake too. The backup helps, `docs/safety/backup.md` |

## When the first site does not work
The steps stand at HQ, page Second site, and on the page that the second site shows while it waits. **Print them.** They come from `packages/domain/second-site.json`.

`site:switch` refuses when: it does not follow, the program or the keys are not the same, there are not two people of HQ with a right code (one of them a super admin), the first site is further, or the first site is silent and nobody has said who turned it off.

## Why two sites do not write at once
1. Each switch has a number. The site with the highest number writes. It stands in the database, which goes over with the copy.
2. **In order:** the second site asks the first one to stop. The database of the first one then refuses every new line, also after a new start. The second one waits until the last line has arrived. Nothing is missing.
3. **After a failure:** a person says who turned the first site off, and how. The program cannot know it.
4. A site that was away for 3 minutes asks the other one before it does anything. Is the other one further? Then it stops for good. Does nobody answer? Then it stands still, and two people decide: `php artisan site:go`.
5. A copy that somebody starts by mistake carries the name of the other site, and does not write.

**What is left:** the first site lives, cannot be reached, and a person says wrongly that it is off. Then both write until they hear each other again. So step 3 is the most important one.

## Setting it up
| On both sites | |
|---|---|
| `APP_KEY`, `PHONE_INDEX_KEY`, passwords of the database, `PLATFORM_CELL`, `APP_URL` | The same |
| `PLATFORM_SITE` | `a` and `b` |
| `PLATFORM_OWN_SITE`, `PLATFORM_OTHER_SITE` | The own address of each site, not the address of the platform. Both also in `PLATFORM_HOSTS` |

- Database of b: a copy that follows, made with `pg_basebackup -R`. A user with `replication`, only from the address of b, over a closed line.
- `grant execute on function pg_promote(boolean, integer) to bwm_owner`. A hosting that does not allow it turns its copy itself. Then `site:switch --promoted`.
- Files: the storage copies papers and pictures. The program only looks if they arrive.
- Memory (Redis): **each site has its own.** After a switch everybody signs in again, and waiting messages are sent again from the database. Other waiting work is lost: imports, drafts and the like have to be started again.
- Workers and the timer run on both. On b they wait.
- The hosting asks `/writes` on both each few seconds and sends people to the one that says yes. An address with a short life: 60 seconds or less.
- A service outside watches `/pulse` of **both**.

## A new program with two sites
Program to b first, then the tables on a (they go over with the copy), then the program on a. For these minutes b says "another program" and nobody can switch: choose a quiet hour.

## The way back
The old site is never started again as it was. Build it new as a copy of the one that works now (`pg_basebackup -R`), wait until `site:ready` says yes, and start `site:switch` on it in a quiet hour.

## Practice
`deploy/practice/second-site.sh`: two database servers, two memories, two websites on one computer, made-up people. It kills the first site while lines are written, switches, lets the old one come back and checks that it stands still, builds it new, and switches back. It stops with WRONG when one rule does not hold. It deletes nothing.

**Measured on 30 December 2026, three times, on one small computer with a nearly empty database:**

| | |
|---|---|
| From the command until the sign-in page comes, after a failure | 0.3 to 0.4 s |
| The same in order, on the way back | 0.4 s |
| Lines that were promised and missing after the kill | 0 of 1 318, 0 of 542, 0 of 788 |
| Lines missing on the way back | 0 |

**What this does not say:** how long people take to wake up, to turn the first site off and to turn the address. That will be nearly all of the 5 minutes. No real network lies between the two, so 0 missing lines is luck of a short way, and no promise. A full cell was not measured. **Practise it at the hosting each 90 days, and write it down on the page.**

The second site calls after 2 minutes of silence, the second person 3 minutes later, then all super admins. **If somebody only wakes up at the first call, 3 minutes are left.** That is tight.

## Missing, and only the hosting can supply it
The second place, the copy of the database over a real line, the copy of the storage, the address that turns, a way to turn the first site off from outside, prices. Nothing was rented and nobody was asked.
