# Sprint 8: The solo doctor, AI notes, delivery and own steps

Started 25 December 2026. Four parts, each its own pull request.

**Aim.** One doctor alone can run an online practice, notes are written faster, goods arrive with proof, and a centre builds its own steps.

| Part | What | State |
|---|---|---|
| 1 | My hours, available now, visits paid ahead (solo GP) | **Done** |
| 2 | AI notes: speak, draft, check, sign. Templates by specialty. The clinical associate asks the doctor | **Done, with a test service only** |
| 3 | Delivery app: pick and pack with scan, route and proof of delivery, set up and certificate | **Done, not yet tried on a real phone** |
| 4 | Workflow builder: move and add steps, locked safety steps, rules for signature, time, place and photo | **Done, not yet used by a real team** |

**Finished when** doctors accept AI drafts with light changes in 8 of 10 notes. **From others:** a decision of the owner where AI may process health data, and developer accounts for both app stores.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Hours for online visits | An own table, next to the working hours. A switch says if the normal hours count too | A mark on the working hours: the program before this one would then book people into a closed building |
| Lower price for a chat | An own service with its own price and only "Only write". So there is one price book | A price per way: a second price book |
| "Available now" must be true | It ends at the chosen time, after 10 minutes without work on the screen, and when nobody comes in 15 minutes. It pauses during a visit and before the next one | A switch that stays on until somebody thinks of it |
| Two patients tap at once | One after the other. The second is asked to choose a time | A queue without an end |
| Nobody comes | The visit is cancelled, costs nothing, the patient gets a message | The patient waits |
| How many visits in a package | A number, 2 to 12. Never "as often as you like" | A fixed fee per month: that looks like a medical scheme, see the law |
| A lower price for paying ahead | **No.** The normal price. The HPCSA says the fee is the same however a patient pays | 10% off: usual in other countries |
| Last day | None | Three years, the least the law allows for vouchers |
| Giving back | What is left, at any time, without a reason, at the price paid | Only with a reason |
| Who may use it | One named patient | The family: then each of them sees the visits of the others |
| Doctor leaves | The package belongs to the centre, any doctor can do the visit. Service stops: the page says "give back" | Bound to one doctor |
| What counts | Only a visit that is done. Not cancelled, not missed, not when the line broke. A person taps "Take it from the package" | By itself when booked |
| Not paid in full | Cannot be used | Used in part |
| The money before the visit | Shown as "belongs to patients, not income yet", with the advice to keep it apart | Counted as income |
| VAT | At the sale, on the bill. Given back: a credit note with the VAT. **The accountant has to say if this is right** | At each visit |
| May it be sold at all | **Closed for all, until HQ ticks that a lawyer and the accountant said yes in writing** | Open, with a warning |

## Part 1
**Doctor (website), Online > My hours:** times per day, "same from Monday to Friday", normal hours yes or no, ways to talk per service, price, free times of the next 7 days, visits per week. One button: "I am available now", for 30 minutes to 4 hours. In the care app the same button.

**Patient (website and app):** "Free now" at the centre, name and price of the doctor, "Go in now", then straight to the waiting room. Under Visits: "Visits paid ahead" to buy, see each use, and ask for the rest.

**Centre, Bills > Paid ahead:** what belongs to patients, visits not used, who has what, who wants money back, what is sold. Sell from the file of a patient, take a visit from it on the page of the visit, also in the care app.

**Bill:** the sale is a normal bill, so there is no second bill for the visit. Giving back makes a credit note for the rest. Money given back by hand stands on the bill.

**Two switches (updates `my-hours` and `visit-packages`).** Off: online visits in the normal hours as before. Packages that were bought stay usable and can be given back.

**Database, only added:** online_hours, online_doctors, package_offers, patient_packages, package_uses; services.ways, visits.at_once, booking_places.now_until.

**API v1, added:** `/me/packages…`, `/centres/{centre}/online/now`, `/centres/{centre}/visits/{visit}/package`; `now` in booking, `ways` and `paidAhead` in the room, `ahead` in my visits.

