# Sprint 9: Doctors together, stock and reports

Started 25 December 2026. Four parts, each its own pull request.

**Aim.** Doctors help each other without WhatsApp, nothing runs out or gets too old, and an owner sees what goes on without seeing who.

| Part | What | State |
|---|---|---|
| 1 | Ask another doctor: own team, elsewhere, or without the name. Advice in the record. An interpreter joins an online visit (roles 20, 64) | **Done, not yet used by real doctors** |
| 2 | Stock and dispensary: batches and end dates, controlled medicines, pull back a batch (role 18) | **Done. Closed until a pharmacist and a lawyer have answered** |
| 3 | Returns and loan machines, service dates, quotes and vendor staff (roles 56, 60, 62) | **Done, not yet used by a real vendor** |
| 4 | Reports: ready ones, build your own, no names in grouped data (roles 1, 10) | **Done. Closed until a privacy lawyer has read how centres take part** |

**Finished when** reports never show a group smaller than the safe number. **From others:** the rules for dispensing, confirmed by a pharmacist.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Ask somebody in the own team | No extra yes. The colleague opens the file as always, and that is logged. Private notes stay closed | A yes each time: slows down normal care, and the law does not ask for it as we read it |
| Ask a doctor elsewhere, with the name | A yes each time, for this doctor and these facts. Signed on the screen, or said and written down. One more doctor needs one more yes | One yes for all doctors: the patient would not know who reads |
| Who says yes | The patient. Under 12 a parent or guardian | |
| Without the name | No yes needed, because nobody can know who it is. The server refuses names, numbers, e-mail, birth date and the centre in the text. Dates, places, jobs and rare things have to be read again, with a tick. No photos. Age in years, from 90 in one group | Only a rule on paper: people forget it |
| How we know it is a doctor | Who asks looks up the number at the council, or knows the doctor, and says which. The other one needs the link, the own registration number and a code on the phone | A list of checked doctors by HQ: possible later, when there is a way to ask the council by machine |
| What the other doctor sees | A copy of what was ticked, as it was then. Never the file | The live file: then nobody knows later on what the advice was based |
| How long | 7 days, half an hour each time it is opened. Closed at once by "stop" or "finish" | Until somebody thinks of it |
| Who is responsible | Who asks. The screen says so to both. It cannot be finished without saying what is done | |
| The advice | Signed with name, number and time. Lines can only be added, the database refuses changes | A chat where people delete lines |
| Urgent | A message to the other one, red after 1 hour (48 hours if not urgent). On each page: not for an emergency, call | An alarm that promises an answer: we cannot promise it |
| Money between doctors | Not through us | A fee per answer: a contract and a tax question |
| Best doctors, stars, lists of who answers most | None | It would change whom people ask |
| Interpreter | Asked by the care team, comes only after the yes of the patient and an own promise. Only the voice. Either side sends out at once | A link that anybody can pass on |
| A child as interpreter | Never | |

## Part 1
**Doctor, nurse and clinical associate (website), Ask others:** what waits for me, what I asked, how long an answer takes, how often advice is used, who is asked. From the story of a patient: "Ask a doctor".

**Doctor elsewhere (website, no account):** link, own number, code. Reads the question and what was ticked, asks back, signs the advice, prints it for the own records.

**Patient:** the passport shows that a doctor was asked, who, and when. In an online visit: "May Lindiwe translate for you?", yes, no, and send out.

**Care app:** what waits, answer, and ask the own team. **Patient app:** the question about the interpreter.

**Switches `talks` and `interpreter`.** HQ can turn them on only after ticking that a health lawyer has answered in writing. Off: no page and no link opens. What was advised before still stands in the file.

**Database, only added:** talks, talk_guests, talk_lines (nobody can change a line), talk_links, interpreters, interpreter_links. **API v1, added:** `/talks...`, `/patients/{patient}/ask`, `/visits/{visit}/online/interpreter`. **Scheduler:** `talks:forget`, each night: phone numbers of outsiders after 90 days, and old links. Names, numbers of the council and the advice stay with the record.

**Messages say nothing about health:** only that somebody asks, and a link.

