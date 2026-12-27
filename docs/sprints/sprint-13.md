# Sprint 13: Wave 1 goes live

Started 26 December 2026. Five parts, each its own pull request. **Nothing is live. Going live is the decision of the owner, not of the builders.** We build what HQ needs on that day and in the first weeks.

| Part | What | State |
|---|---|---|
| 1 | App release: website first, phone apps later, help inside the apps, watch the first bookings | **Done on our side. No app is in a store, no hosting, no real booking** |
| 2 | The first 10 centres: training on site, daily fixes, list of feedback (role 4) | **Done on our side. No centre has been trained, there are no real centres** |
| 3 | The first vendors and branches (roles 6 and 7) | **Done on our side. No real vendor, no real order** |
| 4 | Run it well: monitoring, who is on call, second cell, updates in waves (roles 1 and 5) | **Done on our side, tried with three cells on one computer. No hosting, nobody is on call yet** |
| 5 | Imaging: list per machine, safety questions, pictures and dose (role 33) | **Done on our side. No machine is connected, no radiographer has used it** |

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Who opens the door | **Two different super admins**, and only when the whole list is true | One person: faster, and a mistake goes live |
| Who stops | One person, at once, with a reason | Two: too slow when something is wrong |
| What a stop does | No new centres. **Centres that are open go on**, their patients need them | Close all: dangerous for patients |
| How many doors | Three: first centre, website, phone apps | One big day |
| How many centres before the website is open | 1 | |
| Time before the apps | 3 days after the website, and 3 quiet days before the website. Our own choice, one line in `launch.json` | |
| What is quiet | No booking failed on our side, and no urgent question is open. **Days before the first centre do not count** | Ask somebody |
| Something is not true any more later | The page says so in red. **The door does not shut by itself** | Shut it: then a wrong check stops the work |
| Test systems | The doors stop nobody there | |
| Watch bookings | **Only how many, never who and never for what** | Follow each person: we do not want to know |
| One person opens the page ten times | Counts once a day | Count each time: the numbers lie |
| Which bookings are seen | The page of a centre in the website and in the app: opened, saw a time, found none, booked, refused, failed. Later: came, missed, message did not go out | |
| "Get the app" | An open page. It says "soon" until the third door is open | Links that lead to nothing |
| Help | Starts with the answers about the page where the person stands | One long list, as before |
| Switch for centres | None. HQ and open pages only, and nobody is live | |

## Part 1 in short
**HQ, Launch** (who opens centres sees it, only super admins sign): three doors with their lists. 11 points are checked by the platform itself, 12 are ticked by a person with a name. The list "Before going live" of Settings has moved here.
**HQ, First days:** new centres, who looked, who booked, who needs a call and why, how far people come, per day. Six kinds of trouble, each with what to do.
**The live system asks the doors:** no centre before the first yes, one centre before the second.
**For everybody:** `/get-the-app`. **Help** on the website and in the apps begins with "About this page". Seven new answers. In the patient app the help answers now follow the language, like on the website.
**Delivery app:** the button to look around with made-up people. It was missing for the stores.

**Database, only added:** `launch_signs` (the program can only add, not change), `booking_counts`. **API v1, added:** `delivery` at `/look-around`. **Setting:** `PLATFORM_LAUNCH_GATE`, on by itself in production. **Demo:** `demo:launch`.

**Limits:** we do not see how many people start the app, only the page of a centre. A person who gives up while typing is not seen. A fault before the page of a centre is not counted. "Failed" is a fault of the program, not of the phone network. The numbers of visits and messages are up to one hour old. A stop does not take an app out of a store: the stores have their own button.

**Not proven:** no real booking, no real yes, no real phone. The levels for "needs a call" (for example fewer than 1 in 5 books) are our guess until there are real days.

## The day itself, for HQ
1. The list of the first door is true. Two super admins say yes. Open the pilot centre.
2. Each morning: Launch, First days. Call who needs it. A failed booking goes to the technical team first.
3. After the pilot: second door. Then centre by centre, not all in one day.
4. Three days later: third door. In App Store Connect choose the release over 7 days for each **update**, in Google Play a small percentage first. **A first release has no such steps**, so the first app goes to few people by telling few people.
5. Something is wrong: Stop on the page. In the stores: pause or halt. **Who has the new app keeps it**, so a repair needs a new version, or "too old" under Settings, Phone apps.

