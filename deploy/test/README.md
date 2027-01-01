# Test system on one server

For made-up people only. It can stand beside other projects that use Docker. Its own network, database, storage and keys.

| File | What |
|---|---|
| `install.sh` | Sets everything up. Can be started again: keys and data stay |
| `fill.sh` | The first person of HQ and a made-up centre |
| `look.sh` | Looks from outside: door closed, robots told to stay away |
| `update.sh` | Copy of the database, newest program from `main`, new tables. Keeps three copies. **When the new program does not come up, the old one starts again** |
| `auto.sh` | **Automatic:** every five minutes the server looks for a new program in `main` with all checks green, and takes it. `--on`, `--off` |
| `robot.sh` | A second address, `test.<site>`, with its own password, for our tests from outside |
| `tidy.sh` | Old programs of Docker go away, each night with `--daily` |

Needs: Docker with Compose, 12 GB free disk for the first time, 4 GB memory, ports 80 and 443 free, and A records for the address and for `www`.

## Closed until we go live
- **A password in front of the whole site.** Who does not have it gets no page, no picture and no API. That also stops search engines and AI services.
- `X-Robots-Tag: noindex, nofollow, noarchive, nosnippet, noimageindex` on each answer, and `noindex` in each page.
- `robots.txt` names the robots of AI services. The others are not named on purpose: a robot that may not look never sees `noindex`, and can list the bare address.
- **The sign-in code stands on the screen.** So the password may not be taken away as long as `PLATFORM_DEMO=true`.

**On the day we go live** there is a new server and another set-up. Then: take away the door, allow the public pages for search engines (today each page says `noindex`, also the home page), make a site map, and keep `noindex` on everything behind a sign-in.

## After each update (owner, 1 January 2027)
1. Test on the real address, all ways through the program: what goes well, what is refused, what fails.
2. Repair what is found, and let the server take it again. Until nothing is found.
3. Only then make the PDF for testers: summary, steps, pictures, what should happen. So simple that a pupil can follow it.

## Limits
- During an update the site is away for some seconds.
- The phone apps cannot come through the door. They need a way of their own first.
- No SMS, WhatsApp, payment or real calls before keys are typed in under Settings.
- Backups stay on the same server. Good enough for made-up people, never for real ones.
- The keys lie in `/etc/bwm`, only for root.