**Found and repaired while testing:** with a real LiveKit server the interpreter did not hear the patient when the patient also sent a picture, and the picture went to the interpreter too. Now the service itself keeps pictures back from an interpreter; the television in a waiting room, which asks all the time, could have shut the call links of everybody in the same building, because all pages shared one counter per address; an interpreter who was sent out still saw "Connected"; the hint "tick the box" got lost because the page of a call always loads afresh; two questions about one patient had the same name for a screen reader.

**Limits:** a third doctor cannot join a call, only an interpreter. The app asks only the own team, for a doctor elsewhere use the website. Photos on the website only. The words are checked in English, with a few in Afrikaans. **No rule finds every story that only one person in a town has: a person has to read it.** The number at the council is not checked by us. If two people share the phone, the code reaches both. An interpreter who comes to the centre in person is not written down here. Messages carry the name of the centre.

**Not proven:** no doctor and no interpreter has used it. Three people in one call were tried with three browsers on one computer, also through a real LiveKit server, not on mobile networks. The numbers in the previews are invented.

**Demo:** `demo:centre … --talks`, with `--call=...` also the interpreter.

## The law, for part 1
Read on 25 December 2026. **A health lawyer has to check our reading, above all: no extra yes in the own team, questions without a name, and the promise of the interpreter.**

