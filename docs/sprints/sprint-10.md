# Sprint 10: Programmes, specialists and finance

Started 26 December 2026. Five parts, each its own pull request.

**Aim.** Nobody who needs regular care is forgotten, more professions can work here, the month can be closed, and reception goes on without internet.

| Part | What | State |
|---|---|---|
| 1 | Care programmes: pregnancy, after the birth, vaccines, blood pressure, blood sugar. Kind reminders. A list for who helps at home (roles 22, 53) | **Done. Closed until an adviser and a lawyer have answered** |
| 2 | Dentist, optometrist, therapist: tooth chart, eye test and glasses, exercises and progress (roles 25, 26, 27) | Next |
| 3 | Centre finance: shares of doctors, costs and bank matching, close the month (role 16) | Open |
| 4 | Works without internet: reception, no double entries, each page under 1 second (role 13) | Open |
| 5 | Laboratory start: orders and labels, tracking of samples (role 30) | Open |

**Finished when** reception works 2 hours without internet, and no record is lost or double. **From others:** the content of the programmes, approved by advisers.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Where do the days come from | Only from public papers of South Africa. Each programme names its paper and version on the page | Our own ideas: we are no doctors |
| May it be used | Draft. On the live system nothing can start until a doctor or nurse has approved this version in writing | A warning that people tap away |
| Who puts somebody on a programme | A person of the care team, after a yes. Never the computer from a diagnosis or a value | Suggestions: later, with an adviser |
| Who says yes | From 12 years the patient, with the judgement of the care team. Under 12 a parent or guardian. Somebody else: with a written reason | |
| Reminders | Two for one step at most: when its time begins, and once when it is over. Then a person calls. Nothing if a visit is booked | More messages: people turn them off |
| The words | "It is time to plan the next visit." No programme, no child, no reason, no blame | "Your baby needs vaccines": clear, but a phone lies on the kitchen table |
| Pregnancy | Reminders and app are off at first. Somebody asks who else reads the phone | On, like the others |
| A pregnancy that ends | One tap with its own reason. All messages stop, also for booked visits. The page tells the nurse which visits are booked | Cancel the visits too: perhaps she wants to come |
| After a birth | The next programme is offered, and never begins by itself | By itself: wrong when the baby has died |
| A baby that came early | Counted from the day of birth. The paper says that this is no reason to wait | |
| Vaccines from before | First the Road to Health booklet is copied | Mark all as given: dangerous |
| Too early, too late | Too old: stopped, without a way around. Too early or too short after the last one: only with a reason | Only a warning |
| Not given today | Ill or no stock: a new step after a week. A no of the parent does not come back | Stays late: nobody sees what is missing |
| HPV vaccine | **Left out.** It is given at school, and the paper contradicts itself about the number of doses | Ask the adviser |
| Late | After a number of days that **we** chose: 5 to 90, by the kind of step | An adviser has to look at them |
| Best and worst nurse | No list | |
| Who may see the list at home | One person per list, by phone number, with an own yes. At most 90 days | A link: anybody can pass it on |
| Medicines at home | The patient's own words, or copied from the own passport. We check nothing, and say so | Times from the prescription: later, with a pharmacist |

## Part 1
**Centre, Programmes** (care team): who needs a call, who is due and late, last call, next 8 weeks, done in time, patients per programme. **A programme:** steps, write down, move, leave out, take back, call, messages on and off, end, and a list of what happened.
**Vaccines:** each one with "given now" and its batch, "stands in the booklet" and its day, or "not given" and why. From the own shelf if there is one.
**Patient (website and app), What comes next:** the next three steps in simple words, and book.
**Help at home:** a patient makes a list on the website, sees what is done, closes it. Who helps ticks it on the website or in the patient app, **also without internet**, and sees when to call for help.
**Care app:** who to call, and what came of it. **Reports:** care in time per month, with the safe number of 10.

**Switches:** `programmes`, `home-care`. Off: pages closed and no reminder. Lists at home that somebody works with go on until their last day.
**Database, only added:** care_plans, care_plan_steps, care_plan_lines (nobody can change a line), home_helps, home_tasks, home_ticks (nobody can change a line). **API v1, added:** `/me/care`, `/me/home...`, `/programmes`. **Messages, added:** `care_next`, `home_help`. **Scheduler:** `care:remind` 10:20.

**Limits:** programmes only for a pregnancy without known risks. No growth chart, no tuberculosis, HIV or asthma. No BCG or other day from a hospital comes by itself. What was done is written down on the website, not in the care app. A list at home is made on the website, not in the app. A list has no photo of a medicine, no reminder at the time of the day, and no link to the prescription. The clinic does not see the list at home. The words are only in English. Nothing goes to the register of the government.

