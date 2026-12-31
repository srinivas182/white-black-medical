# Sprint 30: Ready to grow

Started 30 December 2026. Five parts, each its own pull request. From hundreds of centres to thousands.

| Part | What | State |
|---|---|---|
| 1 | Self sign-up: a GP signs up alone, free days, a guided first day (role 20) | **Done on our side. No doctor has tried it, and it is switched off** |
| 2 | Library for centres: shared workflows and templates, checked by HQ, rating (role 12) | **Done on our side. No centre has lent anything yet** |
| 3 | Partner page: resellers and branches, fees, targets (roles 3, 55) | **Done on our side. It is off: the owner decides if HQ pays partners** |
| 4 | 10,000 centres test: 10 cells, cost per centre, one-button new cell (role 1) | **Done on our side. Ten cells ran on one small computer. No real server, no real price** |
| 5 | Lessons of hospitals: best settings, starter set for clinics, report (roles 36, 40) | **Done on our side. No hospital has told a lesson yet** |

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

# Part 2 (30B): library for centres

![Library](../previews/sprint-30b-1-the-shelf.png)

Steps of a visit, lists for looking around and own reports were there (sprints 7, 9 and 12). Each centre had to begin with an empty page.

## Plan and decisions, part 2

1. **Three kinds:** steps of a visit, lists for looking around, reports. No order sets, no medicine, no text for patients: these are medical, or belong to the laboratory of one centre.
2. **A centre sees every word before it goes out.** Services, numbers of its own and names of people are not in it. When something changes in between, it has to be read again.
3. **The program looks for a phone number, an e-mail, a page, money, the name of the centre, names of the team, and names of patients.** It stops the sending and says what it found. It does not find everything, so two people look too.
4. **Other centres never see where it comes from.** HQ does, to ask.
5. **A person of HQ reads every line.** What is about care needs a registered doctor, typed by a second person who looks up the number. When there are own words for nurses or doctors in it, HQ cannot say "only about work". The database holds the rule too.
6. **What was sent never changes.** A better one is sent anew.
7. **A copy is never in use by itself.** Steps come as a draft, lists are switched off, reports are only a question. The centre switches on.
8. **"Does it help?"** One answer for each centre that has a copy. Under five answers nobody sees a number, HQ neither. Things are rated, never centres.
9. **Taken out later:** whoever has a copy reads why. The copy stays theirs.

Switch: `library`. Ability: `UseLibrary` (owner, practice manager, quality lead). Tables: `library_items`, `library_uses`. Test system: `demo:centre … --library`.

## Limits, part 2

- The shelf belongs to one cell. Things do not travel to other cells yet.
- No message to a centre when a copy was taken out. It stands on the page.
- No comments between centres.
- A first name that nobody in the team has is not found by the program.
- The answers come from centres that chose the thing themselves. They prove nothing about care.
- Not in the care app.

## Not proven, part 2

- **No centre has lent anything.** The shelf in the pictures is made up. We have no real content to begin with.
- No doctor has read one. No lawyer has read what a centre allows when it lends something.
- Whether centres want to lend at all.

## What we read, part 2