| Rule | Where | What we did |
|---|---|---|
| Information about a patient is confidential. It goes to others with written consent, or by a law or a court | [National Health Act, section 14](https://www.acts.co.za/national-health/14__confidentiality) | A yes, signed or written down, with name and time. **Is "said and written down" enough? Open** |
| Who works in the centre may use it for a lawful purpose, within the own duties, and in the interest of the patient | [Section 15](https://www.acts.co.za/national-health/15__access_to_health_records) | Own team without an extra yes, every opening logged |
| Online care: who treats stays responsible and keeps the records. Who advises keeps own records of the advice and of what was received | [HPCSA booklet 10, December 2021, 5.3](https://foh.fra1.digitaloceanspaces.com/activity/14666/article/RnMy1UigBepNcPjogLRmHxE8VCYh47hOUueRcZq9.pdf) | Said to both on the screen. The other doctor can print all of it |
| Consent also covers who else is there, and sharing | The same, 5.7 | The patient is asked first, and the interpreter comes after that |
| Doctors abroad need a registration there and here | The same, 5.1 | The number is asked in the form of the HPCSA |

## Leaders, part 1
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Vula Mobile, South Africa | [Chat and referral to specialists, more than 32,000 health workers](https://www.drkfoundation.org/?p=18660) | **Far ahead: specialists on call are already there.** We have the way, not the people |
| Siilo, now Doctolib Connect | [Checks registration numbers, blurs photos, deletes messages after 30 days](https://connect.doctolib.com/fr/actualites/how-siilo-protects-your-data) | Ahead: number checked, photos blurred. We keep the advice in the record of the patient |
| Studies | Vula: [some did not dare to rely on it for quick advice](https://pmc.ncbi.nlm.nih.gov/articles/PMC9082220). Interpreters: [few trained ones, also children translate](https://spilplus.journals.ac.za/pub/article/view/214/549) | Why we say "call" in an emergency, and never take a child |

What we did not find on these pages: a check of the words before a question goes out without a name, a yes that is kept with the question, and the answer to "what did you do with the advice".

**Our score, own judgement, minimum 9:** asking and answering 9, yes of the patient 9, without the name 9 for what a rule can find, advice in the record 9, closing the door 9, look 9. **Below our minimum:** knowing that it is a doctor **7** (the number is not checked by machine), specialists who answer **2** (nobody is there yet), interpreter **7** (never tried on real phones, and no list of interpreters), more than two people in a call **5** (only an interpreter, only the voice).

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Where do names of medicines come from | The centre types what stands on its boxes, once. No list from us: we have no licence for one | A licensed list later, under Settings |
| What is counted | Batch, end date, place, number. A medicine cannot come in without batch and end date | Only a number per product: then nobody is found when a batch is pulled back |
| What goes out first | The batch that ends first, chosen by the computer when medicine is prepared. In a treatment the nurse says which box is in the hand | Always the computer: it would write down a box that nobody touched |
| Ended or pulled back | Cannot be given, used or put on the shelf. Checked again at the moment of handing out | A warning that people tap away |
| A mistake | Gets a line of its own. The database refuses to change or delete a line | Correct the old line: then the book proves nothing |
| Two people at the same time | One change after the other in a centre. So the balance always fits | Two balances that both think they are right |
| Counting | The page does not show what should be there. A difference needs a reason | Show it: people type what they read |
| Giving out medicine | One prepares, somebody looks again and hands it out. **Not controlled: may be the same person. Controlled: somebody else, or a reason in the book when nobody else works there** | Always two people: impossible for a doctor who works alone |
| Who hands out | Only with an own licence to dispense, or a number at the Pharmacy Council, that has not ended. It stands under Safety | Anybody with the role: against the law as we read it |
| Another name, same medicine | Strength, unit and schedule must fit, or it stops. For another name a person ticks that the active ingredient is the same | The computer decides: we have no list for that |
| Pharmacies outside | See at once what we gave, because both use the same line of the prescription | Two lists: medicine given twice |
| Controlled medicines | Own book with balance, words and figures, two names, quarter days, a page to print and sign each month | Only the normal list |
| Which of schedule 5 | The centre says so. Schedule 6 always | A list from us: we may be wrong |
| Pull back a batch | Closed at once, for good. Then the list of who got it, one tap for the messages, then calls | Messages without a person: a typing mistake would frighten hundreds |
| Call-back by a vendor of our store | Closes the batch by itself if the item is linked to the product | Wait until somebody reads the notice |
| The message to patients | "Please call us today". No medicine, no reason | More words: a phone on the kitchen table tells the family |
| Who sees names | People who give care or medicine. An owner who does not, sees numbers | |
| The bill | **Not made by itself** | Later, with price and fee, see limits |

## Part 2
**Shelf (website):** what waits, too little with a way to the store, ends soon, when batches end, where goods went, all items with search.

**Goods in:** scan or type, or tap what arrived from our store. **Count. Move. Throw away** with a reason, for controlled ones also who was there.

**Give out medicine:** open prescriptions, prepare, look again, hand out, label. **Book for controlled medicines.** **Pull back a batch.** **Treatment:** take what you use from the shelf.

**Care app:** hand out after a second look, second name, is it here, and calling patients after a pull-back.

**Switch `shelf`.** HQ can turn it on only after ticking that a pharmacist and a lawyer have answered. Off: pages closed, lines stay, treatments are written by hand as before. A small practice without medicines can use it only for supplies.

**Database, only added:** shelf_items, shelf_places, shelf_stock, shelf_moves and shelf_names (nobody can change a line), shelf_gives, shelf_pulls, shelf_pull_people, shelf_skips. **API v1, added:** `/shelf...`. **Message, added:** `batch_pulled`. **Paper, added:** own licence to dispense.

**Limits:** no price and no dispensing fee, so the desk still writes the bill by hand. The app has no goods in, no count and no camera for the shelf yet; on the website a scanner works like a keyboard. No machine reads labels, so a wrong box in the hand is found only by the second look. Medicine given out at a prescription that is not from this centre is not possible. Returns by patients are not taken onto the shelf. Quarter reports to the authority are not made. "Message sent" means that it left us, not that somebody read it: that is why each person stays on the list until somebody has spoken with them. Batches that were typed by hand before are found only by their number.

**Not proven:** no pharmacist, no dispensing doctor and no patient has used it. The label was not printed on a label printer. The numbers in the previews are invented.

**Demo:** `demo:centre … --scripts --shelf`. Batch B200 of the bandage was used for four patients.

## The law, for part 2
Read on 25 December 2026. **A pharmacist and a lawyer have to check our reading before anybody uses it for real patients.**

| Rule | Where | What we did |
|---|---|---|
| Doctors, dentists, nurses and others need an own licence to dispense | [Medicines Act, section 22C](https://www.acts.co.za/medicines-/22c__licensing), [Department of Health](https://www.health.gov.za/?p=18533) | Without it nobody can tap "Hand it out" |
| With that licence: a record for 5 years, a label, only on a prescription, ended medicine apart, follow every recall | [General Regulations 2017, regulation 22](https://www.gov.za/sites/default/files/gcis_document/201708/41064gon859.pdf) | Record, label and recall are built. The marked place for ended medicine is up to the centre |
| Label: medicine, patient, how to use, name and address of the seller, date, reference number | The same, regulation 10 | All on the label, and nobody can leave one out |
| Record of schedules 1 to 6, also electronic, five years after the last entry | The same, regulation 35 | Lines are never deleted |
| Book for schedule 6 and some of schedule 5: balance on the last day of each quarter, in words and figures, printed and signed each month if electronic | [Regulation 36](https://www.acts.co.za/medicines-and-related-substances-control-act-1965/n859_36__register_for_specifie.php) | Built. **May it take the place of the paper book? Open** |
| Schedule 5 and 6 are destroyed only with an inspector, a pharmacist or somebody with permission | The same regulations, 44 | Without a name and position it cannot be written off |
| A recall letter asks to stop, and to send the goods back at once | [SAHPRA, recalls, January 2024](https://www.sahpra.org.za/wp-content/uploads/2024/02/SAHPGL-INSP-RC-05_v3-Guidelines-for-Medicine-Recalls_Withdrawals-and-Rapid-Alerts-Final-version1.pdf) | Closed at once. We found no rule there that a doctor must tell each patient. We do it anyway |
| Highest dispensing fee, and an invoice with price and fee apart. A new draft for 2027 is out | [Government Gazette, 27 November 2026](https://www.gov.za/sites/default/files/gcis_document/202611/55793gon8217.pdf) | **Not built.** The desk has to do it by hand |

## Leaders, part 2
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| GoodX, South Africa | [Stock, suppliers and bills in one program](https://goodx.co.za/?p=472) | **Ahead: stock is tied to supplier accounts and money**, and many years of practice |
| Pabau | [Takes stock off when a treatment is done, warns when it runs low](https://pabau.com/blog/healthcare-inventory-management/) | Ahead: cost per treatment |
| GHX, hospitals in the United Kingdom | [Batches, recalls, an app for the shelf](https://www.ghx.com/en/inventory-management-nhs/) | Ahead: scanning by phone, many buildings |

What we did not find on these pages: patients who are told after a recall and stay on a list until somebody has spoken with them, and a pharmacy outside that sees at once what the practice gave.

**Our score, own judgement, minimum 9:** batches and end dates 9, pull back a batch 9, one list with pharmacies 9, counting 9, look 9. **Below our minimum:** book for controlled medicines **8** (no pharmacist has read it), giving out medicine **8** (no machine checks the box in the hand), goods in by phone **4**, price, fee and bill **2**.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Who can stop a machine | Everybody who gives care, at once, with two taps | Only the manager: then a broken machine is used until Monday |
| Who lets it work again | Owner, manager, stock or quality lead, with a reason. After a technician said "not safe", or with X-rays, only a new visit that is written down | A tick for everybody |
| The list of machines | Belongs to the centre alone. A certificate of our technician puts a machine on it by itself | The vendor keeps the list: then a centre loses it when it changes the vendor |
| Same serial number twice | Stopped. Another number than expected stops the technician too | A warning that nobody reads |
| Who pays for the repair | The vendor says free or a price with VAT. The centre says yes to exactly that price, with the same limit as for buying. We show the warranty, and if the same vendor repaired it in the last 3 months | A bill after the work |
| Higher price found in the workshop | A new yes. After a no the machine still has to come home | |
| Who owns a loan machine | The vendor. Normal wear is paid by the vendor, wrong use, loss and theft by the centre, never more than the value written there. The terms of that day are saved | A contract on paper for each loan |
| State of a loan machine | Looked at together, state, name, code and always a photo, out and back | Only a signature |
| Patient data and dirt | A machine leaves only when somebody saw that data was deleted and that it is clean. If data cannot be deleted, it stays | |
| X-ray machines | Never lent and never carried away in the app: a moved unit needs forms and a new test | |
| A technician outside our store | The centre writes down who, when and the result | Only our vendors: not honest, most machines come from elsewhere |
| Goods that come back | Agree, fetch with code and state, look, then solve. "Not as the centre said" becomes a no, and the centre can ask HQ | The vendor decides alone |
| Back on the shelf | Only never opened, never cold, and only when we know the batch | |
| Who says that money went back | The person with the bank, never the returns officer | One person does both. In a company of one, the admin does all |
| Quotes | Up to three vendors, nobody hears who else was asked. Never above the store price. Each change is a new version | An auction: pushes prices down and quality too |
| Discount of a sales agent | The admin sets the percent, 10 at first. One product counts, not the sum | |
| A yes to a quote | Makes the order at once, because the vendor promised it already. If no branch has the goods it waits for a yes | |
| What a sales agent sees | Own quotes and free ones. No orders, accounts, repairs or the name of the person who asked | |
| Best and worst technician or agent | No list | |

## Part 3
**Centre:** Machines (what waits, next 12 months, life of each machine, stop, ask, loan, report), Your own price (ask, compare, yes). **Care app:** find a machine and stop it.
**Vendor:** Service (answer, plan, days of the technicians, services that are due, loan machines), Returns, Prices, two new roles in Team. **Delivery app:** repairs and services with the same list of checks, to the workshop, fetch and bring. All of it can be sent later without internet.
**Each morning** `machines:watch` reminds 30 and 7 days before and on the day, one message for many machines. Loans 3 days before and when late, questions without an answer, prices that end.

**Switches:** `machines` and `quotes` for centres, `after-sale` for vendors. Off: new work is closed, what a technician has begun can be finished.
**Database, only added:** centre_machines, machine_lines (nobody can change a line), service_jobs, loan_machines, loans, quotes, quote_lines (nobody can change a line), more columns in order_returns, sales_discount. **API v1, added:** `machines`, `crew/.../service`, `crew/.../errands`, `work` beside `jobs`. **Messages, added:** `work_news`, `machine_due`.

**Limits:** no map and no best route, only the same town one after the other. A quote holds only products of the store, so training or transport has to be inside a price. No service contracts and no spare parts. The vendor sends its credit note itself, we keep only the number. No QR sticker on a machine yet. A paper of a technician outside cannot be attached. The vendor cannot ask for a service date by itself, it calls. A recall does not close a machine by its serial number by itself.

**Not proven:** no vendor, technician or centre has used it. The numbers in the previews are invented.

**Demo:** `demo:shop … --branches=… --crew=… --centre=… --after`.

## The law, for part 3
Read on 26 December 2026. **A lawyer has to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| Unsafe or faulty goods within six months: repair, new one or money, as the consumer says | [Consumer Protection Act, section 56](https://www.saflii.org/za/cases/ZACGSO/2021/1.pdf) | At least 6 months for a fault, the longer guarantee counts |
| Same fault, or a new one, within three months after the repair: new one or money | [Article on section 56](https://webiis08.mondaq.com/southafrica/dodd-frank-consumer-protection-act/1722828/the-blame-game-who-pays-when-products-fail) | Both sides see it. Nobody is forced by the program |
| New parts from a repair: three months | [Ombud, section 57](https://www.saflii.org/za/cases/ZACGSO/2016/14.html) | Not counted for each part |
| The Act does not count for a company with assets or turnover of R2 million or more. Harm by goods is an exception | [SAICA](https://saica.org.za/resources/legislation-and-governance/consumer-protection-act), [Webber Wentzel](https://www.webberwentzel.com/About-us/How-we-make-a-difference/Investing-in-South-Africa/Documents/CHAPTER%2015%20-%20CONSUMER%20PROTECTION.pdf) | **Many centres are above it.** We offer the same rules to all as a promise of the store. A lawyer has to put that into the terms of the vendors |
| An X-ray unit that moves needs new acceptance tests before use | [Department of Health, licence holders](https://www.sahpra.org.za/wp-content/uploads/2019/09/Organisational-requirements-licence-holders-resp-person.pdf) | Not lent, not carried away |
| Tests by an approved inspection body | [Quality tests](https://www.sahpra.org.za/wp-content/uploads/2020/01/DIAGNOSTIC-QC-modified-April-2015-Version-9-2.pdf) | A word of the centre does not open an X-ray machine |
| Goods that come back need a credit note when a tax invoice was given | [SARS, note 56](https://www.sars.gov.za/lapd-intr-in-2012-56-recipient-created-tax-invoices-credit-debit-notes) | Number is asked. The paper comes from the vendor |
| Who holds personal information guards it | [POPIA, section 19](https://cms.law/en/zaf/publication/data-breaches-prevention-is-better-than-cure) | Data is deleted before a machine leaves |

## Leaders, part 3
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| OxMaint | [Holds a device when a test fails, and plans the repair](https://oxmaint.com/industries/healthcare/medical-equipment-calibration-management-software). [Own rules for loaned devices](https://oxmaint.com/industries/healthcare/medical-equipment-maintenance-hospital-equipment-repair) | Ahead: large hospitals, paper as a must, who used the device before |
| TMA, Asset Panda, IBM | [Work orders and device history for own technicians](https://www.tmasystems.com/blog/medical-equipment-maintenance-software-biomed), [photos and signatures](https://www.assetpanda.com/solutions/healthcare/biomedical/) | **Ahead: spare parts, costs, years of practice** |
| Medikabazaar, India | [Over 1,5 million products, prices compared](https://www.medikabazaar.com/about-us) | **Far ahead in goods** |
| MediDepot, United States | [Written prices within 4 working hours](https://www.einpresswire.com/article/897501169/medidepot-launches-request-a-quote-system-to-simplify-medical-equipment-procurement) | Ahead: speed. We allow 2 working days |

What we did not find on these pages: the centre, the vendor and the technician in one line, from "it is broken" to a report signed with a code, with a loan machine in between.

**Our score, own judgement, minimum 9:** stopping an unsafe machine 9, repair from question to signed report 9, loan machine 9, comparing prices 9, who sees what 9, look 9. **Below our minimum:** returns **8** (no real vendor), service dates **8** (no contracts, no QR sticker), day of a technician **5** (no map), spare parts and cost of a machine **0**.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| The safe number | **10 patients.** Health data leaks through small groups, and small centres are our main customers. The numbers in use elsewhere go from 3 to 11 and more | 5 as in England: more numbers for small centres, more risk. 11 as in the United States: nearly the same |
| Counted in | Patients, not visits. One patient who came twelve times is one patient | |
| The rest next to a hidden group | One more group is hidden, until the hidden ones together are 10 patients | Rounding alone: simpler, but the rest can be guessed |
| A filter | Whom it leaves out must be nobody or 10 patients too. Two filters at most | No filters: safe, and of little use |
| Days | Whole weeks and months. "This month so far" only for questions that are not about who the patients are | Free dates: two answers one day apart show that day |
| Rounding | People and visits to 5, money to R100. The exact money stands under Income, the exact visits in the Diary | Exact numbers |
| Build your own | Fixed blocks: what, by what, which days, only some | Free questions or a program for reports: nobody can promise then that no name comes out |
| Reasons of visits | By service, not by illness. We have no licence for diagnosis codes yet | Words of the patient: they are health data and hold names |
| Saved reports | Only the question. Each person gets an answer for the own role | The answer: it would be old, and open for people who may not see it |
| Message "it is ready" | A link and how many. No number, no name of a report | The report by e-mail: health data in a mailbox |
| HQ | Only centres whose owner said yes. Whole months, 5 centres or more, none more than half. The numbers of single centres are deleted on the third of the next month | HQ sees all centres: it works for the centres, and has no right to it by itself |
| Sums each night for a centre | **No.** Counting live took less than 1.5 seconds with 22 000 patients. Sums would be a second truth | When a centre gets much larger |
| Care app | Nothing. Reports are for owner, manager, finance and quality lead at a desk, and the website works on a phone | |

## Part 4
**Centre, Reports** (owner, practice manager, finance, quality lead): four numbers of the last month, twelve ready questions, saved reports, visits by day of the week, and how all centres do.
**A report:** one number, compared with the same days before, a chart with its table, one sentence that says what is counted. Change it with four choices, save it, share it by role, get a message each Monday or month, print it, take it as a file.
**What can be counted:** visits, patients seen, new patients, did not come (number and share), waiting time, time in the room, billed, received, messages, thrown away, machines stopped.
**By:** day, week, month, day of the week, time of day, how they came, service, age, sex, who pays, person of the team, how it was paid.
**HQ, Trends** (super admin, data analyst): visits, did not come, waiting time, by month, age and day. No way into a centre.

**Switch `reports`.** Off: pages closed, no messages, saved reports stay.
**Database, only added:** centre_reports, hq_sums (lies there for one month), hq_trends (nobody can change a line), two columns in centres. **Message, added:** `report_ready`. **Scheduler:** `reports:watch` 06:40. **API v1:** nothing.

**Limits:** a centre with few patients sees "too few" often, above all for new patients per month. The day of birth is locked, so ages are counted in the program and not in the database. No branches yet, no comparison of doctors, no pie of illnesses, no own formulas. A visit that is changed after the month was added up does not change the trends of HQ. HQ has no split by country or kind of centre. The words are only in English. Money of HQ is under Invoices, not here.

**Not proven:** no centre has used it. No outside expert for statistics has tried to break it. The numbers in the previews are invented.

**Demo:** `demo:centre … --reports`, `demo:trends`.

## The law, for part 4
Read on 26 December 2026. **A lawyer has to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| POPIA does not count for information that nobody can turn back into a person | [Section 6, explained by ENSafrica](https://www.legal500.com/intelligence/south-africa/privacy/de-identified-information-under-popia) | Only sums over 10 patients or more leave the pages |
| It is not clear from the text who must not be able to turn it back | [Article on sections 1 and 6](https://www.frontiersin.org/articles/10.3389/fphar.2023.1238749) | **We treat the reports of a centre as personal information still**: the centre has the files. So roles, log and switch stay |
| Who works for somebody else processes only with that one's knowledge or yes, and keeps it secret | [POPIA, section 20, in short by Linklaters](https://www.linklaters.com/Insights/Data-Protected/Data-Protected---South-Africa) | HQ counts a centre only after the yes of its owner |

There is no South African number for the smallest group that we found. So we looked at health offices elsewhere:

| Who | Rule |
|---|---|
| [Medicare, United States](https://www.hhs.gov/guidance/document/cms-cell-suppression-policy) | 1 to 10 is not shown, and must not follow from other numbers. Zero may be shown |
| [California](https://kb.data.chhs.ca.gov/ddg/4.-statistical-de-identification/4.4-statistical-masking) | Under 11, also for money, averages and shares |
| [NHS, England](https://digital.nhs.uk/data-and-information/data-tools-and-services/data-services/hospital-episode-statistics/change-to-disclosure-control-methodology-for-hes-and-ecds-from-september-2018) | 1 to 5 was replaced by a star, with a second group hidden. Now rounding to 5 as well |
| [Statistics office, United Kingdom](https://www.ons.gov.uk/peoplepopulationandcommunity/populationandmigration/populationestimates/methodologies/comparisonofposttabularstatisticaldisclosurecontrolmethods) | The census hid under 10 and rounded to 5. We took this one |

## Leaders, part 4
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| GoodX, South Africa | [Over 100 reports](https://goodx.co.za/practice-types/group-medical-practices-south-africa/) on money, patients and stock | **Ahead: number of reports, claims, years of practice** |
| Pabau, United Kingdom | [Over 80 reports and a builder, shared by link or file](https://pabau.com/software/reporting-analytics/%20). [Every field can be used](https://pabau.com/features/reports-software/), several branches | **Ahead: free fields, branches** |
| Zanda, Australia | [Reports to adjust, free days, CSV, PDF and Excel](https://zandahealth.com/features/reporting/) | Ahead: free days, more kinds of files |
| Cliniko, Australia | [What each practitioner earns and offers](https://www.cliniko.com/features/reporting/) | About the same |

What we did not find on these pages: small groups that stay hidden, and a sentence under each number that says what it counts.

**Our score, own judgement, minimum 9:** small groups hidden 9, build your own 9, ready reports for daily work 9, who sees what 9, HQ without a look into a centre 9, look 9. **Below our minimum:** number of reports and free fields **6**, branches and fair comparison of doctors **2**, reports for a very small centre **6** (too much is hidden), claims **0** (from sprint 14 on).