**Not proven:** no nurse, mother or home carer has used it. No real phone was used. **No medical person has read the rules.** The numbers in the previews are invented.

**Demo:** `demo:centre … --programmes`, `demo:centre … --family=PHONE`, `demo:home PATIENT HELPER`.

## Where the days come from
Read on 26 December 2026. **An adviser has to compare every step.**

| Programme | Paper | What it says |
|---|---|---|
| Vaccines | [Primary care guidelines, chapter 13, version 1.1, 6 December 2024](https://health.gov.za/wp-content/uploads/2025/01/Primary-Healthcare-Chapter-13-Immunisation-with-supporting-NEMLC-report-update-Version-1.1-6-December-2024.pdf) | Birth, 6, 10 and 14 weeks, 6, 9, 12 and 18 months, 6 and 12 years. Rotavirus never after 24 weeks, polio drops not from 6 months on. Measles and rubella alone until 9 months |
| Pregnancy | [Maternal and perinatal guidelines, fifth edition 2024, page 41](https://knowledgehub.health.gov.za/system/files/elibdownloads/2026-07/Intergrated%20Martenal%20and%20Perinatal%20Care%20Guidelines%2003%20September%202024.pdf) | Back at about 20, 26, 30, 34, 36, 38 and 40 weeks, at 41 weeks to the hospital |
| After the birth | [Roadmap for the first 1000 days, 2019](https://www.up.ac.za/media/shared/717/Child%20PIP/Clinical%20Guidelines/roadmap-for-maternal-and-child-health-package-for-first-1000-days_south-africa_2019.zp235416.pdf) | 3 to 6 days, and 6 weeks. **We read only its list of contents** |
| Blood pressure | [Primary care guidelines, chapter 4, version 1.0, 14 August 2026](https://www.health.gov.za/wp-content/uploads/2026/08/Primary-Healthcare-Chapter-4-Cardiovascular-Conditions-with-supporting-NEMLC-Report-2025-9-Review-Version-1.0-14-August-2026.pdf) | Each month until steady, then every 3 to 6 months. Sugar and urine once a year |
| Blood sugar | [Primary care guidelines, chapter 9, 21 July 2025](https://www.health.gov.za/wp-content/uploads/2025/08/Primary-Healthcare-Chapter-9-Endocrine-Conditions-with-supporting-NEMLC-report-21-July-2025.pdf) | HbA1c every 3 to 6 months while treatment changes, then once a year. Eyes, feet and kidneys once a year. **How often to visit is not in it** |

## The law, for part 1
**A lawyer has to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| From 12 years a child can agree to treatment alone, if mature enough | [Children's Act, section 129, explained](https://pmc.ncbi.nlm.nih.gov/articles/PMC5093956/) | The page asks who said yes. The care team judges if the child understands |
| Nobody has said how to test that | [Article on section 129](https://core.ac.uk/download/80898443.pdf) | We do not pretend to: no test on the page |
| Who works for a centre keeps data secret, and works only with its knowledge | [POPIA, section 20, in short](https://www.linklaters.com/Insights/Data-Protected/Data-Protected---South-Africa) | HQ sees no programme |

## Leaders, part 1
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| MomConnect, South Africa | [Messages for mothers until the child is two, with a helpdesk](https://health.gov.za/momconnect) | **Far ahead: used in the whole country, advice, people who answer** |
| APL-Imms, London | [Lists all children under five whose vaccines are due or late](https://www.qmul.ac.uk/ceg/software-tools/apl-imms/) | Ahead: used by real practices, whole list of a practice at once |
| Birdie, United Kingdom | [App for carers with tasks, medicines and notes, works without internet](https://apps.apple.com/app/id1254394392) | **Ahead: over 50,000 carers, medicines, alarms to an office** |
| Studies | Text messages [bring somewhat more people back for vaccines: 1.09 times](https://health.comminit.com/content/mobile-phone-text-message-reminders-improve-vaccination-uptake-systematic-review-and-meta). After a loss, programmes [went on writing about the baby](https://pmc.ncbi.nlm.nih.gov/articles/pmid/29222078) | Why a person calls after two messages, and why ending is one tap |

What we did not find on these pages: one tap that silences also the booked visits after a loss, and a paper of the government behind each day on the page.

**Our score, own judgement, minimum 9:** nobody is forgotten 9, silence after a loss 9, privacy on a shared phone 9, vaccines with batch and catch-up 9 for the rules in the paper, list at home without internet 9, look 9. **Below our minimum:** medical content **3** (no adviser has read it), number of programmes **5**, medicines at home **4** (nobody checks them), advice for mothers **1**, care app **6** (calls only), growth chart **0**.
