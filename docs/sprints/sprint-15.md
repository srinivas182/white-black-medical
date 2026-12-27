# Sprint 15: Claims, FHIR and the outside team

Started 27 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | What the patient pays: likely cost before the visit, where the claim is, own part by link (role 51) | **Done on our side. No patient has used it, and no real money has moved** |
| 2 | Paramedic and emergency summary: record with one hand, a reason to open, hand over once (role 24) | **Done on our side. No crew and no hospital has used it. Opening without a yes stays closed** |
| 3 | Send and read answers: in groups, answers in plain words, deadlines (role 15) | Next |
| 4 | Health data exchange: FHIR, access for each outside system, a log of every exchange | Open |
| 5 | Laboratory manager and quality: results on time, corrections, methods read by staff (roles 35, 36) | Open |

**Finished when** clean claims pass the test of the switch. **From others:** the three main medical aids of the pilot, and test access to a claims switch.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| What is the likely cost | The price of this centre for this doctor and day, and what the medical aid said is left. **Only the visit** | A sum with tests and medicines: nobody knows them before |
| How sure does it sound | "Likely, not promised", with the most it can be | One number: people take it as a promise |
| How old may the answer of the medical aid be | 7 days, our own choice. The page says the day | Longer: the money can be used up |
| No price set | "Ask the centre" | Leave it out: then nobody knows that it costs something |
| What was shown | Kept for each booking, and nobody can change it | Only show it |
| Claim runs | **The patient pays nothing now.** No link, no message, no amount | Pay all first and get it back: many centres do this. **The centre can close the claim, then the patient pays all** |
| Who says what the own part is | A person at the desk, with one of five reasons | The program, from the answer of the medical aid. **That comes with part 3, as a proposal** |
| Illnesses that have to be paid in full | A tick before every own part: "I have thought of this" | Our own list: it would be a list of codes without a licence |
| Where the money goes | Straight to the account of the centre, through its own payment service. We take no share | |
| Questions about money | To the desk, under the bill. At most 3 in a row | To the doctor |
| Bills of a child from 12 | Not in the account of a parent. Who pays gets the message, without a name | Show the amount only: the day and the centre already say something |
| Switch | `patient-money` | |

## Part 1 in short
**Patient, website and app:** the likely cost while booking and on the visit. My bills with what to pay now. One bill with one plain sentence, four steps of the claim, what stands on it, pay, ask.
**Desk, What patients pay:** questions, bills where the medical aid paid a part and nobody has decided, who still pays and since when, eight weeks asked for and paid. On a bill: write the own part, send it, take it back, answer. On a visit: the likely cost, and what the patient saw.

**Database, only added:** `visit_costs` and `bill_talks` (nobody can change a line), `own_parts` (one counts for each bill). **API v1, added:** `/me/money` with one bill, `ask` and `pay`; `costs` while booking; `cost` and `bill` in a visit; `money` in `/me/people`. **Demo:** `demo:centre <phone> <name> --money=<phone of a patient>`.

**Limits:** no cost of tests, medicines or treatment. The desk does not see the likely cost while it books, only on the page of the visit. No paying in parts. No discount for paying early. The own part is typed by a person. A centre without the claims switch has no claim to follow: there the patient sees the open amount. No page for this in the care app. The texts can be translated, and two people have to check each one.

**Found by our tests and repaired:** the page for booking stopped for families that already had a file at the centre. Writing an own part tried to lock a bill, which our database does not allow, so it failed.

**Not proven:** no patient has read it. Nobody has measured how close the likely cost is to the real one. No real payment service has taken an own part.

