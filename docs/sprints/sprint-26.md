# Sprint 26: Home safely

Started 30 December 2026. Five parts, each its own pull request. Demo: a patient goes home with medicine, transport and a plan.

| Part | What | State |
|---|---|---|
| 1 | After two days: call or message, home equipment, the next doctor gets the report (role 51) | **Done on our side. No patient and no doctor outside has used it** |
| 2 | Intensive care and end of life: hourly chart, respectful process, required papers (roles 39, 41) | **Done on our side. No ward has used it** |
| 3 | Hospital claims: stay, theatre and implants, proof pack, answers (roles 15, 48) | **Done on our side. No hospital and no medical aid has used it** |
| 4 | Safety review fixes: outside review, fix list, second security test (role 9) | Built. **The outside review itself has not happened** |
| 5 | Discharge and support staff: what holds people back, porters, meals and cleaning (roles 49, 50) | |

**Finished when** the outside safety review has no open serious point. **From others:** an independent safety reviewer.

# Part 1 (26A): after two days

Goal: nobody is alone after going home. Somebody asks, somebody looks, and the next doctor knows what was done.

## Plan and decisions, part 1

1. **The hospital writes when and what it asks.** Days, number of calls and every question. A doctor who did not write it signs. "Two days" is only the name in our plan, not a rule of ours.
2. **In the app, or by phone.** Whoever has the app and a page for home gets one message in the daytime. From the next morning, or without the app, a person calls.
3. **An answer that worries does not wait for us.** The patient reads "Please call now" at once, with the numbers of the page for home. "I do not know" worries too, where the hospital said that an answer matters.
4. **A doctor has to look at it.** A call does not make a worry go away. It stays on top until a doctor has written what happens.
5. **Never "all is well".** The page says that somebody was asked, never how somebody is.
6. **Things for the home:** what, from whom, until when, is it there, was it shown, when does it go back. Nothing is ordered by itself, and nobody is held back by the list.
7. **The report for the next doctor is another paper than the page for the patient.** A doctor writes and signs it. The medicines of the moment of the signature go in by themselves.
8. **One yes counts for one report and one named doctor.** The patient reads exactly what goes out. In the app, or at the bed and by phone with the name of whoever said it. A no is fine. A yes can be stopped at any time. A new report needs a new yes.
9. **Link and code go two ways.** 30 days, five wrong codes close it. The database refuses an open door without a yes.
10. **The hospital sees if it was read.** When not, it calls the practice. The other doctor says "I go on with the care", or asks.
11. **Very private words** (HIV, the mind, abuse, birth, addiction) are pointed out before the patient decides.
12. **Somebody has died: one place knows it.** From then on no message goes to that phone, also no bill and nothing that was waiting. Booked visits leave the diary, care programmes end, open links close, no list asks anybody to call. A mistake is taken back with a reason. No flower on that page.

Switches: `after-home` and `has-died`. Abilities as for the page for home; `RegisterPatients` for a death. Tables: `after_rules`, `after_lines`, `next_reports`, `next_doors`, `next_looks`, `next_door_links`, `patient_deaths`. Each hour from 9 to 18: `home:ask`.

## Limits, part 1

- **The page has no alarm.** An answer that worries at night waits until somebody opens the page. That is why the patient is told to call. No message goes to a doctor yet.
- The questions are in the language in which the hospital writes them. Other languages come when two people can compare them.
- Whoever has no signed page for home cannot answer in the app, and is called.
- We send no e-mail: a person copies the link.
- A doctor who also works with our program opens the same link. The report does not go into the own files there by itself.
- From 12 to 17 years nothing goes out by a link until a health lawyer has answered.
- For somebody who cannot decide: only paper, by hand.
- A death is known only in the hospital or centre where it was written down.
- When a death was a mistake, visits and programmes do not come back by themselves.
- The staff pages are on the website, not in the care app.

## Not proven, part 1

- No patient, no nurse and no doctor outside has used it. All words in the pictures are invented.
- Whether fewer people come back to hospital. Studies do not agree, see below.
- Whether practices open a link with a code, or prefer paper.

## Studies, part 1

