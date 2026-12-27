# Sprint 15: Claims, FHIR and the outside team

Started 27 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | What the patient pays: likely cost before the visit, where the claim is, own part by link (role 51) | **Done on our side. No patient has used it, and no real money has moved** |
| 2 | Paramedic and emergency summary: record with one hand, a reason to open, hand over once (role 24) | Next |
| 3 | Send and read answers: in groups, answers in plain words, deadlines (role 15) | Open |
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
