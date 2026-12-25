# Sprint 6: Doctor and sharing

Started 25 December 2026. Four parts, each its own pull request.

**Aim.** The doctor writes, signs and sees shared history.

| Part | What | State |
|---|---|---|
| 1 | Share the passport with consent: a request, a code, what and how long, who looked, stop | **Done** |
| 2 | Doctor's page and note: the story on one page, note, sign and correct | **Done** |
| 3 | Buy equipment: compare, the owner approves, the vendor is paid directly | **Done** |
| 4 | Safety centre: who opened what, incidents, licences, call back a batch, backup and restore test | Done |

**Finished when** nothing opens without consent, and the restore test works. **A health lawyer has to confirm the rule for the photo and for emergencies.**

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| How does a doctor get in | The patient makes a code of 8 numbers in the app and tells it to the doctor. It works once, for 15 minutes, and only when the birth date in the file fits | A list of doctors to tick: a tap by mistake opens everything |
| A centre asks first | Possible when the patient has connected this centre. The patient chooses, and gets the same code | A yes in the app without a code: somebody with the phone could say yes from anywhere |
| The patient has not connected the centre | The page tells the doctor to ask in person. We do not write to the phone in the file: that would tell a stranger where somebody is a patient | A message to that phone |
| Reasons | Four fixed ones | Free text: a doctor could write an illness, and it would stand on a phone |
| Photo | A person compares the photo of the ID with the face, and says so. No picture is taken | Face recognition by machine: a contract, a cost, and a hard legal question |
| Who sees it at the centre | The people who give care there. Not the desk. Each look has a name | Only one doctor: the nurse asks everything again |
| What is shared | The patient ticks: medicines and allergies, visits, measured, treatment, papers. And can leave out a centre | All or nothing |
| Something was left out | The page always says "this may not be all", also when nothing was left out | Tell the doctor what is hidden: then it is not private |
| How long | 1 hour, 1 day, 7 days or 30 days | Without an end |
| Copy into the file | No. When the time is over, the centre sees nothing any more. The doctor writes what counts into the own note | A copy: stop would mean nothing |
| Children from 12 and other adults | A share holds only what this account sees itself: own words, never what a centre wrote. For an adult you say that you asked | |
| Emergency without a yes | Not built. Off until a lawyer has confirmed the rule | |

## Part 1
**Patient (website and app):** "Share with a doctor" in the passport. Choose what, from which centres and for how long. The code in large numbers. Who can read it now, who looked, stop, and what was before. A centre that asks stands on the first page too.

**Centre (website and care app):** "Health passport" on the file, only for people who give care. Type the code and say how you know the person, or ask the patient. Then allergies first, medicines, values over time from all centres, the story, papers.

**How it stays separate.** The page of the doctor stands outside the centre. It goes in, checks the role and the yes, writes the look down, and comes out. Only then the story is put together, centre by centre. No centre gets near the tables of another one (`app/Sharing/SharedPassport.php`).

**Rules that end a share by themselves:** the time is over, the patient stops it, a new code for the same centre, the birth date or relation of the person changes, the phone number gets a new owner, two files are put together. A child who turns 12 while a share is open: what centres wrote is gone from the page that day.

**Database:** passport_shares (nothing about health in it, the code only as a fingerprint), passport_looks (only added to). Both are in the download under Privacy.

**API v1, added:** `/me/share`, `/centres/{centre}/patients/{patient}/passport` with `/ask`, `/open` and `/papers/{id}`. `asked` at `/me/people` and `/me/passport`.

**Also repaired:** tick boxes in the patient app did not tell a screen reader if they were ticked, also under Privacy. Long words on a choice ran off the edge of a phone.

**Limits:** the patient needs the app or the website, so a person without a phone cannot share. Only centres on this platform. A code from one cell does not work in another one. Notes of doctors come with part 2. Several looks within ten minutes are one line. Emergency access is not built.

**Not proven:** no doctor and no patient has used it. A screen can be photographed: nobody can stop that. A lawyer has not read the rule for children, for other adults, and that a doctor keeps no copy.