## The law and the rules, for part 1
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Tell a person what each choice costs, in a language that this person understands | [National Health Act, section 6](https://www.acts.co.za/national-health/6__user_to_have_full_knowledge) | Before the booking, in simple words. **It does not replace the talk about treatment** |
| Costs in writing, and confirmed by the patient | [Advice of the HPCSA](https://www.hpcsa-blogs.co.za/?p=3207) | What was shown is kept. **We do not ask for a signature** |
| Not more than an estimate, unless the person agreed | [Consumer Protection Act, section 15](https://www.acts.co.za/consumer-protection/15_pre_authorisation_of_repair_or_maintenance_services). It is about repair and maintenance | The most is always named. **To ask: does it count for a doctor?** |
| Some illnesses and every emergency are paid in full, without an own part, unless the patient chose another provider | [Medical Schemes Act, regulation 8](https://www.acts.co.za/medical-/r1262_8__prescribed_minimum_benefits.php) | A tick before every own part. **The program does not know the illness** |

**To ask a lawyer:** is our likely cost an estimate in the sense of the law? May the patient be asked for the whole bill first, when a claim is possible? How long do we keep what was shown?

## Leaders, part 1
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Epic](https://epic.com/software/patient-financial-experience), USA | An estimate from the real contract with the insurer, and pay by text message | **Far ahead:** it knows the contracts, and it counts treatment too |
| [Study at Sutter Health](https://pmc.ncbi.nlm.nih.gov/articles/PMC6991301), USA | A tool for the cost was right in about 84 of 100 cases | **They measured it. We have not** |
| [Discovery Health Pay](https://www.discovery.co.za/medical-aid/health-pay), South Africa | The own part leaves the bank account of the member by itself | **Ahead: no tap at all.** Only with its own bank and medical aid. Ours works with every one |
| [CGM](https://www.cgm.com/zaf_en/magazine/articles/simple-finance-management-makes-cents-to-your-healthcare-practice.html), South Africa | Pay what is left by SMS, link or QR code | The same. **They do it with real money** |

**Our score, own judgement, minimum 9:** plain words on where a claim is 9, asks for nothing too early 9, honest about what is not sure 9, question to the desk 9, look 9. **Below our minimum:** cost of treatment and tests **0**, knows by itself what has to be paid in full **0**, measured against real bills **0**, tried by patients **0**.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| How does a crew get the summary | **A card that the patient made before**, with a number of 12 digits and a code to scan | Search by name or ID: that is opening without a yes. **Closed until a health lawyer has confirmed the rule** |
| Who writes the card | The patient, line by line. What stands in the passport is only offered | Fill it from the files: then HIV or mental health can stand on it by itself |
| How long is it open | 1 hour, for one person and one trip. Our own choice | |
| What does the patient hear | A message without the name of a centre. In the account: who, when and why | The whole story in the message: others read phones |
| A child from 12 | The parent sees that it was opened, not where and why | |
| Does the paper carry the words | The patient chooses. Printed words help every crew, also those without our program | Only the number |
| The buttons | 19 plain words for what a person saw or did, and the values of the nurse page | A sorting system or a score: it needs a licence, a doctor, and maybe SAHPRA |
| Medicine | The crew types which, how much and how. **We suggest nothing** | A list with doses |
| A wrong tap | Taken back with another line. Both stay | Delete it |
| Without internet | The care app keeps every tap, locked, and sends it later. A trip can begin there too | |
| How is the patient handed over | Three ways: our own team, a hospital without an account by code, or by name on the phone of the crew | Paper only |
| Who confirms | A person with name, work and place, who has seen the newest line. **Never the crew itself** | A signature drawn with the finger: it proves little |
| Something arrives after that | It is taken, marked and shown on top | Refuse it: then it is lost |
| Switch | `trips` | |

## Part 2 in short
**Patient, website and app:** make the card, print it, whom to call, who opened it, a new number, delete.
**Crew, care app and website:** begin a trip with one tap, the next time as one large button, what I see, what I did, measured, words, who it is, the card, hand over, no handover.
**Team at the centre:** who is on the way and when, read, take over, put it into a file. Four numbers, how long each part takes, trips per week.
**Hospital without an account:** scan, say who you are, read, take over, print for 30 minutes.

**Database, only added:** `trips`, `trip_lines` (nobody can change a line), `trip_links`, `emergency_cards`, `emergency_looks` (nobody can change a line). Deleting an account takes the cards too. **API v1, added:** `/me/emergency`, `/centres/{centre}/trips` with `card` and `code`, `cards` in `/me/people`. **Demo:** `demo:centre <phone> <name> --trips=<phone of a paramedic> --card=<phone of a patient>`.

**Limits:** the website needs internet, the care app does not. The card cannot be opened without internet: then the words on paper help. No voice, no photo, no map, no planning of ambulances (sprint 23). Only one person writes a trip. A trip in the file is not in the passport of the patient yet. A hospital outside does not hear of lines that come later.

**Found by our tests and repaired:** the page for hospitals had a limit of 10 an hour for the whole world together. And the care app had no button for "It is this person", so a known patient was handed over as unknown.

**Not proven:** no paramedic has tapped it, not in a car, not with gloves. No real phone has kept a trip. No hospital has scanned the code.

## The law and the rules, for part 2
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| A service without consent is possible when waiting could mean death or lasting harm, and the person has not refused | [National Health Act, section 7](https://www.acts.co.za/national-health/7__consent_of_user) | It speaks about treatment. **To ask: does it also cover opening a file?** Until then closed |
| Health information is confidential: consent in writing, a court, a law, or a danger to others | [Section 14](https://source.acts.co.za/national-health-act-2003/14__confidentiality.php) | The yes on the card, with four points |
| Staff may pass it on as far as needed for a legitimate purpose, within their duties and in the interest of the person | [Section 15](https://www.acts.co.za/national_health/15__access_to_health_records) | The handover to a hospital, to one person with a name |
| Reading a file for treatment needs the yes of the person | [Section 16](https://www.acts.co.za/national-health/16__access_to_health_records_by_health_care_provider) | The card is that yes, for its own words only |
| Health data only with consent, or by health workers when care needs it | [POPIA, sections 27 and 32](https://www.cliffedekkerhofmeyr.com/en/news/publications/2022/Sector/Technology/technology-and-communications-newsletter-28-february-Vaccination-related-data-and-POPIA-Can-businesses-ask-for-vaccine-status-information.html), as a law firm explains it | Both: a yes, and only for a crew with an open trip |

**To ask a lawyer:** is the yes on the card good enough, given long before and for people whom the patient does not know? May a file be opened without it, by whom, and who checks that later? What may a parent see of a child from 12? How long do we keep trips of people who stay unknown?
**To ask a registered paramedic, two hours:** the 19 buttons, the order of the handover, and one real trip on paper beside it.

## Leaders, part 2
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [ER24](https://www.er24.co.za/en/infohub/awareness/mastering-patient-handovers-.html), South Africa | A fixed order for the spoken handover (DEMIST and SAMPLE), and a signature of the hospital | **Far ahead in real life: trained people, every day.** The page names no app. Ours has no fixed order for speaking |
| [St John](https://www.stjohn.org.nz/what-we-do/st-john-ambulance-services/for-healthcare-professionals/accessing-patient-information-hospitals/), New Zealand | A board in each hospital with every ambulance and its time, and the record afterwards | **Ahead: a whole country.** Our board shows only crews of the same centre |
| [Royal Flying Doctor Service](https://www.safetyandquality.gov.au/sites/default/files/2025-08/recognition-of-exemplar-practice-royal-flying-doctor-service-sa-nt.pdf), Australia | Records in the air, sends when there is a line, and puts it into the national record | The same idea. **They do it with real patients** |
| [Apple Medical ID](https://support.apple.com/105072) | Allergies and people to call on the locked screen, for everybody | **Ahead: every crew can read it, without any program.** It does not say who looked. We tell patients to fill it in too |

**What a study says:** [175 crew members in Gauteng](https://pmc.ncbi.nlm.nih.gov/articles/PMC6543073) put blood pressure first (73%), then the kind and the place of injuries, pulse and breaths. Our page has the values. Injuries are only words, and the question asks for them.

**Our score, own judgement, minimum 9:** one tap with its time 9, goes on without internet 9, the patient decides what stands on the card 9, handed over once to a name 9, look 9. **Below our minimum:** opening without a card **0** (closed on purpose), injuries on a picture of the body **0**, every hospital sees who comes **2**, tried by crews **0**.