## The law and the rules, for part 1
Read on 26 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| A written contract between the centre and us about keeping data safe (POPIA, section 21) | [Michalsons](https://www.michalsons.com/focus-areas/privacy-and-data-protection/does-someone-else-process-your-personal-information), [Fasken](https://www.fasken.com/en/knowledge/2023/09/beware-of-the-operator-contract-a-necessity-for-popia-compliance) | A point on the first list. **The contract itself has to be written by a lawyer** |
| England: health software needs a list of dangers, a safety report and a named clinician who signs. Not a law here, a good rule | [NHS England](https://england.nhs.uk/long-read/digital-clinical-safety-assurance) | We have the list of threats. **The clinician is missing** |

## Leaders, part 1
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [RecoMed](https://recomed.co.za), South Africa | Says more than 100,000 bookings online each month | **Far ahead: real patients, real centres** |
| [Healthbridge with RecoMed](https://healthbridge.co.za/vas-recomed/) | Bookings go into the calendar of the practice | Ahead in use. We found nothing public about how they watch new practices |
| [App Store](https://www.developer.apple.com/help/app-store-connect/update-your-app/release-a-version-update-in-phases), [Google Play](https://support.google.com/googleplay/android-developer/answer/6346149?hl=en) | Updates in steps, with pause or halt | We use theirs, and add what they do not know: does booking work? |
| [Go-live lists of HealthIT.gov](https://healthit.gov/faq/how-do-i-best-plan-system-go-live), USA | Lists on paper for the days before | Ours checks 11 points by itself, and holds the door |

**Our score, own judgement, minimum 9:** nobody goes live alone or by mistake 9.5, first days with a reason for a call 9, privacy of the counting 9.5, help on the page 9, look 9. **Below our minimum:** apps in the stores **0**, live system **0**, real bookings **0**, clinician who signs for safety **0**, contract **0**.

## What we need from others, for part 1
Hosting account. Expo, Apple and Google accounts in the name of the joint venture. SMS and WhatsApp service. Lawyer (contract, privacy page). Doctor. Outside security test. Pilot centre. **A second super admin**: one person cannot open a door.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Where people tell us something | **One place: Help, as before.** HQ puts the same questions on one line of the list | A second page for ideas: people do not know which one to take |
| Who hears that it is repaired | Everybody who asked, by message, once. By itself | HQ writes to each one, and forgets some |
| "We will not do it" | Also told, with the reason | Silence |
| How fast | Stops the work: 8 hours. Slows the work: 3 days. Small: no promise. **Our own aim, no contract** | |
| What a trainer has in the hand | A sheet on the phone: 7 topics, what to show, what to let them try | A handbook |
| How we know that it was enough | Three signs: the trainer says it for each topic, each person says it after the training, and we count who has practised | A signature on a list of people who came |
| Asking the team | One tap a day, only in the first 30 days, from 14:00 on. **HQ sees how many, not who** | A long form after a month |
| Bad day | The person can write at once what went wrong. Then we know the name, because the person wants an answer | |
| Two trainings at the same time | Not possible for one trainer | A warning |
| Names of people who came | **Not kept.** Only how many | A list: HQ does not need it |
| Switch | `first-weeks`, for what the centre sees. HQ plans also without it | |

## Part 2 in short
**HQ, Training** (super admin, onboarding and training): new centres with what is missing, plan, move, call off, the sheet, how the days went, topics that have to be shown again.
**HQ, Fixes** (super admin, support, onboarding and training): one line for each thing, how many people and centres asked, what is late, how long a repair takes, finish and tell everybody, "it came back".
**HQ, Help:** "Put it on the list" beside each question.
**Centre, My day:** who comes when, "Can you work alone now?", "How did today go?". **Centre, Help:** "You told us, we repaired it".

**Database, only added:** `trainings`, `training_answers`, `day_moods`, `day_mood_marks`, `fixes`, `help_requests.fix_id`, two numbers in `centre_starts`. **API:** nothing new. **Messages:** three new ones (planned, moved, called off). **Demo:** `demo:first-weeks`.

**Limits:** website only, not in the care app. No reminder on the day before. No calendar file. A trainer can be planned on a day off, because HQ has no days off in the system. No certificate. In a centre with one or two people the number tells who it was. The numbers of the team and of practice are up to one hour old. The words on the list are written by a person, and nobody checks them before centres read them. HQ English only.

**Not proven:** **nobody has been trained with these sheets.** The times for each topic are our guess. The limits for "needs you" are our guess.

## How the first 10 centres go, for HQ
1. One week before: setup guide to the end, everybody has practised once.
2. Day before: print the day list, book half as many patients.
3. First day: the trainer is there from the first patient to the cash-up. Second day too.
4. Each evening: look at Training and Fixes. Call where a day was bad.
5. After one week: a short one by video for topics that have to be shown again.
6. Next centre only when the last one had a quiet week. **Ten centres need about ten weeks of one trainer (our estimate).**

## The law and the rules, for part 2
Read on 26 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Who handles data for a centre keeps it secret, and only does what the centre knows and allows (POPIA, section 20) | [Linklaters](https://www.linklaters.com/insights/data-protected/data-protected---south-africa), [Acts Online](https://www.acts.co.za/protection-of-personal-information-/20__information_processed_by_o) | A trainer sees no patients in our pages, and trains with made-up ones. **A trainer in the room can see a real screen: the contract has to say something about it** |
| Staff who work with personal data need training. We found no hours in the law | [Michalsons](https://www.michalsons.com/focus-areas/privacy-and-data-protection/popi-act-training-or-elearning) | The first topic of each training is about privacy |

## Leaders, part 2
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [KLAS Arch Collaborative](https://klasresearch.com/archcollaborative/report/clinician-training/303), research in many countries | 5 to 8 hours at the beginning, 3 to 5 hours each year after | All our topics together take about 5 hours. **At the lower end** |
| [GoodX](https://goodx.co.za/blog/electronic-medical-records-software-training-south-africa/), South Africa | Training for practices, short courses online, a learning centre | **Far ahead: real courses, real trainers.** We found nothing public about measuring if people can work alone |
| [Healthbridge](https://healthbridge.co.za/), South Africa | Consultants in the regions help to begin | **Far ahead: people on the ground** |
| [Canny](https://canny.io/blog/?p=1573) | Same wishes put together, people hear when it is ready | Same idea. Ours sits inside Help, so nobody needs another place |

**Our score, own judgement, minimum 9:** one place to ask and everybody hears the end 9.5, sheet for the trainer 9, knowing who needs help 9, privacy of the answers 9, look 9. **Below our minimum:** real trainings **0**, trainers **0**, courses with films **0**, in the care app **0**, in other languages **0**.

## What we need from others, for part 2
One or two trainers. Dates of the pilot centre. An hour with a receptionist, a nurse and a doctor to read the sheets. A yes to our repair times: 8 hours only works when somebody is there in the evening and at weekends.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| What a vendor pays | **A price per month: R999 for the shop, R299 for each open branch after the first.** With VAT. Our examples, HQ changes them under Packages | A part of each sale: fixed decision, we take none |
| Numbers of invoices | One row for centres and vendors together, without holes | Two rows |
| The month in which a shop opens, or opens again | Free | Sums for a part of a month |
| A shop that HQ has closed | No invoice | |
| **A vendor pays late** | Three messages (after 1, 8 and 15 days). **Nothing closes by itself.** A person of HQ talks to the vendor and can close the shop. The owner has to say if this is right | Close it after a warning, as with add-ons of a centre: then centres lose their supplier |
| A new price | 30 days before, as for centres | |
| "In time" | Before the time that the vendor promised. On the promised day or before | One time for all |
| Aims | 95 of 100 answered in time, 90 on the day, 98 with nothing wrong. **Our own numbers** | |
| When we judge | From 5 orders on. The newest 50 of each vendor, so who gets better stands better | From the first order |
| What HQ sees | Numbers of each vendor. **No centre, no goods** | |
| Before the first real order | A trial order with six steps, also sending back and money back. Each try is kept | Trust that it works |
| Who sees the aims | The vendor its own, HQ all. Centres do not | Stars in the store: a few orders say nothing |

## Part 3 in short
**HQ, First orders** (vendor manager, order and delivery manager, super admin): four goals (3 vendors, 3 branches, 50 orders, 5 solved returns), three aims, which vendor needs a call and why, the trial order, per week, why goods go back.
**HQ, Invoices and Packages** (finance, super admin): vendors with their first month, prices for vendors, invoices, payments, credit notes and the money check for both.
**Vendor, Our package** (admins only): what to pay, what it is made of, invoices to print, address for the invoice, how the own orders go.

**Database, only added:** `vendor_terms`, `vendor_invoice_tells`, `vendor_trials`, `hq_invoices.vendor_id`. The centre of an invoice may be empty now, and the database checks that exactly one of the two is filled. **API:** nothing new. **Switch:** `vendor-package`. HQ cannot bill a vendor before it has the page. **Demo:** `demo:vendor-package`.

**Limits:** we believe the day on which the centre said "it is here". Public holidays are not known. No online payment of invoices. The invoice counts the branches of the day on which it is made. A shop without any branch pays the same as one with one. The trial order is a list that a person ticks, not a robot. The list shows the 40 newest shops, older ones by name.

**Not proven:** **no vendor has paid, sold or sent anything.** Nobody has said that R999 is a good price. An accountant has not read the invoice.

## The law and the rules, for part 3
Read on 26 December 2026. An accountant has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| A tax invoice names both sides with address and VAT number, has a number, a day, what and how much, and the VAT | [SARS](https://www.sars.gov.za/businesses-and-employers/government/tax-invoices/), [VAT Act, section 20](https://www.acts.co.za/value-/20__tax_invoices) | All of it stands there. HQ sees when the address of a vendor is missing |
| More than R5 000: a full tax invoice. Up to that, a short one is enough | [SARS](https://www.sars.gov.za/?p=294) | Ours always has the full form |
| Within 21 days | [SARS, note 83](https://www.sars.gov.za/legal-intr-in-83-application-of-sections-207-and-215) | Made on the first morning of the month |

## Leaders, part 3
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Takealot](https://smesouthafrica.co.za/how-to-become-a-seller-on-takealot/), South Africa | A price per month and a part of each sale | **Far ahead: buyers and warehouses.** We take no part of a sale |
| [Amazon](https://m.media-amazon.com/images/G/09/jpmplegal/G200205250_EN.pdf) | Fewer than 1 of 100 orders with a fault, else a shop can lose its account | Far ahead in numbers and tools. We call first, and judge nobody on four orders |

**Our score, own judgement, minimum 9:** invoices for vendors 9, one money check for all 9, who needs a call 9, trial order with a return 9, look 9. **Below our minimum:** real vendors **0**, real orders **0**, prices that somebody has agreed to **0**, invoice read by an accountant **0**.

## What we need from others, for part 3
Three vendors who want to begin, each with one branch and somebody who drives. **A yes to the prices, and to "nothing closes by itself".** The accountant. An agreement with vendors, written by a lawyer.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Who watches | Our own program each minute, the other cells, and later one service outside | Only a bought service: it sees that the door opens, not that messages stay away |
| Who is called | First person, after 10 minutes the second, after 20 minutes all super admins, then once an hour | All at once: then everybody thinks that another one does it |
| When does it wake somebody | Seven kinds of trouble that stop work: pages break, messages stay away, workers stand still, database or disk full, centres not kept apart, a cell silent | Everything: after a week nobody looks any more |
| What waits for the day | Slow pages, work that waits or broke, backup, a cell that is nearly full. From 08:00 to 18:00 | |
| When is it an alarm | Bad two minutes in a row. Over: fine five times in a row | At once: one bad minute wakes somebody |
| Nobody is planned | All super admins | Nobody: the worst answer |
| The message | By SMS first, without the queue: it also goes out when the workers stand still | Through the queue like all others |
| A message does not go out | The next person is called a minute later | Wait ten minutes for an answer that cannot come |
| After an alarm | Somebody says what it was. The page shows it to the next one | Forget it |
| How good are we | Minutes of the last 30 days without broken pages. **A minute in which nobody looked counts as bad.** The aim is 99.9 of 100, our own choice | Count only the minutes that we saw |
| Update by itself when a page breaks | As before: a new function goes back by itself, a new program too | |
| How do cells know each other | Each writes the other one down, with one secret | A central place: when it breaks, all break. **Needed later, see below** |
| What do they say | Numbers, and "does this phone work with you, yes or no" | Lists of people |
| A cell is full | No new centre comes in, and HQ reads where there is room | Let it get slow |
| Switch for centres | None: HQ only | |

## Part 4 in short
**HQ, On call** (support, super admin): what is broken now with the steps to follow, "I take it", notes, who was called. Who is on call in the next 8 weeks, and how often somebody was woken at night. 12 things that are looked at each minute. Pages that broke or were slow in the last 24 hours. Earlier alarms and what they were. A test alarm.
**HQ, Cells** (super admin): each cell, how full, which program, does it live. Add one with a secret that is shown once.
**Launch list:** two new points for the first centre: two people are on call and it was tried, and somebody outside watches us. Now 25.
**For everybody:** who works in another cell sees it after signing in, under "Where to?", and goes to its address. There is one new open address, `/pulse`: yes or no, for a service outside.

**Database, only added:** `watch_minutes` (35 days), `watch_checks`, `alarms`, `alarm_calls`, `alarm_notes`, `duty_weeks`, `cells`. **Between cells:** `/api/cells/beat` and `/api/cells/works`, signed, not part of API v1. **Timer:** `watch:look`, each minute. **Settings:** `PLATFORM_CELL_ROOM`, `PLATFORM_CELL_TEST`. **For the update tool:** `cells:list`. **Demo:** `demo:watch`.

## Tried with three cells on one computer, 27 December 2026
`deploy/practice/cells.sh`: a test cell and two others, each with its own database, server, workers and timer. Made-up centres.

| What | What we saw |
|---|---|
| New program from cell to cell | All three have it, one after the other, with new tables. On one of them we opened the sign-in page twice a second, before, during and after, 378 times: it always came |
| A program that is broken on purpose | The test cell said no ten times, got the old program back, and works. **The other two never got it** |
| One cell switched off | Both others had an alarm. That was about 7 minutes after its last sign of life |
| Somebody works in the other cell | Was found there. Two others were rightly not found |

**What this does not show:** no hosting, no load balancer, no many people at once, no key service. The alarm messages were test messages.

## The second cell: what is still missing
Two cells work side by side, and each is complete. **But a patient who goes to centres in two cells has two accounts, and the health passport does not go from one cell to the other.** "One phone number, one account" is a fixed decision. So real people may come into the second cell only when one of these is built:

| | A. One small central list of people (recommended, as decision 0003 says) | B. Cells ask each other |
|---|---|---|
| How | Accounts and "who works where" move to one database of their own | Each question goes to all cells |
| Good | One account, one sign-in | Nothing central that can break |
| Bad | When it is down, nobody new can sign in, so it needs two copies | Slow with 100 cells, and hard to keep right |

**When:** begin at 700 centres in the first cell. The page warns at 800. Until then one cell and one test cell are enough.

**More limits:** the timer cannot see that it stands still itself. Other cells see it, or a service outside, or whoever opens the page. The numbers do not see a wrong sum or a wrong word. Messages of centres are counted together with ours, not by centre. People in the phone apps are not sent to another cell. The first person is called by message, not by a ringing phone. A person who is planned and on leave is called anyway.

**Not proven:** nobody has ever been woken by it. All levels (2 of 100 pages, 500 waiting, 10 minutes) are our guess until there are real days.

## The law and the rules, for part 4
Read on 27 December 2026. A labour lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| 12 hours of rest each day, 36 each week. By written agreement the daily rest can be shorter | [Western Cape Government](https://www.westerncape.gov.za/basic-conditions-employment-act), [the Act, section 15](https://lawlibrary.org.za/akn/za/act/1997/75/eng@2020-01-01/source) | The page counts nights and says that the next day begins later. **It stops nobody. Pay for being on call has to stand in the contract** |

## Leaders, part 4
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [PagerDuty](https://support.pagerduty.com/docs/escalation-policies) | Calls the next person when nobody answers, [30 minutes if you change nothing](https://support.pagerduty.com/v1/docs/escalation-policies). [Five are their own advice](https://response.pagerduty.com/oncall/being_oncall/index.html). [From 21 dollars per person and month](https://pagerduty.com/?p=57863) | **Ahead: ringing phones, an app, many countries.** Ours costs nothing extra and shows the steps for our own program. It can come on top later |
| [Google](https://sre.google/sre-book/being-on-call/) | Always two people, and at least eight in a team, so that each one has it one week in four | **Far ahead. We have no team yet** |
| [Amazon Web Services](https://docs.aws.amazon.com/solutions/cell-based-architecture-on-aws/) | Cells of a fixed size, and a thin layer in front that knows who lives where | Far ahead. We have cells of a fixed size. **The layer in front is only a first step** |
| Healthbridge, GoodX, South Africa | We found no public page about how well they run | Nothing to compare |

**Our score, own judgement, minimum 9:** alarm with steps, and the next person 9, alarm without the workers 9, plan of the weeks 9, cells that watch each other 9, look 9. **Below our minimum:** new program from cell to cell **7** (before 5: now with real programs and tables, still without hosting), second cell for real people **5**, people who are on call **0**, service outside that watches **0**.

## What we need from others, for part 4
**At least two people who can be woken, better four.** Pay and rest in their contracts. An SMS service. A service outside that opens `/pulse` each minute and rings a phone. The hosting.

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| Whose questions are they | Short ones from public lists, with the source beside them. **A radiographer or radiologist of the centre reads them and says yes with an HPCSA number. Before that nobody goes in** | We decide what is safe: not ours to do |
| The questions change, or the centre adds one | They have to be read again. The yes belongs to exactly these words | A yes once for all time |
| "I do not know" | Counts like yes | Counts like no: that is how somebody with a pacemaker gets into a magnet |
| Who is asked about pregnancy | Age 11 to 55, not a file that says male, when the beam goes between knees and diaphragm, and before MRI. The ages come from an English hospital | Everybody, also for a hand |
| After a stop | A doctor decides, here or on the phone with the name written down. **The computer never decides** | The computer says no |
| Who works with the machine | Beam and magnet: radiographer or radiologist. Ultrasound: also a doctor or midwife | Everybody of the care team |
| Who may ask for a picture | Doctor, clinical associate, midwife, dentist. The desk copies a letter, with name and number | |
| How long a yes counts | 2 hours. Our own choice | The whole day |
| At the magnet | Asked twice, the second time at the door | |
| Dose | As it stands on the machine, in its own unit. We keep one unit. "It shows none" is possible | Only when somebody thinks of it |
| A strange number | More than 5 times the usual one here: look again. It is about a slip of the finger, not about the patient | Alarm |
| Level of dose | The centre writes its own, with who says so. Compared with the middle of at least 10 pictures, **never with one patient** | Numbers from us: we found none for the whole country |
| Pictures | The file of the machine (DICOM) or a photo. Locked. We compare birth date, name and side. **To show, not to find an illness on** | A viewer of our own: it has to be a licensed one, sprint 14 |
| A wrong picture | Out of sight with a reason. Not deleted | Delete |
| The register for the law | Fills itself, one file for Excel per month | A second list to type |
| Switch | `imaging` | |

## Part 5 in short
**Imaging** (radiographer, radiologist, imaging manager, doctors, desk, nurse): today per machine, who needs a time, who waits for a doctor, how often one is made again and why.
**One picture:** time, questions, picture and dose, with all that happened.
**Patient:** order a picture. The same one within 30 days asks for a second look.
**Register of radiation:** each picture of the month, the usual dose beside the level of the centre.
**Machines and pictures:** machines with hours, licence and unit, kinds of pictures, the questions with their sources.

**Database, only added:** `image_machines`, `image_exams`, `image_accepts`, `image_orders`, `image_files`, `image_lines`. The program can delete none of the orders, files and lines. **API v1:** nothing. **Demo:** `demo:centre <phone> <name> --imaging=<phone of a radiographer>`.

**Reading files of machines:** written by us, about 300 lines, because we only need some values and one grey picture. Compared with the program pydicom on its own test files: name, birth date and kind were the same in 64 of 65 files that both could open. The last one breaks the standard, and we read no name from it: then a person has to look twice. Three old or rare ways of packing are refused. A packed picture is kept, but not shown. 1 500 files that were broken on purpose did not make it fall over.

**Limits:** **no machine is connected.** The radiographer types the name at the machine and the dose here, or brings the file on a disk. Lists that go to the machine by themselves (DICOM worklist) need a small computer in the clinic between us and the machine, and a real machine to try it with. Up to 12 files of 20 MB each: a whole CT belongs into a picture archive (PACS). The server must allow 20 MB for one file. The night check of backups counts papers of patients, not yet these pictures. No reminder to the patient with the time. The time does not stand in the diary. No bill by itself. Contrast: no questions of ours. Dentists: the code of practice for X-rays that we read leaves teeth out. Not in the care app. English only. What the picture showed is still missing in the register: it comes with the radiologist.

**Not proven:** no radiographer has read the questions or used a page. No real picture went through. No inspector has seen the register.

## The law and the rules, for part 5
Read on 27 December 2026. A radiographer and a lawyer have to check our reading.

| Rule | Where | What we did |
|---|---|---|
| No X-ray machine without a licence | [SAHPRA, code of practice](https://sahpra.org.za/code-of-practice-for-users-of-medical-x-ray-equipment-01-2015-2-2) | Number and last day of the licence. Red line after it. **It stops nobody** |
| A register for 5 years: name, birth date, gender, day, why, what, how many with the ones made again, minutes and dose, a short word about what it showed | The same, 4.4 | All but the last one. **We have not decided how long after 5 years** |
| Only registered people work with it, and only registered people may ask for a picture | The same, 5.1 and 7.1 | Built in |
| Nobody holds a patient who is under 18 or pregnant, and never without an apron | The same, 7.6 | Name and a tick |
| Breast X-ray only with an extra qualification, C-arm only radiographer or radiologist | The same, 5.2 and 5.3 | **Not checked by the program** |
| Before a magnet: a form each time, asked twice, each yes looked into | [Image Wisely](https://imagewisely.org/Imaging-Modalities/Magnetic-Resonance/Basics-of-MRI-Patient-Screening), USA | Six questions, twice |
| Levels of dose: none set by the state in 2021 | [Study from the Northern Cape](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC8424719/) | The centre writes its own |

## Leaders, part 5
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Sectra DoseTrack](https://medical.sectra.com/product/sectra-dosetrack/) | Takes the dose from each machine by itself, warns, compares with levels of the country | **Far ahead: nobody types.** Ours reads the dose from a file, or somebody types it |
| [Sectra in Pretoria](https://medical.sectra.com/?p=42643), [medavis in Polokwane](https://www.medavis.com/wp-content/uploads/Success_Story_ZA_Polokwane_web.pdf) | Whole programs for X-ray departments, in use here | **Far ahead: archive, viewer, reports.** Ours sits in the same file as the visit, the tests and the notes |
| [Worklist to the machine](https://siim.org/otpedia/modality-worklist-dmwl/), a standard | Nobody types a name at the machine | **We do not have it** |

**Our score, own judgement, minimum 9:** questions with a stop and a doctor who decides 9, right person and right side 9, register that fills itself 9, list per machine 9, look 9. **Below our minimum:** machines that are connected **0**, dose without typing **3** (only from a file), archive for big pictures **1**, read by a radiographer **0**, in the care app **0**.

## What we need from others, for part 5
**A radiographer for two hours**, to read the questions and go through one day. One X-ray machine to try, with its service company. A decision with sprint 14: which licensed viewer and archive. A medical physicist for levels of dose.

## Sprint 13 as a whole
All five parts are built. **"Finished when: one week without a serious fault" is not reached and cannot be: nothing is live.** The demo in the plan (10 centres and 3 branches on the live system) is not possible yet. What is ready: the doors that nobody opens alone, training, repairs that people hear about, invoices for vendors, the trial order, people on call, cells, and imaging. What is missing comes from outside: hosting, SMS, pilot centre, lawyer, accountant, security test, two people on call.