## Leaders, part 1
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Epic, Share Everywhere | [A code that the patient makes, up to 60 minutes, with the birth date. Closed when the doctor signs out](https://shareeverywhere.epic.com/FAQ) | They reach any doctor with a browser, also outside Epic. Ours needs a centre on our platform, but the patient chooses parts, centres and time |
| ABDM, India | [Requests that the patient changes, grants, refuses and takes back](https://kiranma72.github.io/abdm-docs/5-building-a-phr-app/managing-consents/index.html) | A whole country, many products. Our model in small |
| myGC (GoodX) | [Documents shared with a practitioner of your choice](https://learning.goodx.co.za/mod/page/view.php?id=4995) | They share single documents. Ours is one story from several centres, with an end and a list of looks |

**Our score, own judgement, minimum 9:** consent and control 9, who looked and stop 9, reading for the doctor 9, look 9. Reach **5, below our minimum**: only our own centres. People without a phone **2**. Emergency **0**: waits for a lawyer.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Shape of a note | Six parts in simple words: why the person came, what the person tells, what I found, what I think it is, what we do, for the patient. All can stay empty except one | One large field: nobody finds anything again |
| When does it count | When it is signed, with name and time. Before that only the writer sees it. It is kept while typing | A button to save: forgotten once is enough |
| A mistake in a signed note | A new version with a reason. The old one stays and can be read. Only the writer can do it, others write an own note | Change the note: not allowed by the guidelines of the HPCSA |
| Written on a later day | Possible, with a reason that stands next to it | Put back the date without a word |
| Who reads notes | People who give care. Not the desk, not an owner or manager without a care role, not a community health worker, not HQ | Everybody in the centre |
| Private note | Only the writer reads it, others see that it exists. A counsellor starts with this | Hide that it exists: then a colleague asks nobody |
| What the patient reads | The part "for the patient" always. All of it only when the writer opens it, and can close it again. Under 12 years also the parent, from 12 not | Everything at once: a word about cancer read alone at night |
| Diagnosis codes (ICD-10) | Not in yet, plain words. WHO gives licences for use in software that is sold. **We need one, or a written answer, before sprint 14 (claims)** | Load the table of the Department of Health: free to download does not mean free to sell |
| The computer and the diagnosis | It never suggests one. AI drafts come in sprint 8, and a doctor signs | |
| Copy the last note | Not offered: old findings get copied as new ones | |

## Part 2
**Doctor and care team (website and care app):** "Story and notes" on the file. Everything about the care of one patient on one page: allergies or that they are not known, who cannot wait, values far outside, next visit, what the patient wrote, values over time, and the story with a search and filters. The passport of other centres stands in the same story while the patient shares it, with the name of the other centre.

**Note:** kept while typing, the values of today with one tap, sign, correct, private, written later, let the patient read it. "Notes that are not signed" on the first page.

**Patient (website and app):** notes in the passport, as far as the writer lets them. "Notes of doctors that you can read" is a new tick when sharing. Notes are in the download.

**Database:** notes and note_openings (only added to, the database refuses a change), note_drafts. All per centre, protected, words locked. The log says that there is a note, never what stands in it.

**API v1, added:** `/patients/{id}/story`, `/note/draft`, `/notes`, `/notes/{id}/correct`, `/notes/{id}/open`. `can.notes` and `drafts` at home of a centre. A line of the kind `note` in the passport.

**Limits:** laboratory results do not come in yet (sprint 10), and the page says so. Correcting and "written later" are on the website only. No pictures, drawings or files in a note, no templates of the centre, no letters or sick notes, no second signature by a senior doctor (sprint 8). When two screens are open, the last typed draft counts. A private note of somebody who left the centre cannot be read by anybody: this needs a rule. The desk sees in the log that a note was signed.

**Not proven:** no doctor has written a real note. We have not measured how long it takes. A lawyer has not read the rule for private notes.

**Found by the full browser run and repaired:** pages that load themselves (queue, bill, visit) could swallow the next message on the screen, and they kept the lock after 30 quiet minutes from ever starting. Now such a reload keeps nothing in the session (`QuietReload`). For the desk this means: a queue page that nobody touches for 30 minutes asks for the second step again.

## Leaders, part 2
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Healthbridge Clinical, South Africa | [Summary with allergies and chronic conditions, time line of visits](https://healthbridge.co.za/healthbridge-clinical/), [results of three large laboratories in one place](https://healthbridge.co.za/healthbridge-clinical-go/), notes from speech | Ahead of us: laboratory results and speech. We show the story of other centres in the same page, with a yes |
| GoodX, South Africa | [One time line with pathology, notes, recordings and operations](https://learning.goodx.co.za/mod/book/tool/print/index.php?id=8072) | Ahead of us in what is connected |
| Elation Health, USA | [Signed notes are amended, with a trail of the changes](https://help.elationhealth.com/s/article/Visit-Note-Documentation-Guide-Amending-signed-Visit-Notes) | The same idea. Ours always asks for a reason |

Rules read on 25 December 2026: [HPCSA on patient records](https://www.hpcsa-blogs.co.za/patient-records-hpcsa-ethical-principles-and-professional-conduct/), [draft of booklet 9 from 2022](https://www.hpcsa-blogs.co.za/wp-content/uploads/2022/11/Booklet-9-Keeping-of-Patient-Records_Review-Draft_-FINAL_Sept-2022.pdf), [WHO on licences](https://webarchive.library.unt.edu/web/20161225013120/http://www.who.int/about/copyright/en).

**Our score, own judgement, minimum 9:** story on one page 9, sign and correct 9, privacy of notes 9, look 9. Speed of writing **6, below our minimum**: no speech and no templates. Results **2**: no laboratory yet. Diagnosis codes **0**: licence.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Who may buy | Everybody who sees the store can fill a basket and ask. The owner says yes. The practice manager may say yes up to a limit that the owner sets, at first R0 | Only the owner orders: then the owner does the shopping |
| One basket, three vendors | One request, and after the yes one order per vendor, each with its own payment | One order: nobody could pay it, because we never hold money |
| The price changes while a request waits | The page shows the new price next to the old one, and the yes counts only for the total on the screen | Buy at the old price: the vendor never agreed to it |
| Paying | The vendor chooses what it takes: bank transfer before sending, on delivery, or later within a number of days. Straight into its account. The centre says "paid", the vendor says "the money is here" | A payment service for vendors: later, the same way as for centres |
| The account of a vendor changes | Another admin says yes and 24 hours pass, alone 72 hours. For 30 days the order warns: call before you pay | At once: the most common fraud with invoices |
| The vendor does not answer | Each vendor promises 1, 2 or 3 working days. Until the vendor says yes, the centre can cancel free at any time | Wait |
| The vendor is late, or gives a later day than the store said | The centre can cancel free | |
| Sending back | Unopened within the days that stood in the store at the order. Broken, wrong, missing: the vendor pays the way. Faulty: during the guarantee, at least 6 months. **A lawyer must check this** | |
| No agreement | After 3 working days, or after a no, the centre can ask HQ. HQ reads both sides and decides with a reason. HQ cannot take or refund money, it can close the shop | HQ refunds: then we would be a bank |
| What the vendor learns | Nothing before the yes. Then the name of the centre, the address, one contact, the goods. Never who asked or why | |
| What HQ learns | Numbers. One order only when a centre asks for help with it | HQ reads all orders |
| "Search by need" | Short lists such as "A new consulting room", with the best match for each line. Marked as a start, not as a medical list | A computer that decides what a clinic needs |
| Compare | Up to three products next to each other, with the price of one piece when a box is sold | |

## Part 3
**Centre (website and care app):** lists for a job, compare up to three, basket, ask or buy, yes or no with a reason, orders with what waits, what is to pay and what was bought per month. Only on the website: paying, sending back, the limit of the practice manager.

**Vendor (website):** orders with what is to do, yes with a day or no with a reason, batch and driver, "the money is there", goods that come back. New menu "Getting paid": account, ways to pay, days to answer. Without a way to pay nobody can buy from this vendor.

**HQ:** how many orders, which vendors are slow, and the orders where a centre asked for a decision. Opening one is written down. HQ does not get the address or the contact of the centre. Nobody decides about a company they work for.

**How it stays separate.** Basket, request, reason and limit are tables of the centre, protected like all others. An order has two sides, so row security of a centre cannot guard it: it carries `for_centre_id` and is only read through `Order::ofCentre()` or `Order::ofVendor()`. Tests try it from a foreign centre, a foreign vendor and HQ.

**Database:** basket_lines, buy_requests, buy_settings (per centre, protected). orders, order_lines, order_returns, order_events (only added to), vendor_accounts.

**API v1, added:** `/store/basket`, `/store/requests/{id}` with `/yes` and `/no`, `/store/orders`, `/store/orders/{id}` with `/received` and `/cancel`.

**Scheduler:** `orders:watch`, each hour from 8 to 18. Late answer, late delivery, late solution: each is told once.

**Messages:** what a message about an order can say is a fixed list (`App\Buying\News`). No free words go out.

**Also repaired:** a message of HQ that was written while a centre was open (a centre asks for the health passport, since part 1) would have waited for ever once a real service is connected. It never happened to a person: no service is connected yet.

**Limits:** no online payment to a vendor, only bank transfer or payment on delivery. The centre writes down that it paid, we do not see the bank. We make no invoice for the vendor, it can only write its number. Public holidays are not known, so a promise can end on one. No photos when something is broken. No own prices for one centre, no standing orders, no quotes, no parts of an order. Goods do not go into a stock list by themselves (sprint 9). **Calling back a batch (rule 10) is not built:** the batch is stored for it. Lists for a job were written by us, not by a clinic. HQ makes no invoice for a vendor package yet.

**Not proven:** no centre has bought and no vendor has sold anything here. A lawyer has not read rules 5 to 8, the days for faults, and what it means that HQ decides.

## Leaders, part 3
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Amazon Business | [Rules for who approves, by amount or kind](https://business.amazon.com/en/solutions/compliance-management/approvals), [up to six levels](https://business.amazon.com/en/blog/creating-purchasing-approval-workflows). [After a yes the purchase has to be made within 7 days, and prices can change](https://business.amazon.ca/en/discover-more/events/training-videos/approving-requests) | Far ahead in rules and products. Ours has one level and one limit, but the yes is the order, for exactly the total on the screen |
| McKesson SupplyManager, USA | [Carts that need a yes, saved carts, planned orders, returns online](https://mms.mckesson.com/content/our-services-solutions/inventory-management/mckesson-supplymanager/) | Ahead: planned orders and stock. They are one seller, ours are many |
| ModMed Procure, USA | [Compare prices and stock of several suppliers inside the system of the practice](https://modmed.com/procure) | The same idea. They have own prices per practice, we do not. We show licences next to the price |
| eBay | [A seller can cancel when it is not paid after 4 days or sold out](https://www.ebay.co.uk/help/policies/member-behaviour-policies/order-cancellation-policy?id=5298) | Ours gives the buyer the free way out when the vendor is late |

**Our score, own judgement, minimum 9:** asking and the yes 9, following an order 9, protection of the bank account 9, compare 9, look 9. Whole store **6, below our minimum** (it was 4): no online payment, no own prices, no standing orders. Sending back **7**: no photos, and no lawyer has read it. Calling back a batch **1**.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Unusual looks | Each night the log is read: a file of a colleague or the own file, the same last name, no visit or other reason near that day, many files on one day. It is a question, not an accusation: the page says "ask first" | A computer that locks somebody out: then care stops for a wrong guess |
| Who checks a look | Owner, practice manager, quality lead. Not the own one, when somebody else can do it | Everybody sees it: a public pillory |
| Reporting an incident | Everybody who works there, also without a name. Then nothing about the person is kept, and nobody can ask back | Only with a name: small things are never told |
| How bad | Five simple answers, turned into the four levels (SAC) of the national guideline. The lead can correct it | The reporter has to know the codes |
| A privacy breach | Always all steps, also when it looks small: the Information Regulator says every one has to be reported, through its portal. We do not send anything to the Regulator or to patients, a person does. **A lawyer must check the steps** | Ask "is it serious enough?" That question does not exist in this law |
| HQ has a breach | HQ is the operator and must tell each centre at once. It can do that here, and the centre gets the steps | An email that nobody reads |
| Licences of people and of the centre | Reminders 60, 30 and 7 days before, and a red line after. **Nobody is locked out:** a person decides | Close the account of a doctor on the day: dangerous for patients |
| Calling back a batch | The vendor or HQ starts it. Every centre that bought it gets a message and must answer how many it put aside. An order without a batch number counts as "maybe". Nobody can send that batch any more | |
| Who got the batch | The centre sees its patients whose treatment names this batch. The vendor and HQ never see them | |
| Backup | Each night, the whole database, locked with a public key. The server cannot open its own backups. No delete button: the storage keeps them | The key next to the backup: a thief gets both |
| Restore test | It really restores into an empty database, compares every table with the count at the time of the backup, checks the rule between centres, and opens a locked name | "The backup file is there": this proves nothing |

## Part 4
**Everybody in a centre (website and care app):** the menu "Safety" with one big button "Report something". What was it about, how bad, what happened. With or without a name. Notices from vendors and HQ, and what happened with the own reports.

**Owner, practice manager, quality lead (website):** incidents with the worst first, steps with a last day, "what was done" that can only be added to, closing only when all steps are done and with one sentence about what changed. Looks to ask about. Registrations and licences. Charts: per month without and with harm, and what it was about. After a privacy breach also a letter to the people, to copy. We do not send it.

**Vendor (website):** Products, "Call back": one batch or all. It sees how many centres have read and answered, never a name of a patient.

**HQ (website):** page Safety: does the backup work, when was it put back, notices with the centres that must be called, and who of HQ opened what. HQ can call back a product when the vendor does not.

**How the looks are found.** `safety:watch` reads the log of yesterday, each morning. It asks about: a colleague or the own file, the same last name, no visit, bill, booking or other reason near that day, very many files on one day. Each is a question and never a verdict. The rules stand in `App\Safety\LookRules` with tests.

**Database:** look_flags, incidents, incident_steps, incident_lines, work_papers (per centre, protected). safety_notices, notice_centres (two sides, `for_centre_id`), backups, restore_tests.

**API v1, added:** `/centres/{centre}/safety`, `/safety/report`, `/safety/notices/{notice}`.

**Scheduler:** `backup:make` at 01:30, `safety:watch` at 08:30.

**Found and repaired while testing:** the list of HQ to choose centres stopped at 1,500, now it searches all. Telling very many centres would have kept the page waiting, now the messages go out in the background. The own report of an owner was not shown in the app.

**Limits:** no photo with a report. A report in the app is about today and not about one patient, the website can do both. The answers of a centre are not checked. The dates of registrations are typed, nobody asks the HPCSA. A neighbour with another last name is not found. HQ does not see incidents of centres, only that an answer to a notice is missing. A patient cannot report something yet. Backup: see `docs/safety/backup.md`.

**Not proven:** no real team has used it. A lawyer has not read the steps after a breach and the letter. The times for steps are our choice, only the 24 hours and 60 working days for the worst level come from the national guideline. The restore was measured with made-up data.

## Leaders, part 4
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Imprivata Patient Privacy Intelligence (was FairWarning), with Epic | [Watches files of colleagues, family, well-known people and neighbours](https://www.med.unc.edu/patientprivacy/wp-content/uploads/sites/524/2018/09/EPIC_Access_Monitoring.pdf). [The manager gets a message](https://health.uconn.edu/healthcare-compliance-privacy/wp-content/uploads/sites/253/2020/10/FairWarning-FAQ-for-Managers.pdf) | Ahead: it also knows neighbours and well-known people. It is an extra product for hospitals. Ours is in the package, for a practice of three people too, and tells the lead to ask first |
| RLDatix | [Incidents, near misses and unsafe conditions in one place, anonymous too, with an app and automatic forwarding](https://rldatix.com/en-mea/solution/event-reporting/) | Ahead: speaking a report, and years of use. Ours is shorter: three questions, and the steps come by themselves |
| National guideline of South Africa | [Four levels, the worst reported within 24 hours and closed within 60 working days](https://www.idealhealthfacility.org.za/App/Document/Download/260) | We use its levels and these two times |
| Information Regulator | [Every breach is reported, on its portal](https://inforegulator.org.za/wp-content/uploads/2025/08/Fact-Sheet-on-security-compromises-2.pdf) | The steps after a breach follow its fact sheet of August 2025 |

**Our score, own judgement, minimum 9:** reporting 9, steps after an incident 9, call back a batch 9 (it was 1), licences 9, look 9, restore test 9. Unusual looks **8, below our minimum**: no neighbours, no well-known people, and nobody has tried it with a real team. Backup as a whole **7, below our minimum**: up to 24 hours can be lost, and storage that cannot be deleted needs the hosting account.