- [Practice Fusion](https://practicefusion.com/electronic-health-record-templates/sharing-custom-templates): thousands of templates of doctors, with ratings. **Far ahead: real content.**
- [Jane](https://jane.app/guide/chart-template-library): a large library, by field of work.
- [Study in the USA](https://www.healthcaredive.com/news/Are-Templates-Good-for-EHR-Clinical-Notes-Clinician-Burden/880872/): most of 100,000 templates were used by one person only.

# Part 3 (30C): partners and branches

![Partner](../previews/sprint-30c-1-my-centres.png)

Two kinds of people sell for others. A **partner** brings centres to HQ (role 3 looks after it). A **branch** sends goods for a vendor (role 55). Branches, their shelves and their orders were there (sprint 6). Target and earnings were missing.

## Does this break decision 0002?

Decision 0002 says: no split payments and no commission, HQ only sells packages. It is about money of patients and of the store, and it stays. The plan of 24 December also names a "commission for selling software". So:

- A fee comes **only out of what a centre has paid to HQ for its package.** Money of patients, claims, orders and vendors is never read for it.
- The program sends no money. It writes a paper. HQ pays at its own bank.
- **It is off, and stays off until the owner says that HQ pays partners at all.** Every number is typed by HQ. The numbers in the pictures are made up.

## Plan and decisions, part 3

1. **The practice asks by itself, with the link of the partner.** It reads who gets a fee before it sends, and can leave the company out.
2. **Two people of HQ write and agree, then the partner says yes.** The database holds this. What is agreed never changes, a new agreement takes its place from a month on.
3. **The partner confirms that nothing is given or taken for sending patients.** Without that there is no yes.
4. **A partner sees names, not insides.** Name, open or not. How far the set-up is only when the owner of the centre says yes, and the owner can close it at any time. Never patients, bills of patients or people.
5. **Fees are counted anew each time.** Only fully paid invoices, without VAT, to the cent. A paper takes what is not on an earlier paper. An invoice that is taken back comes off the next one by itself.
6. **One person writes the paper, another one pays it.**
7. **No fee for the own practice** of somebody who works for the partner.
8. **The list of talks belongs to the partner:** practice and place, no person. HQ sees how many.
9. **Nobody is ranked.** HQ sees partners by name.
10. **Branches:** the vendor types a target and an amount for each order that has arrived. A month that is over does not change. The branch reads the same page. HQ has no part in it.

Switches: `partners`, `branch-aims`. HQ ability: `KeepPartners` (super admin, country manager, sales). Papers: who handles invoices. Tables: `partners`, `partner_people`, `partner_terms`, `partner_centres`, `partner_talks`, `partner_papers`, `branch_aims`, and one column in `join_requests`. Test system: `demo:partner <phone>`.

## Limits, part 3

- The link is only for new practices. HQ cannot connect a centre that was there before.
- When a partner is ended, fees for its centres go on until HQ ends each one. What is right stands in the contract.
- The partner writes its own invoice. We do not read it, and its VAT is not in our sums.
- From its fee a partner can work out what a centre pays for its package. The practice reads that it sees its own fee.
- Goods that came back after they arrived still count for the branch.
- No message when an agreement waits. It stands as a number in the menu.
- One cell. A partner with centres in two cells has two pages.
- A partner sells and helps. It cannot open a centre or look inside one.

## Not proven, part 3

- No partner and no branch has used it.
- **No lawyer has read it.** Most of all: what may a doctor get who tells other doctors about us?
- Whether a fee brings centres at all, and which one.

## What we read, part 3

- [Pabau](https://pabau.com/?p=79622): up to 20% for up to three years. [OmniMD](https://omnimd.com/partner-program/): 10 to 20%, with a page that shows leads and commissions. **Ahead: real partners.** These are their numbers, not our proposal.
- [Cubiko Multisite](https://kb.cubiko.com.au/en/multisite): a group sees numbers over all its practices, without patients.
- On the pages that we read we found nothing about telling the practice that somebody gets a fee.

# Part 4 (30D): 10,000 centres in ten cells

![The next cells](../previews/sprint-30d-1-the-next-cells.png)

A new cell was one command with ten words to type (28). The room of one cell and its cost were there (27). Nobody had run ten cells, nobody could see what 10,000 centres cost, and a word typed wrong went into the new server.

## Plan and decisions, part 4

1. **One super admin prepares the next cell on a page, another one allows it.** Name, address, country, place, first person. The page checks all of it.
2. **The new server gets one command and a code.** The code is seen once, works 24 hours, and only for the first server that uses it. We keep only a mark of it. The rest comes from the first cell over a closed line.
3. **The page starts nothing and pays nothing.** Servers, the address, the two keys from the safe and the first restore stay with people.
4. **How many cells for how many centres, and what one centre costs,** from 1,000 to 100,000. Counted from last night and the prices that HQ typed. No price is ours. When none is typed, the page says so.
5. **Never more than 1,000 centres in one cell in this count,** also when a server could hold more. When one breaks, only its centres stop.
6. **What it brings stands beside what it costs.**

HQ only, no switch: a centre sees nothing of it. Table: `cell_plans`. Test system: `demo:growth`, with made-up prices.

## What the test found

Ten cells with 1,000 made-up centres each on this computer (2 cores, 8 GB): 631,670 patients. One cell with a full mix of 5.6 GB, nine lighter ones. How and all numbers: `docs/testing/load.md`.

- **Separate:** each table closed in all ten. No centre, patient or key stands in two cells. A sign-in of one cell is nothing in another one.
- **Together:** 350 people in ten cells at once, half of all pages under 53 ms, no error.
- **New tables** in all ten: 2 seconds.

It also found three things that no small test had seen:

| Found | What it did | Now |
|---|---|---|
| Eleven groups of addresses shared one name | **The first real server would have stopped at `route:cache`,** since sprint 23 | Repaired. A test makes the list with each change |
| A tool for programmers wrote each opened page into files | On test systems pages took six times as long, and the disk got full. Never on a live one | Off everywhere, with a test |
| A list of connections was read from its file about 30 times for each menu | Half of the time of a menu that is counted anew | Read once: 149 ms became 75 ms |

## Limits, part 4

- The count says: twice as many centres need twice as much. Real centres can be different.
- The program orders no server, sets no address and moves no centre between cells.
- **No real people in a second cell** before there is one central list of people. That stays as it was. So 10,000 centres need that list first.
- The command shows `CELL_ADMIN_PASSWORD` as three dots. A person types it on the server and closes the window.

## Not proven, part 4

- **No server is rented.** Ten cells on one computer say nothing about ten servers, a real line or a disk that breaks.
- **1,000 people in the same minute are too much for these two cores:** half of the pages took 2.7 seconds. What a real server holds has to be measured there.
- The test opened pages. Writing at the same time was only the work of the program itself.
- What a real cell costs. HQ has to type the first real bill.

## What we read, part 4

- Amazon Web Services on cells: [how centres are placed](https://docs.aws.amazon.com/wellarchitected/latest/reducing-scope-of-impact-with-cell-based-architecture/cell-placement.html) and [why a fixed size](https://docs.aws.amazon.com/wellarchitected/latest/reducing-scope-of-impact-with-cell-based-architecture/why-to-use-a-cell-based-architecture.html). Our limit of 1,000 follows this idea.
- [Neon](https://neon.com/faqs/best-postgres-services-isolated-database-tenants) and [ClickHouse](https://clickhouse.com/resources/engineering/multi-tenant-saas-postgres-architecture) on many customers in one database or in many.
- **Still far ahead of us:** the large clouds order servers and move customers by themselves.

# Part 5 (30E): lessons, starter sets, and how others set it

![Library](../previews/sprint-30e-1-starter-set.png)

The library of part 2 lends steps, lists and reports. What was missing: the story behind it, a start with one tap for a new clinic, and an answer to "how do others do it?". Roles 36 and 40, the quality lead of a laboratory and the ward manager, had no way into the library.

## Plan and decisions, part 5

1. **A lesson has three boxes:** what went wrong, what we changed, what was different after. Also when it did not work. It says if somebody counted it or if it is an impression, and for how many weeks it was tried.
2. **It goes the way of the library:** the program looks for names, phones and money, and a person of HQ reads it. **Medicine, ward, handing over, going home and laboratory always need a registered doctor.** HQ cannot leave that out.
3. **"We try it" changes nothing in the program.** The centre says later if it helps.
4. **A starter set:** HQ puts 2 to 12 things from the shelf together, for one or more packages. **A second person agrees,** and the database holds this. The clinic takes all with one tap, as copies that are not in use.
5. **How others set it:** five settings, counted once a night. The length of a usual visit, and four about booking online. **Nothing about care.**
6. **We call it "how others set it", not "best".** What many choose is not proven to be better. When most centres have what the program begins with, the page says that many may never have changed it.
7. **Never fewer than five centres in a number.** The database refuses a smaller one. That there are others is said, how many is not.
8. **Nothing changes by itself.** The page leads to the setting, a person decides.
9. **Report of HQ:** lessons by topic, answers, sets and settings, on one page to print. Never the name of a centre. Hospitals are not compared.

Switch: `lessons`, needs `library`. Ability: `UseLessons` (owner, practice manager, quality lead, ward manager, quality lead of the laboratory). Tables: `starter_sets`, `starter_set_uses`, `choice_sums`. Once a night: `choices:count`. Test system: `demo:centre … --lessons`.

## Limits, part 5

- Only five settings. Others are about care, or too special to compare.
- "The same package" is a rough group: a clinic with two doctors stands beside one with ten.
- Sums and lessons belong to one cell.
- Who has fewer than four others with the same setting sees nothing.
- Between two nights somebody could work out one centre when a number changes by one. The page does not show older numbers.
- **After a step back to the program before this one, the library page of HQ cannot show lessons that are there already.** Take them out first.
- On the website, not in the care app.

## Not proven, part 5

- **No hospital and no clinic has told a lesson.** All in the pictures is made up, also the numbers of centres.
- **We have no starter set to begin with.** It needs good things on the shelf, from real centres.
- That a lesson from one centre helps another one.
- No lawyer has read if centres have to be asked before their settings are counted. The words of the update tell them.

## What we read, part 5

- [Patient Safety Learning, the hub](https://pslhub.org/learn/patient-safety-learning/1-year-anniversary-a-celebration-of-the-hubs-achievements-r3162): hospitals tell there what they changed, and others try it. **Far ahead: real stories.**
- [Learning hub of the World Health Organization](https://hlh.who.int/about-us/overview): lessons of whole countries.
- [American Medical Association on a study in four hospitals](https://www.ama-assn.org/practice-management/digital/62-clicks-order-tylenol-what-happens-when-ehr-tweaks-go-bad): the same product needed very different numbers of clicks, because each hospital had set it differently. That is why we show settings.
- On the public pages that we read, we found no program for clinics that shows a centre how others have set it. That does not mean that there is none.
