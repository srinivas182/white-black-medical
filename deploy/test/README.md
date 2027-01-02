# Test system on one server

For made-up people only. It can stand beside other projects that use Docker. Its own network, database, storage and keys.

| File | What |
|---|---|
| `install.sh` | Sets everything up. Can be started again: keys and data stay |
| `fill.sh` | One made-up person for each role, for the team and for our tests |
| (by itself) | After each new program the system adds new made-up people and turns on new functions, within a minute: `demo:people --keep` |
| `look.sh` | Looks from outside: opens for people, closed for robots, tells no code |
| `update.sh` | Copy of the database, newest program from `main`, new tables. Keeps three copies. **When the new program does not come up, the old one starts again** |
| `auto.sh` | **Automatic:** every five minutes the server looks for a new program in `main` with all checks green, and takes it. A merge that changes nothing against its green branch is taken at once, without waiting for the repeat. `--on`, `--off` |
| `codes.sh` | The two test codes: new ones, or `--show` |
| `tidy.sh` | Old programs of Docker go away, each night with `--daily` |

Needs: Docker with Compose, 12 GB free disk for the first time, 4 GB memory, ports 80 and 443 free, and A records for the address and for `www`.

## Open for people, closed for robots (owner, 1 January 2027)
- **Everybody can open the site. Nobody gets in without the test code of the team,** six numbers, **and its password.** `codes.sh --set 246810 'the password'` chooses both. The password never stands in this project, and on the server only its fingerprint. The way in is the same as on the live system: number or email, password, code. **Only here the code stands for the authenticator app too** (owner, 1 January 2027). It works only on a test system, and never when a real service for messages is connected.
- **Our automatic tests have accounts of their own** (082 555 9000 to 9099) with a code of their own. It stands on the server and in GitHub, Secrets, `BWM_ROBOT_CODE`. Never in a file: this project is public.
- Without a test code the program does not start: otherwise a stranger would be super admin with one tap.
- 15 wrong codes from one address, or 300 in all, close the sign-in for one hour.
- Robots that say who they are get no page (403). All others read `noindex` in each answer and each page. `robots.txt` tells AI services to stay away.

**On the day we go live** there is a new server and another set-up. Then: real codes by SMS or WhatsApp, open the public pages for search engines (today each page says `noindex`, also the home page), make a site map, and keep `noindex` on everything behind a sign-in.

## After each update (owner, 1 January 2027)
1. Test on the real address, all ways through the program: what goes well, what is refused, what fails.
2. Repair what is found, and let the server take it again. Until nothing is found.
3. Only then make the PDF for testers: summary, steps, pictures, what should happen. So simple that a pupil can follow it.

**Most of step 1 runs by itself:** `.github/workflows/live.yml` waits until the server has the new program, signs in as each of our 66 made-up people and opens every page of the menu. It needs the secret `BWM_ROBOT_CODE` once: GitHub, Settings, Secrets and variables, Actions. The number is in `codes.sh --show`.

Afterwards the same workflow plays the twelve stories of the guide for testers, each with a fresh place. A step that fails is repaired first. Only then the guide is made again.

## Limits
- During an update the site is away for some seconds.
- A robot that lies about its name can still read the public pages.
- No SMS, WhatsApp, payment or real calls before keys are typed in under Settings.
- Backups stay on the same server. Good enough for made-up people, never for real ones.
- The keys lie in `/etc/bwm`, only for root.