- [Automatic call after 48 hours](https://psnet.ahrq.gov/node/37067/psn-pdf): a quarter of the people reached had something new, and half of these needed a nurse.
- [Trial with calls by nurses, 2026](https://www.jmir.org/2026//e80529): fewer visits to the emergency department soon after, but no change in how many came back to stay.
- [Tshwane, South Africa](https://repository.up.ac.za/handle/2263/52143): clinics need written feedback of hospitals. The study is called "A blank page".
- [Victoria Hospital Wynberg](https://open.uct.ac.za/handle/11427/31798): letters after a stay met 67% of the standards.

## Leaders, part 1

Public pages, 30 December 2026. We have not used these products.

| Leader | What they do | Compared with us |
|---|---|---|
| [CipherHealth](https://cipherhealth.com/products/outreach/post-discharge-follow-up) | Calls and messages by itself within hours, questions, risks go to the team | **Far ahead: many hospitals, own numbers about fewer returns.** Ours sends one message and leaves calls to people |
| [Penn Medicine Connects](https://pennmedicine.org/news/internal-newsletters/system-news/2022/march/when-inpatients-go-home-the-penn-medicine-connects-post-discharge-program-ensures-theyre-not-alone) | Every patient of six hospitals gets a call within a day, a nurse follows up | Ahead: real, with a team behind it |
| [EpicCare Link](https://www.mountsinai.org/ms-connect/epic-care) | Doctors outside read the files of their patients | Ahead: the whole file. A practice has to sign up first. Ours needs no account, and shows one report only |

## To ask, part 1

1. Which hospital gives us its questions, and who signs them?
2. Who looks at worrying answers in the evening and at the weekend? Should a message go to that person?
3. Health lawyer: is the yes to the next doctor right like this, also for children, and for somebody who cannot decide?
4. Three practices: link with a code, or paper?
5. Who may write down that somebody has died: only reception, or nurses too?

# Part 2 (26B): intensive care and end of life

Goal: a ward sees every hour of somebody who is very ill, everybody at the bed knows what this person wishes, and after a death nothing is forgotten and nobody is hurried.

## Plan and decisions, part 2

1. **The hospital writes its own lines by the hour**, how often, and what goes in or comes out. A doctor who did not write them signs.
2. **What the ward measured already stands beside it.** Nobody types a blood pressure twice.
3. **An hour nobody wrote stays empty, and says so.** Nothing is filled in.
4. **The sums add only what was written.** The page says when hours are missing or when units are not the same.
5. **No limits, no warning colours, no alarm.** We know no right number for a patient.
6. **A corrected line stays readable,** with a reason and a name.
7. **A running chart goes on with the sheet it began with,** also when the hospital signs a new one.
8. **Whoever writes sees the name of the patient above the form.**
9. **Wishes in the person's own words,** with who said it. An older wish stays readable.
10. **A decision counts only when a second doctor agrees.** It says what was decided and what goes on, with whom it was talked about, and until when to look again. Everybody at the bed can take it away at once.
11. **"Nothing is written" means only that.** The page then says: ask the doctor.
12. **When somebody has died:** the time and who said it, the steps and papers of the hospital, what this person wished, things we still keep, and who takes over. Two people read name and band before that.
13. **No tiles, no charts and no count of deaths.** No flower. Nothing goes to a family by itself.

Switches: `hour-chart` and `last-days`. Tables: `care_sheets`, `hour_charts`, `hour_lines`, `care_words`, `last_steps`, all only added to. Reading and writing as for the nurses of a ward, decisions and signatures as for the round. Demo: `--nurse --close`.

## Limits, part 2

- **Monitors, pumps and breathing machines of a ward are not connected.** Numbers are typed.
- Wishes and decisions do not go over to the next stay.
- A decision is not shown in the theatre, in the emergency or in the care app.
- The official forms are filled in on paper. We did not copy or invent them.
- A patient cannot write wishes in the app. They stand in "download my data".
- The staff pages are on the website, not in the care app.
- The second person at the handover does not sign in.

## Not proven, part 2

- No ward, no doctor and no family has used it. All lines, wishes and steps in the pictures are invented.
- Whether writing is quicker than on the big paper of an intensive care ward.
- Whether the page fits the law. A health lawyer has not read it.

## Rules and studies, part 2

- [HPCSA Booklet 7, 2023](https://knowledgehub.health.gov.za/system/files/2024-06/Booklet_7-Guidelines_withholding_andwithdrawing_treatment_FINAL_%20March2023.pdf), changed in [November 2025](https://bowmanslaw.com/insights/south-africa-updates-to-the-health-professions-council-ethical-guidelines/). A patient may now name somebody who speaks for them. Our page has a place for that name. It does not check a right.
- [Finding such papers in an emergency](https://pmc.ncbi.nlm.nih.gov/articles/PMC9199955): why the decision stands on top of each page of the stay.
- [Staff in England about their paper form, 2026](https://www.nottingham.ac.uk/emran/documents/issue58-emran-sept2026-respect-qualitative-wiecek.pdf): they want it on the computer first of all.

## Leaders, part 2

Public pages, 30 December 2026. We have not used these products.

| Leader | What they do | Compared with us |
|---|---|---|
| [Philips IntelliSpace Critical Care](https://www.usa.philips.com/healthcare/product/HCNOCTN332/intellispace-critical-care-and-anesthesia-information-system) | One sheet with numbers straight from monitors, pumps, breathing machines and the laboratory, and help with decisions | **Far ahead: machines are connected, real wards use it.** Ours is typed by hand |
| [Epic](https://pmc.ncbi.nlm.nih.gov/articles/PMC9199955) | A column that is always there shows what matters about a patient | Ahead: everywhere in the hospital. Ours only on the pages of the stay |
| [ReSPECT in Leeds](https://pmc.ncbi.nlm.nih.gov/articles/PMC8313194) | Digital plans, used for many patients, with studies | Ahead: proven in use. Ours needs a second doctor, and keeps a wish and a decision apart |

## To ask, part 2

1. Which intensive care ward gives us its sheet, and who signs it?
2. Health lawyer: is it right that two doctors are needed, and what counts for children and for somebody who cannot decide?
3. Should wishes go over to the next stay, and who looks at them again?
4. Which official papers does a hospital in each province need after a death?
5. Which monitors does the pilot ward have? A link needs an answer from SAHPRA first.

# Part 3 (26C): the claim of a stay

Goal: the hospital sends a claim for a whole stay that fits, knows which papers are there before anybody asks, and sees which part was not paid.

## What was wrong before

A bill of a stay became a claim, but nobody could finish it: no doctor stands on such a bill, and things on the price list of a stay had no place for a code. The days to send it were counted from the bill, and not from the end of the stay. All three are repaired.

## Plan and decisions, part 3

1. **Same way as every other claim.** Codes, checks, sending, answers and letters stay where they are. This part adds only what a stay needs more.
2. **The case manager names the doctor who answers for the codes.** Only a doctor of the wards or somebody who operates. Another doctor confirms again.
3. **Surgeons, ward doctors and anaesthetists can confirm codes now,** only on claims that carry their name.
4. **The hospital types its codes for stays once.** We deliver none.
5. **The page compares, and knows no rule.** Days against the yes, the number of the yes, open questions, notes without a signature, things in the body without a line on the bill, goods of a vendor that are not settled, and what was written down after the bill. All of these warn. Only a missing doctor and a missing code stop.
6. **Papers are ready before anybody asks:** days of the stay, times in the theatre, what stays in the body with batch and serial number, the signed note of one operation, the signed report after the stay.
7. **The doctor reads the paper before the release.** If it has changed since then, it is shown again. Then the patient says yes, as before.
8. **Whoever has died cannot say yes, and the desk cannot say it for them.**
9. **The answer by part:** nights, time in the theatre, what stays in the body, the rest. The reason stands there in their words.
10. **The case manager sees no code, no kind of operation and no words of a note.**

Switch: `stay-claims`, needs `claims` and `stay-final`. Ability: `SeeStayClaims`. Table: `stay_codes`. Demo: `--stay-claims`.

## Limits, part 3

- **No medical aid is connected.** Sending goes by hand, or through our own test service.
- One claim for one stay. A claim in the middle of a long stay is not possible.
- The codes of the illness count for the whole claim, not for one line.
- The invoice of a vendor cannot be added as a file yet. The page only says if it is settled.
- Doctors with their own practice send their own claims.
- Claims that were made before this part keep their old last day.
- A paper of the laboratory or a picture is not made by itself. One test result can be released as before.
- The staff pages are on the website, not in the care app.

## Not proven, part 3

- No case manager, no doctor and no medical aid has used it. All names, codes and answers in the pictures are invented.
- Whether a medical aid takes these papers in this form.
- Whether fewer claims come back. We do not promise it.

## Why this matters here

- [Supreme Court of Appeal, 2015](https://lawlibrary.org.za/akn/za/judgment/zasca/2015/161): a medical aid saw only from the hospital's account that something was fitted, and the code on it was for another kind.
- [Rules for injuries at work](https://www.acts.co.za/compensation/n4571_private_hospitals_per_d_): the invoice of the supplier with the name of the maker belongs to the bill.
- [News24](https://www.news24.com/business/money/medical-schemes-what-you-need-to-know-about-pre-authorisation-20240922): a yes before the stay is no promise to pay. The page says the same.

## Leaders, part 3

Public pages, 30 December 2026. We have not used these products.

| Leader | What they do | Compared with us |
|---|---|---|
| [Waystar](https://waystar.com/clients-partners/health-systems-hospitals), USA | Works beside large hospital systems, sends claims, and looks before the bill for what does not fit in the notes | **Far ahead: connected to payers, and used by large hospitals** |
| [Experian ClaimSource](https://experian.com/blogs/healthcare/2019/02/reduce-claim-denial-rates), USA | Own checks inside Epic. Writes that one hospital reached 99% accepted claims | Ahead: a real number. We have none |

**Their gap, as far as we read:** these pages do not say that a patient agrees before a paper about health leaves.

## To ask, part 3

1. Which case manager looks at the checks for two hours: what is missing, what is wrong?
2. Does a medical aid want the invoice of the vendor with each claim?
3. Health lawyer: who may agree when somebody has died?
4. Do long stays need a claim in the middle, and how often?
5. May the bill name a ward such as "Ward for the mind"? Or should the price list use neutral names?

---

# Part 4: safety review

**Nobody from outside has looked at this program yet.** This part makes it possible, and repairs what our own second test has found.

## What we built

| Page | For whom | What it does |
|---|---|---|
| Safety review | HQ, compliance and super admin (role 9) | Asks somebody from outside, shows what was found, what is repaired, and what waits for a second look |
| `/reviewer` | One person from outside, without an account | Reads our list of dangers, weak places first. Writes down what is not safe. Says later if it is good |
| Launch | HQ | Two new lines that the program checks itself: somebody from outside has finished within a year, and no serious point is open |

## Rules

1. What somebody from outside has found, only somebody from outside closes.
2. What we found ourselves, a second person of HQ closes, never who repaired it.
3. Something serious cannot wait. Something smaller can, with a reason and a day.
4. Only the person from outside can say that the review is finished. HQ has no such button, and the demo never makes one up.
5. Nothing that was written down can be changed or deleted.

## Second security test

See `docs/safety/security-test.md`. More than 5,000 senseless requests against our own program: about 40 error pages found, all repaired. No data of another person came out.

**For people who write the program:** words now pass `ReadableWords` first. A list where one word belongs is answered with 400 through `WrongShape`.

**Database, only added:** `safety_reviews`, `review_points`, `review_lines`. **API v1:** nothing changed. **No switch:** this is about the program and not about how a centre works.

## Not in this part

- The review itself. It needs a person and costs money.
- A test by a security company, on the real hosting.
- A message when something new is written down. HQ sees it as a number in the menu.
- A file such as a picture beside a finding.

- Our list of dangers is old in places: some early lines still say "comes in sprint 3" though it is built. Each has to be read again before somebody from outside gets it.

## Not proven, part 4

- That a person who knows clinical safety can work with this page. Nobody has tried it.
- That our list of dangers is whole. That is just what somebody from outside should say.
- That our test finds what an attacker finds.

## Leaders, part 4

Public pages, 30 December 2026.

| Who | What they do | Compared with us |
|---|---|---|
| [England, rules for makers](https://england.nhs.uk/long-read/national-review-of-clinical-risk-management-standardsdcb0129-and-dcb0160-supporting-information/) | A maker needs a named person for clinical safety, and papers about risks | Ahead: they have the person. We have the list and the page |
| [Cohere Health with HackerOne](https://www.hackerone.com/blog/continuous-security-validation-cohere-health), USA | Tests by plan, and people from outside who look all year | **Far ahead: real people from outside** |
| Large hospital programs, USA | [Contracts kept customers from speaking about faults](https://medcitynews.com/?p=70521) (2015). A rule of 2020 limits that, but [the doctors' association](https://www.ama-assn.org/system/files/regulatory-myths-ehr-gag-clauses.pdf) saw little change by 2023 | Our weak places stand first on the page |

## To ask, part 4

1. Who looks at the safety of care: a doctor or nurse who knows safety of programs, and who does not work for us?
2. Which company tests the security, once the test system runs on your hosting?
3. Is a review once a year enough, or after each large change?
