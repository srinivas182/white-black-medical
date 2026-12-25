# Sprint 7: Online care and prescriptions

Started 25 December 2026. Four parts, each its own pull request.

**Aim.** See a doctor from home, and get a legal prescription.

| Part | What | State |
|---|---|---|
| 1 | Online visits: waiting room, consent, video, voice, chat with photos | **Done** |
| 2 | Prescriptions: signature, allergy and clash warnings, page for the pharmacy | **Done** |
| 3 | Branches and orders: accept in time, stock by batch, HQ moves late orders | **Done** |
| 4 | Safe updates: a few centres first, automatic go-back, health checks | **Done** |

**Finished when** a call works on a slow line, by voice at least. **From others:** contract for the call service, accredited signature service, licensed medicine data.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Video first or chat first | The patient chooses: video, voice or only chat. The page says which one needs little data. In South Africa a large telehealth app says that [58% of its users write, because data is expensive](https://www.trtafrika.com/article/18255155) | Video for all: many cannot pay for it |
| Weak line | After about 12 seconds of a weak line both pictures go off by themselves and the voice goes on. The patient turns the picture on again. When the voice is weak too, the page offers the chat and the phone | The call breaks off |
| Who carries the call | A service behind a connection, first LiveKit: open source, so HQ can also run it in the country. Keys in Settings, of HQ or of the centre. **Costs and contract: the owner decides** | One built in: then we can never change it |
| Can that service look in | No. Picture and sound are locked on the phone and opened on the computer of the doctor. The service gets no name, only a number | Trust the contract |
| No service connected | The waiting room and the chat work. For the voice the doctor calls by phone | Online visits closed |
| Recording | Never. There is no button | With consent: storage, a risk, and more law |
| Consent | Before each visit, in short sentences, with the way out: come in person. Kept with day, time and version | One yes for ever |
| Where is the patient | Asked each time. In an emergency the doctor must know where to send help | Ask when it happens: too late |
| Who is it | The doctor says how: ID held into the camera, or known. Without this the visit cannot be finished | Trust the phone number |
| Chat and photos | They belong to the file and stay. Nobody can change or delete a line. Photos are drawn again (no place, no hidden data) and locked | Gone after the call: not allowed by the HPCSA |
| Phone apps | Waiting room and chat are in the app. The call itself opens in a safe browser page with a link that works once. **Reason:** a call built into the app has to be tested on real phones, and that needs the Expo account | Build it in untested |
| First visit online | Allowed, the doctor decides. HPCSA booklet 10 of 2021 allows it when it is best for the patient. The end of each visit asks: enough, or come in | Only known patients |

## Part 1
**Patient (website and app):** on an online visit "Go to the online waiting room", open from half an hour before. Read five short points, choose video, voice or only writing, try camera and microphone, say where you are. Then wait, write and send photos. When the doctor opens the door: one green button. After the visit: how it ended, and what was written.

**Doctor, nurse and care team (website and care app):** new menu "Online": who waits, how long, what they want. In the room: the call, the chat, allergies the patient wrote, the place, and the own note next to it, kept while typing. Finish with how it ended and how the person was known. Then sign the note.

**Desk:** sees who waits and can send the link. Not the chat, not the photos.

**How the weak line works.** Every 4 seconds the page looks at the line. Three weak looks: both pictures off, voice goes on. Five more: chat and phone are offered. After three good looks the picture is offered again, a person decides (`packages/domain/src/room.ts`, tested).

**Who can look in.** A ticket opens one room for one side for 5 minutes, and only after the doctor has opened the door. Picture and sound are locked with a key that only our server gives to both sides. The call service sees a number, no name.

**Database:** calls, call_lines (per centre, protected, lines only added to). Photos on the disk of papers, locked.

**API v1, added:** `/me/visits/{link}/{id}/online/…` and `/centres/{centre}/visits/{visit}/online/…` with `now`, `lines`, `ticket`, `door`, and `agree` for the patient, `admit`, `invite`, `finish` for the centre. `/centres/{centre}/online`.

**Settings:** a card "Video and voice calls" for HQ (can be shared with centres) and for each centre. A connection counts only after its test. Module "Online visits": in the packages Medical centre and Hospital, else R149 a month. HQ can change both.

**Scheduler:** `online:remind`, every 5 minutes: the link goes out half an hour before.

**Found and repaired while testing:** the patient read the name of the booked doctor when a colleague had opened the room. Now it is the name of who is really there. A patient at home got a number on the screen of the waiting room, now not any more.

**Limits:** only two people in a call, no interpreter and no family from another place (sprint 9). No sharing of a screen. In the apps the call opens in the browser of the phone. From the care app no photos can be sent, and the note is on another page. The chat asks every 3 seconds, there is no push message to the phone yet (sprint 11). The practice number of the doctor is not in the yes, HPCSA booklet 10 asks for it: it comes with prescriptions (part 2), where we need it too. Old browsers that cannot lock the call are refused.

**Not proven:** no doctor and no patient has used it. The call was tested between browsers with a made-up camera, straight and through a real LiveKit server (1.14.1, in our checks on GitHub), not on real phones and not on a real 3G line. The weak line was played by us. A lawyer has not read the five points.

## Leaders, part 1
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Doxy.me | [Waiting room, chat and calls with sound only](https://doxy.me/en/media/blog/patient_queue), [forms for a yes](https://doxy.me/en/product/overview) | The simplest one, no account for the patient. Ours needs a sign-in, but the visit, file and note are one, and a weak line goes to voice by itself |
| Healthbridge Telehealth, South Africa | [Link in the reminder, waiting room, file and bill in one](https://healthbridge.co.za/?p=2432) | Ahead: notes from speech, real use. We have the chat with photos and the choice of the patient |
| Kena Health, South Africa | [58% of its users write, because of the cost of data](https://www.trtafrika.com/article/18255155) | They have their own doctors. We learned from them: writing only is a full visit here |
| Udok, South Africa | [Video, voice or chat, with file and prescription](https://www.itweb.co.za/article/udok-takes-connected-healthcare-beyond-the-video-consultation/O2rQGqAEgO1qd1ea) | Ahead: prescriptions (our next part) and pharmacies |

Rules read: [HPCSA booklet 10, December 2021](https://foh.fra1.digitaloceanspaces.com/activity/14666/article/RnMy1UigBepNcPjogLRmHxE8VCYh47hOUueRcZq9.pdf): a yes to the visit and to the technology, who both sides are, everything written goes into the file, and nobody works only from far away.

**Our score, own judgement, minimum 9:** waiting room and yes 9, chat with photos 9, privacy of the call 9, weak line 9 by rule and test, note next to the call 9, look 9. Calls in the phone apps **7, below our minimum**: they open in the browser. The call as a whole **8, below our minimum**, until it has worked on real phones and a real slow line. More than two people **0**.

## The law, for part 2
Read on 25 December 2026. **A health lawyer has to check our reading.**

| Rule | Where |
|---|---|
| An electronic prescription must be signed with an advanced electronic signature. A paper one by hand | [Regulation 33(1) and (2), General Regulations 2017](https://www.acts.co.za/medicines-/n859_33__particulars_which_mus) |
| It must show name, qualification, registration number and address of the prescriber; name, ID number, address, age and gender of the patient; date; medicine, form, strength, quantity; how often it may be repeated. Schedule 6: the quantity in figures and in words | Regulation 33(3) |
| The pharmacist must check that it is real | Regulation 33(4) |
| Not presented within 30 days: it may not be given | [Section 22A of the Medicines Act](https://www.acts.co.za/medicines-/22a__control_of_medicines_and_scheduled_substances) |
| Schedule 5 not repeated for longer than six months. Schedule 6 for 30 days of treatment at most | [Pharmacy Council, on section 22A(6)](https://www.pharmcouncil.co.za/Media/Default/Documents/Stakeholder%20Communication/SAPC%20eNote_DISPENSING%20FULL%20MEDICINE%20PACK.pdf) |
| Schedule 2, 3 and 4 repeated for six months at most | [Section 22A(6)(f)](https://lawlibrary.org.za/akn/za/act/gn/2020/r481/eng@2020-04-30) |
| A picture of a signature, or a photo sent by WhatsApp, does not count | [South African Pharmaceutical Journal](https://ojs.sabinet.co.za/index.php/sapj/article/download/321/167/1974) |

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| No contract for a signature yet | Print and sign by hand: legal from the first day. The code on the paper still proves to the pharmacy that it is real, and counts the repeats | Wait for the contract |
| Which signature service | Any service that speaks the open standard of the Cloud Signature Consortium. The accreditation number must be filled in. **Contract: the owner decides. Whether the South African ones speak it, we have to ask** | A connection made for one company only |
| Who holds the key of the doctor | The service. The doctor types the PIN each time, we pass it on and never keep it | We sign for the doctor: then it is not a signature |
| Medicine data | None in our code. The doctor types name, strength and schedule from the box | Copy a list from a website: not allowed |
| Warnings | We compare words only: the same name as an allergy, the same medicine twice. The page says that this is not a medical check. A real check comes through the open standard CDS Hooks, from a service with a licence | Say nothing: worse. Own rules about medicines: not our job and not licensed |
| A warning appears | The doctor changes it, or writes why it is right. The reason stands for the pharmacist too | Forbid it: a doctor can have a good reason |
| Allergies | The doctor has to confirm them each time: what the patient wrote is filled in, or "asked, none known" | Trust an old list |
| Dose | The computer never suggests one | |
| Which pharmacy | The patient takes the code to any one, also another one for a repeat | The doctor chooses: the patient is not free, and we would earn trust from nobody |
| What opens it at the pharmacy | The code and the birth date. Then the name of the pharmacy and pharmacist, with registration number | Only the code: a lost paper opens everything |
| Given twice | Each time is counted at one place. The next pharmacy sees it | A photo works in ten pharmacies |
| Who may prescribe | Doctors. Nurses with a permit, dentists and others later: each has own limits in the law | Everybody who gives care |

## Part 2
**Doctor (website and care app):** "Prescription" in the story of a patient, and next to a running call. The first time: qualification, number at the HPCSA, practice number. Then the medicines (what was written before comes back with one tap), allergies, other medicines, address. Warnings come while typing. Sign with a PIN, or print and sign by hand. New menu "Prescriptions": numbers, a chart, what happened with each one, questions of pharmacies. Stop one with a reason.

**Pharmacy (website, no account):** `/rx` or the square code. Code and birth date open one prescription for half an hour. On top stands what to do: give nothing, only with the signed paper, or signed electronically. Write down what is given, also a part of it. Ask the doctor and read the answer.

**Patient (website and app):** "My prescriptions" in the health passport: code, square code, what is left, until when. A message when a pharmacy uses it. The medicine also stands in the story, without the code. It goes along when medicines and allergies are shared.

**Care team:** nurses and others read, only doctors write. The desk sees nothing of it.

**What is signed.** One text with doctor, patient, medicines, allergies and reasons. The service signs its fingerprint. We check the signature with the certificate before we keep it, and again each time somebody opens it.

**Settings:** two new cards, for HQ (can be shared) and each centre: "Signature for prescriptions" (standard of the Cloud Signature Consortium) and "Medicine warnings" (CDS Hooks). They count only after the test.

**Online visit:** the yes now shows qualification, HPCSA number and practice number of the doctor (HPCSA booklet 10), when the doctor has filled them in.

**Database:** prescribers, prescriptions, dispensings, script_questions (per centre, protected). A prescription can only be stopped, "given" only added to. script_codes: only a fingerprint and the centre.

**API v1, added:** `/me/scripts`, `/centres/{centre}/scripts…`, `/centres/{centre}/patients/{patient}/scripts…`.

**Rules in the program:** first time within 30 days, Schedule 6 without repeat and with the quantity in words, others at most 5 repeats and 183 days, never more at one time than written.

**Demo:** `demo:centre … --scripts`. All medicines in it are invented.

**Limits:** no list of medicines, no prices, no generic of the medical aid, no search by illness. Only doctors, no nurses with a permit or dentists. The signature service works with a PIN, not yet with a one-time code by SMS. A Schedule 5 medicine over six months with a second doctor is not built. No verbal prescription. The care app cannot print. Pharmacies have no own account (sprint 10), so we cannot check their number. The ID number is asked for, but not forced: children and foreigners may have none.

**Not proven:** no doctor, no patient and no pharmacist has used it. **No real signature service and no real medicine data were connected: only our test service signs today.** A lawyer has not read our reading of the law.

## Leaders, part 2
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| EMGuidance Script, South Africa | [Warnings in real time, usual doses filled in, accredited signature, ID check at Home Affairs, under 60 seconds](https://www.cliniko.com/connected-apps/emguidance-script/) | **Ahead: it works today with real data and a real signature.** We have the questions of the pharmacist, the reasons for a warning and the file in one |
| Healthbridge with Dis-Chem, South Africa | [Straight to a Dis-Chem, free, Schedule 6 too](https://healthbridge.co.za/seamless-prescribing-with-healthbridge-dis-chem/) | Ahead: real signature, straight into the pharmacy. Ours goes to any pharmacy. It also [sells companies a place on top of the list](https://healthbridge.co.za/?p=13231): we recommend never to do that |
| CGM ICANSCRIPT, South Africa | [Any schedule, medical aid lists, free delivery](https://www.cgm.com/zaf_en/products/i-can-script.html) | Ahead: prices, lists and delivery |
| NHS England | [A paper with a barcode for any pharmacy](https://cpe.org.uk/digital-and-technology/eps/eps-tokens/). [Cannot be cancelled once a pharmacy has it](https://cpe.org.uk/digital-and-technology/eps/cancellation-of-electronic-prescriptions/) | Ahead: every pharmacy is connected. Ours can be stopped until the last tablet is given |

**Our score, own judgement, minimum 9:** page for the pharmacy 9, repeats and "given twice" 9, stop and questions 9, code for the patient 9, paper with everything the law asks 9, look 9. **Below our minimum:** electronic signature **6** (built and tested, no real service), medicine warnings **5** (words only, no licensed data), speed of writing **7** (no list to choose from), prices and medical aid lists **0**, pharmacies connected **2** (a page, no account).

## The law, for part 3
Read on 25 December 2026. **A lawyer has to check our reading**, also whether these rules protect a centre that is a company.

| Rule | Where |
|---|---|
| When goods do not come on the agreed day, the buyer may take them, agree on a new day, or cancel | Consumer Protection Act, section 19, as used by [the Goods and Services Ombud](https://www.saflii.org/za/cases/ZACGSO/2021/9.pdf) and [the Consumer Tribunal](https://www.saflii.org/za/cases/ZACONAF/2024/9.html) |
| Nobody may take money for goods that he cannot expect to deliver. Another supplier with goods like it may be offered, and the buyer may say no | [Section 47](https://www.acts.co.za/consumer-protection/47_over_selling_and_over_booking) |
| Batch and end date of medicines have to be followed through the supply chain: imported ones from 1 October 2027, local ones from 1 October 2029 | [SAHPRA, traceability](https://www.sahpra.org.za/wp-content/uploads/2025/10/HPA16-202526-Industry-Comms-for-Traceability-Guideline-publication.pdf) |
| Who sells medical devices must be able to call a batch back | [SAHPRA, recalls, 2019](https://sahpra.org.za/wp-content/uploads/2025/01/8.04_Recalls_Vigilance_Medical_Devices_IVDs_Nov19_v3.pdf). Corrected in part 4: SAHPRA says that [SAHPGL-MD-03 of December 2024](https://sahpra.org.za/medical-devices-and-in-vitro-diagnostics-guidelines) replaces it for reports of harm. The lawyer has to read the new one |

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Who moves an order inside one vendor | The computer. Price, account and promise stay the same, so nobody has to be asked | Somebody at head office each time: slow at night and on busy days |
| Which branch gets it | It has all of it, then it delivers to a town in the address, then it is the least busy, then it has the most | The nearest on a map: we have no map yet |
| How long has a branch | 1, 2, 4 or 9 working hours, the vendor chooses, 4 at the start. Then the next one, at the end head office | No limit |
| The promise to the centre | Never gets longer by moving. The centre does not see the walk inside the vendor | A new time for each branch |
| **Who moves an order to another vendor** | **Only the centre.** It is another contract, price and account. HQ finds and offers, the centre has two working days | HQ moves it by itself: then we would buy in the name of the centre |
| **The late order is paid already** | **The first vendor owes the money to the centre, and the order shows it until it is back. The new vendor is paid by itself. The centre has to tick that it has read this.** We never hold or move money | HQ pays the difference: then we would be a bank |
| Which vendor stands first for HQ | The lowest total. HQ earns nothing | Who pays us for it: never |
| What HQ sees | Only late orders, without address and contact. Opening one is written down | All orders |
| Which batch goes out | What ends first, but it must be good for 30 more days after delivery. Never one that is called back | The packer chooses |
| The amount on the shelf is wrong | Count it and say why. The old line stays | Change the number |
| Vendor with one place only | Nothing changes. Counting is free to choose for each product | Everybody has to count |

## Part 3
**Head office of a vendor:** new page "Branches": numbers, what each has to do, how often it answered in time, what lies where, how long it may think. In an order: which branch has it, who could not and why, give it to another one.

**People of a branch** (role "Distributor or branch manager"): only "My branch" and "Orders". Goods came in, count, move to another branch, batches that end soon. Say yes, or pass it on with a reason. When sending, the page says which batches to take. They see no prices to change, no other branch, no company and no team. Saying no to a centre stays with head office.

**HQ:** new page "Late orders" for the order and delivery manager and the super admin: no answer, or goods late. Call, write to both sides, give it to another branch, offer another vendor.

**Centre (website and care app):** the offer stands on the late order: who, why, what, price against the old one, how to pay. Yes, or no with a reason. The late order is cancelled free in the same moment, and each order shows the other one.

**Store:** "in stock" now follows the shelves for products that are counted.

**Database:** vendor_branches, branch_stock (never below zero), stock_moves (only added to), order_picks, order_offers (one open per order).

**API v1, added:** `/store/orders/{order}/offers/{offer}/yes` and `/no`; `offer` and `instead` in an order.

**Scheduler:** `orders:move`, every 5 minutes. **Test systems:** `demo:shop … --branches=PHONE_OF_A_BRANCH_MANAGER`.

**Limits:** no map, only names of towns. No order split over two branches. Public holidays are not known. No scanner for the box, batch and date are typed. No upload of a stock list and no connection to a stock program. The people of a branch have the website, not an app. HQ cannot give goods on the road to somebody else. "Something like it" for HQ means the same kind of product: a person has to look.

**Not proven:** no vendor, no branch and no HQ person has used it. With many thousand orders at one time it has not been measured. The law has not been checked by a lawyer.

## Leaders, part 3
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Shopify | [Sends an order to a place that has all of it, or to the closest one, and can split it](https://help.shopify.com/en/manual/fulfillment/setup/order-routing/understanding-order-routing). [The shop puts the rules in order](https://help.shopify.com/en/manual/fulfillment/setup/order-routing/setting-up-order-routing) | Ahead: real distance, splitting, own rules. Ours goes on by itself when a branch does not answer, and picks the batch |
| Medline | [Sends an approved substitute by itself. Approving takes 5 to 7 days on average](https://sco.publications.medline.com/?p=338) | Ahead: a list made before it is needed. Ours comes from any vendor, but only after the order is late |
| Amazon Business | [Explains orders for goods that are not there now](https://business.amazon.com/en/blog/backorder) | Far ahead in size and speed. We say plainly who owes which money |

**Our score, own judgement, minimum 9:** moving inside a vendor 9, late orders for HQ 9, offer to the centre and money 9, book of the shelf 9, look 9. **Below our minimum:** choosing by distance **5** (town names only), entering goods **6** (typed, no scanner, no list), whole store **7** (was 6), many orders at one time **not measured**.

## Choices in part 4
The long version is in [decision 0004](../decisions/0004-safe-updates.md).

| Question | Chosen | Also possible |
|---|---|---|
| What is a wave when 1,000 centres share one program | Two layers. The **program** goes from cell to cell. A **new function** goes from centre to centre, with a switch | Only cells: then the first test is 1,000 centres at once |
| Who goes first | Centres that said yes, 1 to 10, chosen by HQ | By chance: a practice is surprised in the middle of a day |
| Who goes last | A centre can ask for it, for example a hospital | Everybody the same |
| The waves | First centres, 10%, 50%, all. Each time other centres go early | Smaller steps: slower, and no more is seen |
| Who says "go on" | A person, after a day, 200 pages and good numbers | The computer: it does not know that tomorrow is a holiday |
| Who says "go back" | Everybody of HQ who may, and the computer by itself | Only a person: errors at night |
| What is bad | 5 errors or more, 2 points more and twice as many as in centres without it | One error: chance takes everything back |
| Two centres say that something is wrong | Pause, and a person looks. Numbers do not see a wrong word on a paper | Go back: one misunderstanding stops all |
| Something is taken back | From the next page on. The centre reads it on My day | In silence |
| The tables | Only add. Remove in a later release. CI runs the tests of the **old** program on the new tables | Undo the tables: loses what was typed since |

## Part 4
**HQ (super admin):** new page "Updates". For each new function: who has it, the waves, errors with it and without it, which page broke, what centres say, what happened. Start, give it to more, pause, take it back. Below: the program of this cell, with nine checks.

**Centre:** a card "New" on My day: try it, it works, something is wrong. Under Settings the owner chooses: early, with most others, or as one of the last.

**The first function that goes this way: the day on paper.** Print who comes, with times and phone numbers, for when the power or the internet is off. One list per person, room to write, and lines for people without a booking. It is off until HQ starts it.

**The program:** `release:check before` (backup of the night, a backup was put back, the old program can live with the new tables) and `release:check after` (database, tables, no centre reads another, memory, papers, keys, timer, workers, page to sign in). `deploy/update-cells.mjs` asks both, goes from cell to cell, and puts the old version back.

**Database:** updates, update_counts (numbers per hour), update_errors (name of a page, never an address), update_voices, update_events and releases (only added to), centres.news_pace.

**API v1, added:** `new` and `news` at home of a centre. **Scheduler:** `updates:watch`, each minute.

**Limits:** the numbers see errors and slow pages, not a wrong sum or a wrong word. In the phone apps a function can be hidden, but new code of an app comes through the app stores or Expo. The page of HQ knows only its own cell, a second one comes in sprint 13. One super admin can start an update alone. Repairs of security holes do not wait for waves. The day on paper is on the website, not in the care app.

**Not proven:** **no real server has been updated yet: there is no hosting account.** The part that speaks to the hosting (`tool`) is not written, our test plays it. The limits for errors are our choice and were not measured with real use. No centre has used it.

## Leaders and rules, part 4
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Amazon Web Services | [Waves along the borders of a failure, a rest after each step, stop when the health is bad](https://docs.aws.amazon.com/wellarchitected/latest/framework/ops04-bp01.html). [One cell at a time](https://docs.aws.amazon.com/wellarchitected/latest/reducing-scope-of-impact-with-cell-based-architecture/cell-deployment.html) | **Far ahead: they do it every day.** We follow the same order |
| LaunchDarkly | [Compares with and without, goes back by itself](https://launchdarkly.com/docs/home/releases/regression-detection), in [the plans for enterprises](https://launchdarkly.com/docs/home/releases/managing-guarded-rollouts) | Ahead: real statistics, many measures. Ours is a simple rule that a person can read, needs no other company, and hears the voice of the centre |
| athenahealth | [Three big releases a year for all](https://www.athenahealth.com/resources/blog/athenaone-summer-2025-update). [Chosen groups try functions first](https://www.athenahealth.com/resources/case-studies/privia-health-technology-innovation) | Ahead: hundreds of functions tried with doctors. With us each practice, also a small one, can ask to be first or last |
| Epic | [New version every three months](https://www.beckershospitalreview.com/healthcare-information-technology/innovation/34-new-epic-features-coming-and-when/). [Hospitals choose when, some are two versions behind](https://www.beckershospitalreview.com/healthcare-information-technology/innovation/health-systems-rethink-ehr-upgrades-amid-ai-shift/) | Ahead: hospitals test for weeks. We have nobody on an old version, so there is less to look after |
| Healthbridge Nova, South Africa | [Automatic updates](https://healthbridge.co.za/?p=11325) | We found nothing public about waves or going back |

**Rule:** a law firm writes that [significant changes of a medical device have to be told to SAHPRA](https://www.ensafrica.com/news/detail/11122/2025-recap-innovation-ai-and-evolving-complia). So an update that changes care asks for a tick before it starts. Whether our program is a medical device: a lawyer has to say.

**Our score, own judgement, minimum 9:** switch per centre and waves 9, going back by itself 9, page for HQ 9, voice of the centre 9, day on paper 9, going back with the tables 9 (proven in CI). **Below our minimum:** update of the program from cell to cell **5** (order and going back are tested with a made-up hosting, never on real servers), measuring **7** (errors and slow pages only).

## Sprint 7 as a whole
All four parts are built. "Finished when a call works on a slow line" is proven only in our tests, not on real phones. Open from others: contract for the call service, accredited signature service, licensed medicine data, a lawyer, a hosting account.