**Found and repaired while testing:** a refused time wiped everything typed in the hours; a key of the frame had the same name as a list on the page; a patient who had paid ahead still read a price before the online visit. **Found after the merge, repaired in part 2:** "Take it from the package" did not work in the care app.

**Limits:** the doctor learns by SMS and on the screen that somebody came in, no push message yet (sprint 11). Without a message service only the screen says it. A package holds one kind of visit. Medical aid cannot pay for one. Nobody is told by itself after three years, the page shows it. If a centre closes, HQ has to see to the refunds by hand: a list for that is missing. Cash refunds are written down by the centre, we cannot check them. No waiting line behind the first patient.

**Not proven:** no doctor and no patient has used it. No lawyer and no accountant has read it. All money was play money.

## The law, for part 1
Read on 25 December 2026. **A health lawyer and the accountant have to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| A paid voucher is good until it is used up, or for three years or longer if so agreed | [Consumer Protection Act, section 63](https://www.acts.co.za/consumer-protection/63_prepaid_certificates_credits_and_vouchers) | No last day |
| Money for services more than 25 business days ahead stays the consumer's. Closing: 40 business days' notice, money back within 5 | [Section 64](https://shop.acts.co.za/consumer-protection-act-2008/64_prepaid_services_and_access_to_service_facilities.php) | Shown as money of patients. Closing: by hand |
| Money of a consumer is not treated as the own | [Section 65](https://source.acts.co.za/consumer-protection-act-2008/65_supplier_to_hold_and_account_for_consumer_s_property.php) | Never in our hands. The centre reads: keep it apart |
| Taking on a risk for a premium is the business of a medical scheme. The Council stopped prepaid GP vouchers of a large insurer in 2020; the court refused the Council's request in 2023 without saying if vouchers are allowed | [Government news](https://www.sanews.gov.za/index.ph%70/node/66187), [Moonstone](https://www.moonstone.co.za/high-court-rules-on-regulators-bid-to-stop-prepaid-healthcare-vouchers/) | Counted visits of one practice, at the normal price, the rest given back: no risk is taken on. **This is the main question for the lawyer** |
| The same fee however a patient pays, and an account that shows each service | [HPCSA](https://www.hpcsa-blogs.co.za/?p=2072) | No discount for paying ahead |
| VAT when a voucher for one named service is sold | [Cliffe Dekker Hofmeyr](https://www.cliffedekkerhofmeyr.com/en/news/publications/2021/Tax/tax-and-exchange-control-alert-22-january-vat-and-vouchers-a-recent-high-court-decision.html) | VAT at the sale |

## Leaders, part 1
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Jane App, Canada | [Packages paid ahead, with last days and refunds in part](https://jane.app/guide/selling-and-redeeming-a-package), [online for the own profile](https://jane.app/guide/online-packages-sales-beta) | Ahead: many kinds in one package, memberships, years of use. We: no last day, and the patient asks for the rest with two taps |
| RecoMed, South Africa | ["Available today", booked at once](https://recomed.co.za/virtual/newlands/?offset=300) | Ahead: many doctors in one place. We: this minute, straight into the waiting room, and it ends by itself |
| Intercare, South Africa | [The next free doctor online](https://www.intercare.co.za/find?page=57) | They have a team, so nearly always somebody. With us the patient sees who it is and the price |
| Udok, South Africa | [Express queue](https://www.itweb.co.za/office/udok/content/P3gQ2MGAl2xvnRD1) | Ahead: a queue over many doctors |

**Our score, own judgement, minimum 9:** own hours 9, available now 9 by rule and test, ways and prices 9, paying ahead for the patient 9, giving back 9, look 9. Paying ahead as a whole **7, below our minimum**, until lawyer and accountant have said yes. A free doctor at any time **3**: that needs many doctors, not a program.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Which AI service | **None yet.** Built with a test service that always gives the same invented visit. A real one cannot be connected before the owner decides where health data may go | Connect a foreign one now: against the plan, and maybe against the law |
| May it be switched on | **Closed for all**, until HQ ticks three things in writing: where data may go, the answer about medical devices, and that a doctor has tried it | Open, with a warning |
| Yes of the patient | Each time, before the microphone opens. Four short points to say, and who said yes: the patient, or a parent or carer. It stands in the log. Saying no changes nothing in the care | One yes for ever |
| The sound | In the memory of the page, then locked on our side for the seconds that the service needs, then deleted. Also when it fails | Keep it as proof: more risk, and nobody asked the patient for that |
| What was said, as text | Gone when the note is signed, or after 24 hours. **A lawyer has to say if it belongs to the file** | Keep it with the note |
| Who it is | We send no name, birth date or file number. In typed words we take out name, ID and phone number. Names that are spoken cannot be taken out: the page asks people not to say them | |
| Mistakes of the computer | We check each draft ourselves and trust no service. Each line has to stand on a sentence that was said, and one tap shows it. Lines with a question mark are not ticked | Show a nice text and hope that somebody reads it |
| "What I think it is" | Only when the person who gives care said it. Never from the patient, never from the computer | The computer suggests: then it is a medical device of a higher class |
| How it goes into the note | Below what was typed. Nothing typed is ever replaced. Signing stays a step of its own | Sign with one tap |
| Can others see it | Everybody who reads the note, also the patient: "A computer wrote the first draft. Dr X checked and signed it" | Say nothing |
| Is it good enough | Counted: words changed before signing. Up to 20% is light. Goal: 8 of 10 notes | Believe the seller |
| Templates | Words to think of, for ten kinds of visit, each for its own roles. Never a finding that is filled in before: "normal" would be signed without looking | Ready sentences: quick, and wrong in time |
| Clinical associate | A doctor of the centre signs each note too, or sends it back with words. Any doctor can, when the asked one is away. A new version waits again | Only for the first two years: we cannot know the years for sure |
| Private note of a clinical associate | Not possible: the doctor has to read it | |
| Message to the doctor | Only when "It cannot wait" is ticked, because it costs money. Else on the first page | Always |
| Microphone | The browser opens it only on a page that was loaded for it, after a tap. All other pages stay shut | Open everywhere |

## Part 2
**Doctor and care team (website):** in the note, "Speak, and get a draft": listen during the visit, speak after it, or type short words. Then "Check the draft": lines per part, what is not in the draft, "Where from?" for each line. Put the good ones into the note, correct, sign.

**Our own check of a draft** (`DraftCheck`, tested): nobody said this; this number was not said; "no" or "not" differs; somebody changed their mind right after; said but left out (allergies, pain, medicines, numbers and the like); an opinion that is not from the care team.

**Clinical associate:** chooses the doctor, writes a question if there is one. **Doctor:** "Notes that wait for your signature" on the first page. Sign too, or send back.

**Numbers** (`/centre/note-help`): of 10 notes how many needed light changes, words changed, lines with a warning, waiting time, per week. The owner sees all, everybody else the own. No patient, no words.

**Care app:** short words to a draft, the check, templates, and the second signature. Speaking is on the website, also in the browser of a phone.

**Two switches:** `note-tools` (templates and second signature) and `ai-notes`. Off: everything as before, and signatures that wait can still be given.

**Database, only added:** note_helps, note_checks; notes.helped. **API v1, added:** `/patients/{patient}/note-help…`, `/patients/{patient}/notes/{note}/check`; `help`, `templates`, `second` in the story, `checks` at home. **Scheduler:** `notes:clean`, every 15 minutes.

**Found and repaired while testing:** a long label made the page wider than a phone, and the menu could not be tapped.

**Limits:** the checks for "no", "changed" and "left out" know English words only; in other languages only sources and numbers are checked. No own templates of a centre. A sick note or letter from the draft: not yet. The help does not work during an online call on the same page; speak after it. When a clinical associate is new (less than two years) the law wants a doctor in the same place all the time: we cannot see that. The first real service will bring costs per minute: who pays, HQ or the centre, is open.

**Not proven:** no real speech was ever turned into a note here. So the goal "8 of 10 with light changes" is **not reached and not measured**. No doctor has read the templates. No African language was tried. The numbers in the previews are invented.

**Demo:** `demo:centre … --helped`.

## The law, for part 2
Read on 25 December 2026. **A health lawyer has to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| **AI scribes are named as an example of medical devices with AI.** Such a device needs an authorisation, a risk class, a quality system (ISO 13485) and proof that it works | [SAHPRA, MD08-2025/2026](https://www.sahpra.org.za/wp-content/uploads/2025/09/MD08-20252026_-SAHPRA-Communication-to-Industry-AI-Medical-devices_Acknowledgements.pdf) | Closed. **This decides if we buy a service that has this already, or not. We recommend to buy** |
| AI supports and never replaces. The practitioner decides and stays responsible. Who says no may not be treated worse. Leaving out the name is not enough. Only proven tools | [HPCSA booklet 20, as explained by Bowmans](https://bowmanslaw.com/insights/south-africa-updates-to-the-health-professions-council-ethical-guidelines/). We have not read the booklet itself | Yes each time, check by line, own signature, mark on the note |
| Health data may leave the country only under conditions, and may need a yes of the Information Regulator before | [CDH on POPIA section 72](https://www.cliffedekkerhofmeyr.com/en/news/publications/2021/Healthcare/Healthcare-Pharmaceuticals-Alert-The-digitisation-of-healthcare-Privacy-and-data-protection-considerations-.html), [Bowmans on the rules of March 2026](https://bowmanslaw.com/insights/south-africa-popia-health-information-regulations-cross-the-finish-line/) | Nothing leaves. The owner decides |
| A clinical associate works under a doctor who can be reached at all times. In the first two years the doctor approves and signs every plan | [Regulations of 2016, number 3](https://www.acts.co.za/health_professions_/n1390_3__conditions_of_practic) | Second signature for each note |

## Leaders, part 2
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Heidi, Australia | [More than 15,000 clinicians in South Africa, about 1.5 million visits a month](https://tech.africa/?p=87263), own templates of users | Far ahead: it works, and it is used. We have no real service |
| Healthbridge with Nora, South Africa | [Speech to notes, trained for South African accents](https://healthbridge.co.za/ai-powered-speech-to-clinical-notes/), inside the file | Far ahead: real speech. Their page advises to ask the patient and write it down. Ours does not open the microphone without it |

What studies found: [errors in 31 of 44 drafts of two products, most often something left out](https://www.jmir.org/2025/1/e64993). [In 7,545 real notes doctors changed 9% of the words in the middle, and 5.3% of 356 checked notes had a risk of serious harm](https://medinform.jmir.org/2026/1/e86474). [A test of three products found a new kind of mistake: a treatment that was taken back, written down as given](https://huggingface.co/papers/2608.31017). So our check looks for exactly these.

**Our score, own judgement, minimum 9:** yes of the patient and privacy 9, checking a draft 9 by rule and test, second signature 9, measuring 9, look 9. Templates **7, below our minimum**: no own ones, no doctor has read them. Speech to note as a whole **3, far below our minimum**: there is no real service behind it.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Where do warehouse, drivers and technicians stand? | In an own list, not in the team of the vendor. So they never see a price, also not in an older version of the program. One person can do all three | New roles in the team: one forgotten check would show prices and bank accounts |
| Second step at sign-in? | No. They see no patient, no price, no account. Stopped access ends at once | An authenticator app for each driver: many would share one phone |
| What does a driver see? | The own route, from the moment it is in the van. One amount only: what is to collect at the door | All of the branch |
| Which batch? | The one that ends first, chosen by the book. The scan or the typed number has to fit. Another one is refused, and the app says which one to take | The picker chooses |
| Shelf and book differ | "Not enough on the shelf": the book is corrected with the name, and another batch is taken at once. If none is left, the office gets a message | Stop until the office counts |
| Called back after packing | The box goes back to the warehouse. On the road: "do not hand it over" | Only a message |
| Barcodes | The square codes and long bars of GS1 (product, batch, end, serial). Typing always works | Only our own codes |
| Proof | Six numbers that only the centre gets, by message and on the order page. Without them: name, photo, and the centre says yes or no | A signature with the finger: anybody can draw a line |
| Wrong code | Five tries, then only with photo and the yes of the centre | No limit |
| No internet at the door | The step waits on the phone and is sent later, each one once. A wrong code that comes later does not count as proof: the centre is asked | The driver writes it on paper |
| Clock of the phone | Kept, but never before the van left and never in the future. We also write down when we heard of it | Only our own time |
| Place of the driver | Only at the door, only after a tap, one point. Deleted after 90 days. Nobody is followed | A map with all vans: the leaders have it. We leave it out, because it follows people all day |
| Missing or broken at the door | The driver writes it down. The vendor owes the rest, with the normal 3 days | The centre types it again |
| Money at the door | Card or cash, for the vendor. The office counts the cash. We never hold it (decision 0002) | |
| Cold | 2 to 8 °C, typed when packed, loaded and handed over. Outside: it does not leave and is not handed over | A sensor in the box: later, costs money |
| Machine | Its serial number is written down when it is packed and again when it is set up. Both have to be the same | |
| Certificate | Seven checks, eight with radiation. One "no" and the centre reads "do not use it". The centre signs with a code or on its page | A paper form |
| List of the best drivers? | **No.** A closed gate or a bad road decides too often | A ranking |
| The switch for vendors | `"who": "vendor"` in `updates.json`. Vendors are chosen, counted and taken back like centres | An own system |

## Part 3
**Delivery app** (`apps/delivery`, the third phone app): My day, Pick, Route, Machines, Me. Menus follow the work of the person.

**Website, vendor:** Deliveries: what to pack, ready, on the road, needs you, machines, first try in percent, reasons, people, cash. Labels to print. The proof on the page of the order. "Keep cold" at each product. When the vendor wants new functions, under Company.

**Website and care app, centre:** the code while the driver is on the way, the proof, "it is not here", the machines, signing, the certificate to print.

**With the switch off:** all as before. What is on the road can still be finished in the app, and proofs stay.

**Database, only added:** crew_members, deliveries, delivery_items, setup_jobs, crew_steps (nobody can change a line); vendors.news_pace, products.cold, update_errors.for_vendor_id (and there a centre may be missing now). **API v1, added:** `/crew…`; `not-here` and `machines/{job}/sign` at an order; `trip` and `machines` in an order. **Scheduler:** `deliveries:forget`, each night.

**Limits:** no map and no order of stops by distance: the driver sorts by hand, and the map of the phone shows the way. No label printer, labels come from the website or are written by hand. A scan proves the batch, not the product: we do not know the product numbers (GTIN) of the vendors yet. Temperature is typed, not measured by a sensor. Receiving new goods, counting and parts of a technician are on the website, not in the app. Goods that come back do not go to the shelf by themselves: a person looks at them and counts. Vendors cannot say yet "the new function has a mistake" with one tap, as centres can: they use Help. The app is in English only.

**Not proven:** the app was tested in a browser, never on a real phone. So camera, reading of codes in bad light, place, and the store on the phone for steps without internet are **built but not tried**. No warehouse, driver or technician has used it. The numbers in the previews are invented.

**Demo:** `demo:shop … --branches=PHONE --crew=PHONE --centre=PHONE OF THE OWNER`.

## The law, for part 3
Read on 25 December 2026. **A lawyer has to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| Health products get batch and end in a GS1 code: imported from 1 October 2027, made here from 1 October 2029. Serial numbers from 1 October 2029 and 2031. The letter does not say if medical devices are meant | [SAHPRA, HPA16-2025/26](https://www.sahpra.org.za/wp-content/uploads/2025/10/HPA16-202526-Industry-Comms-for-Traceability-Guideline-publication.pdf) | The app reads these codes already |
| Who distributes devices needs a licence. **Servicing counts as a manufacturing activity.** Whoever stores for others needs a licence too | [SAHPRA, MD-07 version 4](https://sahpra.org.za/wp-content/uploads/2023/02/SAHPGL-MD-07_v4-Guideline-on-Questions-and-Answers-Licensing-of-Medical-Device-Establishments.pdf), number 3.1.3 | We check the licence of the vendor (sprint 6). **Open: does a vendor whose technicians repair need another licence?** The app only sets up, it does not repair |
| The place of a worker is personal information. There must be a good reason, the person must know it, and it must be deleted safely | [Michalsons on POPIA](https://www.michalsons.com/blog/geolocation-employees-lawful/22284) | One point, after a tap, with the reason on the screen, deleted after 90 days |

## Leaders, part 3
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Onfleet, USA | [Photo and signature with time and place, a PIN before the end, a circle around the address](https://onfleet.com/proof-of-delivery), scanning and check of age | Ahead: best route, live map, very many users |
| Track-POD | [Works without internet, scanning, planned and real amount](https://track-pod.com/features/), [cash at the door, PIN](https://www.track-pod.com/blog/proof-of-delivery-apps/) | Ahead: map and route, own forms. Its page names no batch, recall, temperature, serial number or certificate |
| The Courier Guy, South Africa | [A one-time PIN in place of paper](https://issuu.com/sundaytimesza/docs/courier2023/s/20987696), lockers | Ahead: a network in the whole country |

What none of these pages shows: the batch that ends first, a stop when a batch is called back, and a certificate for the machine, all in one app and next to the order of the centre.

**Our score, own judgement, minimum 9:** proof at the door 9, right batch 9 by rule and test, called back 9, certificate 9, privacy of drivers 9, look 9. Work without internet **8, below our minimum**: tested in a browser, not on a phone. Scanning **6**: no real camera has read a real box, and product numbers are missing. Best route **3, far below our minimum**: sorted by hand. Cold chain **6**: typed, no sensor.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Which way can be changed? | From the arrival to going home. Not online visits: they have their own steps already | Everything at once: nobody could test it |
| Locked for all | Who is it, allergies, explain and agree, sign the note. They cannot be taken out, and not moved before what they follow. The page says why | Let each centre decide: the first busy Monday takes out the allergies |
| Does a step stop the visit? | Yes, if it "has to be done". The patient cannot go in, or be done, before it | Only a reminder: then it is a list that nobody reads |
| Somebody who cannot wait | No step holds up the visit, also not payment. The steps stay open, for later, in any order | Same rules for all: that can kill |
| Leaving out | With a reason and a name. The locked ones only by a nurse or a doctor. It stands in the log | Never: then people tap "done" and it is a lie |
| A wrong tap | A new line opens the step again. The old one stays | Delete it |
| What can prove itself | Note, values, bill and package count by themselves. Nobody can tick them | Tick them too: two truths |
| Who decides | The practice manager prepares and asks, the owner says from when | Everybody with the page |
| A change in the middle of the day | Counts for who arrives after it. Running visits keep their version | For all at once: people would have done steps that are gone |
| Going back | An old version becomes the draft again, then a new version | Overwrite |
| Two ways for one service | Refused | The computer picks one |
| Time limit | Shown in red on the page for all. No message | SMS: costs money, and the person stands ten metres away |
| Who is slow? | **Not shown.** Times are per step, never per person | A list of names: then people tap too early |
| Signature | Drawn with a finger, kept locked, together with the words that were read out. For a treatment the words have to be written first | A picture of a paper |
| Children | Under 12 a parent or guardian signs. From 12 to 17 the page says what else is needed. No photo of anybody under 18 | |
| Photo of a person | Only with a yes. Else the name of who has seen it | Always |
| Place | One point, after a tap, for home visits. No place never stops the work. Deleted after 90 days | Follow the phone |
| A rule like "if older than 60, then..." | **No.** That is close to a medical decision, and nobody has checked it | The leaders have it |
| Moving steps | Buttons up and down: works with a thumb, a keyboard and a screen reader | Pull with the finger, as the leaders do |

## Part 4
**Owner and practice manager (website), Steps:** four templates to begin with, 12 ready steps and own ones, rules per step, "Try it" with an invented patient, versions.

**Everybody at the desk and in care:** who is here, whose turn it is, how long, late in red. Open one: what is done, by whom, and the one step that comes now. On the page of the visit: "Next: ...".

**Numbers (30 days):** on the way now, longer than planned, from door to done, left out (and how many of them for safety), where people wait, visits per day.

**Care app:** whose turn is it, all steps with signature, photo and place.

**Switch `own-steps`.** Off, or no way in use: visits go exactly as before, nothing is stopped.

**Database, only added:** ways, way_versions, visit_ways, way_marks (nobody can change a line), way_proofs. **API v1, added:** `/steps`, `/visits/{visit}/steps...`; `steps` at a visit; `new` at home. **Scheduler:** `ways:forget`, each night.

**Found and repaired while testing:** steps "if needed" showed their form too early, next to the real one; long names made a chart wider than a small phone; a signature for a treatment did not say for which treatment.

**Limits:** no conditions and no ways that split. The care app needs internet for the steps. An allergy that is written down here does not go into the note or the medicine check by itself: the page asks to write it there too. A step that is open two days after the visit leaves the board, also "sign the note". Values that were taken out later still count as measured. No own templates for a group of centres. Photos of a step are shown on the website only. English only.

**Not proven:** no team has worked with it. The care app was tried in a browser, so finger, camera and place on a real phone are **built but not tried**. We do not know yet if four locked steps are too many for a very small practice. The numbers in the previews are invented.

**Demo:** `demo:centre … --steps`.

## The law, for part 4
Read on 25 December 2026. **A health lawyer has to check our reading, above all the locked steps, the words for consent and the age.**

| Rule | Where | What we did |
|---|---|---|
| Who the patient is, contact details, and what was examined and done has to be in the record. There has to be a formal process for consent | [Norms and Standards, regulation 6](https://www.acts.co.za/national-health/n67_6__user_health_records_and) | "Who is it", "Explain and agree" and "Sign the note" are locked |
| Records say who wrote them and when, with written proof of consent where it is needed | [HPCSA on booklet 9](https://www.hpcsa-blogs.co.za/?p=5329) | Name and time at each step. Lines are only added |
| Over 12 a child may agree to a treatment if mature enough. For an operation a parent or guardian has to assist. Under 12 the parent decides | [Children's Act, section 129](https://www.acts.co.za/childrens/129_consent_to_medical_treatment_and_surgical_operation.php) | Under 12 the patient cannot sign. From 12 to 17 a hint. **The program cannot judge if somebody is mature, and does not ask for a second signature** |

## Leaders, part 4
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| SafetyCulture | [Questions that must be answered, a photo as proof](https://help.safetyculture.com/005959), also without internet | Ahead: conditions, offline, thousands of templates. Not made for the visit of a patient |
| Luma Health, USA | [Builder for messages and tasks around the visit](https://go.lumahealth.io/patient-success-platform/novel-workflows/) | Ahead: conditions and connections to many systems |
| Mazecare | [Builder without code, with the way of the patient live on a board](https://mazecare-website.pages.dev/products/ai-modules/providers/ai-workflow-builder) | Closest to us. Ahead: conditions |
| GoodX, South Africa | [Own states in the diary](https://goodx.co.za/?p=472) | A state says where somebody is, not what has to be done |

What we did not find on these pages: steps for safety that nobody can take out, with the reason next to them, and a way that lets urgent people pass by itself.

**Our score, own judgement, minimum 9:** building a way 9, locked steps 9 by rule and test, versions 9, board 9, privacy 9, look 9. Rules per step **8, below our minimum**: no conditions. Signature and consent **7**: no lawyer has read it, and no second signature for operations from 12 to 17. Without internet **2**: not possible yet.

## Sprint 8 as a whole
Four parts are built. **"Finished when" is not reached:** no real AI service is connected, so nobody has accepted or refused a draft. That waits for the decision where health data may be processed. All else in the plan of this sprint is there.
