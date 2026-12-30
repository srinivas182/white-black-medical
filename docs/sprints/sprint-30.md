# Sprint 30: Ready to grow

Started 30 December 2026. Five parts, each its own pull request. From hundreds of centres to thousands.

| Part | What | State |
|---|---|---|
| 1 | Self sign-up: a GP signs up alone, free days, a guided first day (role 20) | **Done on our side. No doctor has tried it, and it is switched off** |
| 2 | Library for centres: shared workflows and templates, checked by HQ, rating (role 12) | To build |
| 3 | Partner page: resellers and branches, fees, targets (roles 3, 55) | To build |
| 4 | 10,000 centres test: 10 cells, cost per centre, one-button new cell (role 1) | To build |
| 5 | Lessons of hospitals: best settings, starter set for clinics, report (roles 36, 40) | To build |

**Finished when** (sprint plan): 10,000 test centres stay fast and separate. **From others:** a sales and support plan.

# Part 1 (30A): a doctor begins alone

![Begin alone](../previews/sprint-30a-1-begin-alone.png)

The request to join, the three checks, the setup guide, practice with made-up patients and the invoices were there (sprints 2, 3 and 11). A doctor had to wait for us before seeing anything.

## Plan and decisions, part 1

1. **Set-up and practice at once, real patients after our check.** Leaders open everything at once, or check first. Here waiting time is used, and a false doctor never reaches a patient.
2. **Only a doctor who works alone.** Centres, laboratories and hospitals are opened together with us, as before.
3. **The phone number is proven by a code first.** One start for each request.
4. **Before the check the practice has its own state, "trying".** Commands, messages, public links, invoices and the phone apps look only at active centres, so they never see it. Inside, a list says what is open: prices, address, hours, activity, practice. Everything new is closed until somebody has looked at it.
5. **Four checks by a person:** practice number, council, "it is really this person" by a call to a number that we found ourselves, and the agreement. We pretend no line to any register. A number that changes has to be looked up again.
6. **After a no the doctor reads why,** corrects the numbers and sends them again. The set-up is kept.
7. **Free days begin when we open the practice,** not while the doctor waits for us.
8. **No invoice without a yes.** The owner sees the price first. The first invoice is for a whole month after the free days. A no closes nothing: files of patients are never locked because of money. HQ calls.
9. **The first day with real patients** has four steps from the door to the bill. The page takes them from the log, nobody ticks a box.
10. **What nobody finished is thrown away** with its key, together with its practice.
11. **HQ sees who waits,** how far each one is, and how many get to the end. Only dates and counts.
12. **Off until the super admin opens it.** On the live system the launch door of the website has to be open too. Free days, days kept and starts per day are numbers of HQ. Our 30, 30 and 20 are only a beginning.

Switch: `own-start`. Tables: `own_start_rules` (nobody can change a line), `own_starts`, two columns on `join_requests`. Message: `own_open`. Test system: `demo:own-starts --others`, `demo:centre … --own-free`.

## Limits, part 1

- No line to the register of the council or of practice numbers. A person looks them up, so opening takes as long as our team takes.
- No reminder is sent before an unfinished start is thrown away. The page shows the day.
- The agreement is signed as before, outside the program. The signature service is still missing.
- A practice that says no after the free days has to be closed by a person, with its files. Nothing does it alone.
- Only on the website, not in the care app.
- A practice begun here stays in this cell.

## Not proven, part 1

- **No doctor has begun alone,** so we do not know if somebody gets through without help, or how long it takes.
- Nobody has tried to get in with stolen numbers.
- The owner has not decided the free days. No lawyer has read the agreement for them.

## What we read, part 1

- [Healthbridge Clinical Go](https://healthbridge.co.za/?p=14799), South Africa: doctors sign up alone and are verified, within minutes, without a contract or a card. **The nearest to this part, and ahead of us:** it is live.
- [Cliniko](https://cliniko.com/pricing/): 30 free days, no payment details.
- [Daily Maverick](https://www.dailymaverick.co.za/article/2023-10-23-unethical-people-taking-advantage-of-vulnerable-patients-health-professionals-warn-against-fake-doctors) and [eNCA](https://www.enca.com/news-top-stories-videos/concerns-over-rise-fraudulent-doctors-sa): false doctors use names and numbers of real ones.
- [Health-e News](https://health-e.org.za/2023/10/30/dont-fall-for-fakes-heres-how-to-spot-a-bogus-doctor/): an old certificate proves nothing, the register shows if somebody is active.
