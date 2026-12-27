# Sprint 15: Claims, FHIR and the outside team

Started 27 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | What the patient pays: likely cost before the visit, where the claim is, own part by link (role 51) | **Done on our side. No patient has used it, and no real money has moved** |
| 2 | Paramedic and emergency summary: record with one hand, a reason to open, hand over once (role 24) | **Done on our side. No crew and no hospital has used it. Opening without a yes stays closed** |
| 3 | Send and read answers: in groups, answers in plain words, deadlines (role 15) | **Done on our side. 20 test claims are sent and answered by our own switch. No real medical aid has answered** |
| 4 | Health data exchange: FHIR, access for each outside system, a log of every exchange | **Done on our side. No real system has connected** |
| 5 | Laboratory manager and quality: results on time, corrections, methods read by staff (roles 35, 36) | **Done on our side. No laboratory has used it** |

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

---

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| What goes in a group | Everything that is finished is chosen. One tap sends it, at most 100. Each claim is checked again, and what came up since is named and stays here | Tick each one |
| Does an answer book money | **Never.** It proposes the amount. A person types what came into the account and ticks that it was seen | Book by itself, as some leaders do. That needs a bank file that fits, sprint 17 |
| Does the patient get a bill by itself | **No.** The rest waits for a person: ask again, or the patient pays | By itself |
| Words of the answer | Four titles of ours: pays all, pays a part, pays nothing, wants to know more. **The reason stands there exactly as the medical aid sends it** | A list of reason codes: it belongs to somebody |
| Who works out the title | The program, from the amounts, not from a code | Trust the code |
| No link | The same answer is typed from the statement, line by line. Less than asked for needs a reason | Only with the link |
| When does it ask | Each hour, and with one tap | Wait for a message of the service |
| The last day to ask again | 60 days after the answer, also when a part was paid. **This is our careful reading** | Only for refused claims |
| Who is warned | Who works with claims, in the morning, 14 and 3 days before. No name stands in the message | Everybody |
| Switch | `claims-answers`, needs `claims`. Sending in a group needs `claims-link` too | |

## Part 3 in short
**Send and read answers:** send together, answers with the next step, last days, four numbers, asked for and paid per week, why they pay less, what each medical aid pays of R100, the last groups.
**One claim:** each line with the words of the medical aid, the money, the rest, answers before.
**Patient:** "The medical aid has answered. You pay nothing before the centre tells you."

**Database, only added:** `claim_answers` (what was said can never be changed), `claim_batches`, `claims.answer_id`, `claims.answer_kind`, `link_jobs.batch_id`. **Command:** `claims:carry` also collects answers. **Message:** `claims_last`. **Demo:** `demo:centre <phone> <name> --claims=<phone of a clerk> --link --answers`

**Limits:** one payment for many claims is not split yet: matching with the bank is sprint 17. No second payment for one claim through the link without a new answer. No letter of objection is written. Nothing of it is in the care app. The two warning days are the same for all centres.

**Also done:** the checks in the browser for laptop and small phone run side by side now. Medical aids in the demo have invented names, because the page shows how much each one pays.

**Not proven:** no real medical aid has answered, and a real answer will look different. Nobody who works with claims has used it.

## The law and the rules, for part 3
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| The medical aid pays within 30 days after it has the claim | [Medical Schemes Act, section 59](https://www.acts.co.za/Medical/59__charges_by_suppliers_of_service) | The day stands on the claim. After it, "call them" |
| It has 30 days to say what is wrong, and then there are 60 days to correct it. If it says nothing, it has to prove that the claim is wrong | [The HPCSA explains regulation 6](https://www.hpcsa-blogs.co.za/?p=2770) | Both days are counted. The 60 days begin with the answer, not when somebody reads it |
| Four months to send: some count from the day of the treatment, others to the end of the fourth month | [GEMS](https://provider.momentum.co.za/default.aspx?Page=9412), [Umvuzo Health](https://umvuzohealth.co.za/wordpress/wp-content/uploads/2021/06/umvuzohealth-medicalschemerules-2024.pdf) | The earlier day, so nobody is too late |

**To ask a lawyer:** do the 60 days also count when a part was paid? May the patient be asked for the rest while the centre still asks the medical aid again? How must a member be told?

## Leaders, part 3
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [GoodX](https://goodx.co.za/blog/medical-billing-software-programs-sa-2026/page/3/), South Africa | Gets the statement of the medical aid by itself, matches payments and shows what was refused | **Far ahead: real answers** |
| [Healthbridge](https://healthbridge.co.za/?p=2767), South Africa | As a service, compares the statement with the money in the bank | **Ahead: the bank is included.** Ours comes in sprint 17 |
| [CGM MEDEDI](https://www.cgm.com/zaf_en/products/mededi.html), South Africa | Answers while the patient is there, and statements to match | **Ahead for the same reason** |
| [Waystar](https://www.barchart.com/story/news/34832818/waystar-advances-ai-leadership-with-next-generation-denial-prevention-and-reimbursement-recovery-innovations), USA | Writes hundreds of objections together with AI | **Far ahead.** We write none |

**Why it matters, numbers from the USA:** [about 12% of claims were refused at first in 2025](https://www.hfma.org/revenue-cycle/denials-management/battle-of-the-bots-intensifies-over-denials/), and Waystar says that [most refused claims are never worked on again](https://waystar.com/our-platform/denial-prevention-recovery/). We found no such number for South Africa.

**Our score, own judgement, minimum 9:** one tap sends all, and nothing twice 9, each answer has one next step 9, nothing is booked or asked for by itself 9, nobody misses a last day 9, look 9. **Below our minimum:** answers of a real medical aid **0**, matched with the bank **2**, letters of objection **0**, tried by a clerk **0**.

## What we need from others, for part 3
**A person who works with claims, two hours:** the four titles, the last days, and five real statements with the names covered. **A lawyer:** the three questions above. **The owner:** the letter to MediKredit (from sprint 14), because nothing here is real before a service is chosen.

---

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Which standard | **FHIR R4**, reading only | Writing too: then a mistake of another system lands in our files |
| Who lets a system in | The owner of the centre, after a written agreement, for at most 12 months | HQ for everybody. **The data belong to the centre and its patients, not to us** |
| Whose data goes out | **Only patients who said yes to this one system**, with a tick for each kind | Everybody, unless somebody says no |
| Where does the patient say it | In the own account, website and app. Without a phone: at the desk, on paper or in words | Only on paper |
| What tells more than it seems | Medicines and the free words of a doctor are never ticked by themselves, and marked | All ticked |
| What never goes out | HIV tests, results that were not shown, closed notes, counselling, ID number, address, phone, money. Lines with words about HIV, the mind, abuse, birth and addiction | Send all, and mark it as private |
| Does the other side hear that something was held back | No. That would already tell it | Say "something is missing" |
| An allergy with such a word | **It goes out.** A missing allergy can kill | |
| From 12 to 17 years | Nothing, not with a yes from before either. **A lawyer has to say who may say yes** | The parent decides |
| How is a patient named | With a number that only this system gets. Two systems cannot compare their lists | Our own number or the ID number |
| Codes | Our own words as text, with marks of our own. **No ICD-10, SNOMED or LOINC: no licence, and we do not guess** | Match by a computer |
| The key | Shown once, only its fingerprint is kept. It gives a short key for 5 minutes | **A signed key pair is better, and what the standard prefers.** Before the first real system |
| Where the data go | Only to systems that keep them in South Africa | Abroad: POPIA section 72, with a lawyer |
| Switch | `exchange` | |

## Part 4 in short
**Settings, Systems that read here:** let one in, stop it, new key, four numbers, read and refused per day, what they read, why they got nothing and what to do. An example with an invented patient, made by the same program as a real answer.
**Patient, website and app:** who wants to read and why, choose, stop, and each time that somebody read. Also in "all my data".
**Desk:** the yes or stop of a patient without a phone, with words to say. **HQ, Data exchange:** numbers of today for each centre, no name of a system and no patient.
**For another system:** `/api/fhir/r4/{centre}` with `metadata`, `.well-known/smart-configuration`, `token`, and Patient, Observation, AllergyIntolerance, Condition, MedicationRequest, DiagnosticReport.

**Database, only added:** `exchange_systems`, `exchange_yeses`, `exchange_calls` (nobody can change a line), `exchange_states` (for HQ). **API v1, added:** `/me/systems`. **Demo:** `demo:centre <phone> <name> --letters=<phone of a patient> --exchange`

**Checked:** 69 real answers of our demo went through a free checker for FHIR R4 (`fhir.resources` 6.5) without a mistake. It checks the shape, not if another system understands it.

**Limits:** no writing, no papers or pictures (DocumentReference), no visits, no search by day. No codes, so a computer on the other side can show our words but not count with them. No ID number, so the other side matches by name and birth date. At most 500 lines of each kind. The list of words can miss something, also in isiZulu and Sesotho.

**Not proven:** no real system has connected. Nobody from outside has tested the door.

## The law and the rules, for part 4
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| The state wants one framework for exchange, in public and private health | [HNSF 2021, gazette of 21 October 2022](https://shop.acts.co.za/national-health-act-2003/n2667_notice_no__2667_of_2022.php) | FHIR. **We have not read all of it, and are not tested against it** |
| Systems for patients must be tested for the framework | [Notice of 2014](https://www.gov.za/sites/default/files/gcis_document/201409/37583gen314.pdf), about the version before | **Open: who tests, and does it already count?** |
| Health information is confidential, consent in writing | [National Health Act, section 14](https://source.acts.co.za/national-health-act-2003/14__confidentiality.php) | A yes for each system. **To ask: is a tap in the account "in writing"? Are spoken words enough?** |
| Who works with data for the centre needs a written contract | [POPIA, section 21](https://www.dataguidance.com/opinion/south-africa-overview-vendor-privacy-contracts-0) | No system without the day of the agreement. **We have no text for it** |
| New rules for health data since 6 March 2026, also about sending abroad | [Information Regulator](https://www.gov.za/sites/default/files/gcis_document/202603/54268gon7198.pdf) | Only in South Africa. **A lawyer has to say if the rest reaches us** |

## Leaders, part 4
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| CareConnect, South Africa | Six large hospital groups and medical aids shared records, with FHIR, for [5.2 million patients in 2023](https://www.businesslive.co.za/amp/bd/national/health/2023-10-25-sas-first-health-information-exchange-careconnect-links-patient-records/). [**It was closed in 2024, and its records were destroyed**](https://www.lifehealthcare.co.za/news-and-info-hub/health-information-exchange-hie-has-been-terminated/) | There is no common place in private health now, as far as we found. **We copy nothing into a middle: each centre answers itself** |
| [Epic](https://open.epic.com/Interface/FHIR), USA | Many more kinds of data, and over [500 apps that patients connected in 2025](https://open.epic.com/DesignOverview) | **Far ahead: real use, codes, writing** |
| [SMART Backend Services](https://hl7.org/fhir/smart-app-launch/backend-services.html), the standard | Systems sign with a key pair | **Ahead of our key.** We take the simpler way of the same family for now |

**Our score, own judgement, minimum 9:** no reading without a yes 9, stopped at once 9, the patient sees each time 9, plain words for the owner 9, look 9. **Below our minimum:** a real system connected **0**, codes that a computer understands **0**, signed keys **0**, tested by people from outside **0**.

## What we need from others, for part 4
**A health lawyer:** the agreement, the words of the yes, 12 to 17 years, abroad. **The owner:** is there a hospital or clinic near the pilot that wants to read? One is enough to begin. **The Department of Health:** who tests programs for the framework. **People who test security,** before the first real key.

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| What is "in time" | From the tube coming in to the first result going out, against the time that **the laboratory typed** for the test | A target from us: we have no right to invent one |
| A test without a time | Not counted, and named on the page | Count it as in time: that would be a nice lie |
| One late of 300 | 99%, never 100% | Round it |
| The slow ones | The middle one, and the time in which 9 of 10 are done | An average: one very late tube hides everything |
| What becomes a repair | A person decides, from the list of what went wrong | A task for each mistake by itself: then nobody reads them |
| When is it repaired | A cause, a change, proof in words, and **somebody else** says that it is enough. The database refuses the same person too | Tick it off yourself |
| Does the program say that it worked | No. It shows the same count before and after, and says when that is too few | A green light from the program |
| Methods | The laboratory writes them or adds a PDF. **We deliver none, and copy no standard** | Ready ones: a wrong step would be our mistake |
| Who approves | Never the one who wrote it, and only the text that this person had open | The last click counts |
| A new version | Counts from the approval. Everybody reads again | Only mail it |
| Not read, or the last day has passed | Shown beside the test. **Nobody is stopped** | Block the test: a patient would wait for a tick |
| Who has to read | Everybody of the laboratory, and whoever typed this test in 90 days | Only a list by hand |
| Names | Tubes have a code. No patient stands on these pages or on the paper | Show the name: nobody needs it here |

## Part 5 in short
**Lab quality (roles 35 and 36, owner, practice manager, pathologist):** in time with the change to the month before, late now and with whom, corrections and if the care team has read the new result, failed machine checks and refused tubes in one card, weeks, hours, days, each test, causes, repairs.
**A repair:** why, what we change, proof, closed by a second person, before and after in numbers, a history that nobody can change.
**Methods:** versions, approval, last day, PDF, read and understood, who has not. On the laboratory page and beside the test for the person who does it.
**For an inspector:** a paper for up to a year, to print or save. It says that it is no certificate.

**Database, only added:** `lab_fixes`, `lab_fix_lines`, `lab_methods`, `lab_method_versions`, `lab_method_reads`. **API:** nothing changed. **Switch:** `lab-quality`. **Demo:** `demo:centre <phone> <name> --lab-quality=<phone of the quality lead>`

**Limits:** no comparison with other laboratories (outside quality tests), no charts with control rules for machines, no check of what a person can do (competence), no plan for inspections. The name and the tests of a method change at once, only its text waits for approval. Not in the care app. The backup check does not count the PDFs.

**Not proven:** no laboratory has worked with it, and no inspector has seen the paper.

## The law and the rules, for part 5
Read on 27 December 2026. A quality lead has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Only SANAS accredits in South Africa | [Act 19 of 2006](https://www.gov.za/sites/default/files/gcis_document/201409/a19-060.pdf) | We claim nothing, and the paper says so |
| Accreditation of a medical laboratory is a free choice here | [University of Johannesburg, a study](https://ujcontent.uj.ac.za/esploro/outputs/journalArticle/An-overview-of-medical-diagnostic-laboratories/9911452907691) | **To ask: do medical aids want it all the same?** |
| ISO 15189 is the standard for medical laboratories | It has to be bought | Used only for the subjects: time, corrections, documents. **No sentence copied. Not compared line by line** |
| Work in a laboratory belongs to registered people | [Regulations on medical technology](https://www.gov.za/sites/default/files/gcis_document/201409/275010.pdf) | Roles, and a second person for each result since sprint 11. **We do not check the register** |
| Rules under the National Health Act only for laboratories | We searched and found none that we can name | **Open, for a lawyer or quality lead** |

## Leaders, part 5
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| NHLS, South Africa | A [screen with a target per test](https://pmc.ncbi.nlm.nih.gov/articles/PMC7203318), the share in time, and the time of 75 of 100. More than [100 laboratories accredited](https://aslm.org/the-south-african-national-health-laboratory-service-celebrates-over-100-accredited-laboratories/) | **Far ahead in real use.** Same idea of numbers. We found no repair with a second person on the same screen |
| [MediaLab](https://medialabinc.net/document_control_laboratory.aspx), USA | Methods, signatures, reminders, inspection lists, competence, [mistakes linked to methods](https://medialabinc.net/iqe-for-laboratories) | **Ahead: competence and inspection lists.** It stands beside the laboratory program. Ours is the same program |
| [Qualtrax](https://slashdot.org/software/comparison/MediaLab-Document-Control-vs-Qualtrax/), USA | Documents, audits, corrective actions, training | **Ahead: audits, comparing versions** |
| [LabLynx](https://sourceforge.net/software/product/LabLynx), USA | Laboratory program with a quality module and time numbers | Closest to us. **Ahead: years of real use** |

**Our score, own judgement, minimum 9:** late now and with whom 9, repair with proof and a second person 9, reading of methods 9, paper for an inspector 9, look 9. **Below our minimum:** used by a real laboratory **0**, looked at by an inspector **0**, competence of staff **0**, outside quality tests **0**.

## What we need from others, for part 5
**A quality lead of a laboratory, two hours:** are these the right numbers, and what does an inspector ask that is not on the paper? **A laboratory of the pilot:** its own times and methods. **The owner:** who buys ISO 15189, if we want to compare line by line?

## Looking back at sprint 15
**Finished when:** clean claims pass the test of the switch. **Reached with our own test switch:** 20 claims went out, and each got an answer. **Not reached with a real switch:** we have no test access yet.

| Part | Works in tests | Waits for |
|---|---|---|
| 1 Likely cost, own part | Yes | Payment contract, three medical aids |
| 2 Paramedic | Yes, opening without a yes stays closed | A paramedic, a health lawyer |
| 3 Answers of medical aids | Yes, with our own switch | Test access, a claims person |
| 4 Exchange | Yes, 69 answers with the right shape | A partner, a lawyer, a security test |
| 5 Laboratory quality | Yes | A laboratory |

**Learned:** the pictures found mistakes that the tests did not see, in parts 3, 4 and 5. We keep looking at each one.
