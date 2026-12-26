# Sprint 10: Programmes, specialists and finance

Started 26 December 2026. Five parts, each its own pull request.

**Aim.** Nobody who needs regular care is forgotten, more professions can work here, the month can be closed, and reception goes on without internet.

| Part | What | State |
|---|---|---|
| 1 | Care programmes: pregnancy, after the birth, vaccines, blood pressure, blood sugar. Kind reminders. A list for who helps at home (roles 22, 53) | **Done. Closed until an adviser and a lawyer have answered** |
| 2 | Dentist, optometrist, therapist: tooth chart, eye test and glasses, exercises and progress (roles 25, 26, 27) | **Done. Closed until three professionals and a lawyer have answered** |
| 3 | Centre finance: shares of doctors, costs and bank matching, close the month (role 16) | **Done. Closed until an accountant and a lawyer have answered** |
| 4 | Works without internet: reception, no double entries, each page under 1 second (role 13) | **Done. A lawyer has to read what is kept on a computer** |
| 5 | Laboratory start: orders and labels, tracking of samples (role 30) | **Done. Somebody from a laboratory and a lawyer have to read it** |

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

# Part 2: dentist, optometrist, therapist

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Three programs or one | One way of working: a page with what waits, a file per patient, lines that nobody can change. Three switches, so a centre opens only what it needs | Three programs: three times the learning |
| Number of a tooth | FDI (11 to 48, milk teeth 51 to 85), the international way. The words "lower left, first big back tooth" always beside it | Letters or American numbers: shown for reading only |
| Chart on a phone | One corner of the mouth at a time, four teeth in a row, each big enough for a finger | All 32 in one row: 20 pixels each |
| A mistake in the chart | A second line takes it back, with a reason. The first stays, crossed out | Delete: forbidden for a patient record |
| A tooth that is missing, moved, or not through | Own words for each. On a missing tooth only an implant, a bridge or a denture can follow | |
| Done | The dentist types the number of the tooth again and ticks. The chart changes by itself | One tap |
| A filling on one side | Settles decay on that side only | All of the tooth |
| Price of a plan | From the own price list. Stands still for 30 days (our choice) when it is shown | Type a price by hand: then plan and bill never fit |
| Yes | To all of the plan. In the app or at the desk, with who and when. No thing without a price can be shown | Yes to parts: later |
| The bill | What is done goes to the bill of the visit by itself, at the price of the plan (since part 3) | |
| Plus and minus | Two buttons beside the number. Without one of them it is not saved | A minus typed in the box: easily forgotten |
| Strange numbers | The page asks "is this right?", and keeps that it asked. It never says what a patient needs | Block: sometimes one eye really is plus and the other minus |
| How long glasses are good | 3, 6 or 12 months from the test, never a full year | |
| Contact lenses | **Not in this part.** They need another test and other numbers | |
| Order of glasses | We write it down. We send nothing to a laboratory | A connection: later, under Settings |
| Goal of a therapy | One number with a unit, chosen by the therapist: degrees, minutes, words | Known questionnaires: many need a licence |
| Pain | The therapist sets the limit for each patient. We only compare | A limit of ours: we are no therapists |
| Exercises | Only words of the therapist. No library, no films, no advice of ours | A library with films: licence and cost |
| Code lists | None. Dental codes, tariff codes and ICD-10 need a licence first | |

## Part 2 in short
**Dentist, Teeth:** who said yes and has no visit, who waits, what is agreed in rand, work per month. **File:** chart, plan by visits with other ways, risks and price, paper to sign, all lines.
**Optometrist, Eyes:** orders that are late or wait to be measured, tests per month. **File:** newest test, second look, prescription on paper or with the signature service, orders, how the eyes change.
**Therapist, Therapy:** pain at home first, who is quiet for a week, who has no visit. **File:** way to the goal, sessions, exercises, what came from home.
**Patient (website and app), My treatment:** the plan with its price and a yes or no, exercises for today **also without internet**, glasses with the day they come.
**File of the patient:** one card each, for everybody who may read notes.

**Switches:** `teeth`, `eyes`, `therapy`. Off: pages closed, and the patient sees nothing of it.
**Database, only added:** specialist_lines, tooth_marks, eye_tests, therapy_sessions, therapy_ticks (nobody can change a line of these five), dental_plans, dental_items, glasses_scripts, glasses_orders, therapy_plans, therapy_exercises. **API v1, added:** `/me/treatment`, a yes or no to a plan, a tap on an exercise. **Messages, added:** `plan_offer`, `order_here`. **My data:** plans, glasses and exercises are in the download.

**Limits:** no pictures (X-ray, photos), no gum chart, no braces. The centre works on the website: nothing of it is in the care app. A hygienist and a dentist have the same rights. The plan does not know medical aid limits. No price for glasses. No contact lenses, no eye pressure or pictures of the eye. An optician elsewhere cannot check a prescription by code. The therapist gets no message about pain. Exercises have no pictures. Reports do not count this yet. All words are in English.

**Not proven:** no dentist, optometrist, therapist or patient has used it. No real phone was used. **Nobody of the three professions has read the words, limits and questions.** The numbers in the previews are invented.

**Demo:** `demo:centre ... --specialists`, `demo:centre ... --treated=PHONE`.

## The law, for part 2
**A lawyer has to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| Before treatment, a patient hears the choices with their benefits, risks and costs, and may refuse | [National Health Act, section 6](https://www.acts.co.za/national-health/6__user_to_have_full_knowledge) | Other ways, risks and price are fields that cannot stay empty |
| Plan, consent and treatment belong in the record | [Record keeping for dentists, on HPCSA booklet 9](https://journals.assaf.org.za/index.php/sadj/article/download/21202/23545/131088) | Who said yes, how and when. Nobody can change a line |
| A prescription for glasses names strength, lens, distance for each eye, heights and extras, and is less than one year old. **The rule is written for sales online. We use it for all** | [Board Notice 373 of 2022](https://www.gov.za/sites/default/files/gcis_document/202212/47632bn373.pdf) | Without these there is no prescription |
| Glasses are given out on a signed prescription of an optometrist or doctor | [The same notice](https://www.gov.za/sites/default/files/gcis_document/202212/47632bn373.pdf) | Printed and signed by hand, or with the signature service |

## Leaders, part 2
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [XDENT](https://cgm.com/za-xdent) and [GoodX](https://goodx.co.za/?p=805), South Africa | Tooth chart (XDENT in 3D), plans, claims to medical aids | **Ahead: claims, real dentists, 3D** |
| [Dentally](https://dentally.com/en-nz/dental-software-features/clinical), United Kingdom | Plans with ready templates, signed on a tablet or in the portal | Ahead: templates, gum chart, pictures |
| [Acuitas 3](https://sourceforge.net/software/product/OpticMate), Ireland | Eye exams, dispensing, stock and shop online | Ahead: frames in stock, web shop |
| [Physitrack](https://www.physitrack.com/en-nz/physiapp-patient-experience), United Kingdom | Exercises with films, reminders, pain and progress | **Far ahead: films, reminders, very many users** |
| Studies | [Wrong teeth are the most common serious mistake in dentistry](https://pmc.ncbi.nlm.nih.gov/articles/PMC8514230). [About one third of glasses were not made as prescribed](https://doaj.org/article/9b63b7a65da34a26b3dd3d91d0c2de92), in one group of patients | Why the number is typed twice, and why glasses are measured |

What we did not find on these pages: the number of the tooth typed again before "done", a question when plus and minus look strange, and exercises that close by themselves at a limit of the therapist.

**Our score, own judgement, minimum 9:** right tooth 9, plan with price and yes 9, plus and minus 9, orders until collected 9, exercises without internet 9, stop at pain 9, look 9. **Below our minimum:** content checked by the professions **3**, pictures and X-rays **0**, gum chart **0**, library of exercises **1**, care app for the three **0**, plan and bill always the same **5** (solved in part 3), contact lenses **0**.

# Part 3: centre finance

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Do we pay | Never. We calculate and compare. The centre pays at its own bank | Payment files for the bank: later, and only with a second yes |
| Connection to the bank | None. A person downloads a file (OFX or CSV). We read it once and do not keep it | A live connection: contract and cost, and somebody else sees the account |
| Share of a doctor | Percent, or rand each time, for all or per service. On what was paid, or on what was billed. Plus or minus a fixed amount per month | Steps, such as more after R100 000: later |
| Which rule counts | The one of the day of the bill, also for its payments and its credit note | The day of the payment: then a change counts some bills twice or never |
| VAT | Taken off before the share | Share with VAT: that money belongs to the tax office |
| Cents | Whole cents, rounded half up. Payments in parts always add up to the share of the whole bill | |
| Bill that nobody pays | On "paid": no share. On "billed": a credit note takes the share back | |
| Who sees a share | The owner, finance, and the doctor of it. **Not a practice manager** | Everybody in the office |
| Statement | A picture of that moment, with bill numbers and no names of patients. The doctor says yes or asks. A change makes a new version | A list that changes silently |
| Yes to a cost | The owner. A practice manager up to the limit for buying, and never for an own cost. Finance never | One person writes and says yes |
| Wages | One sum. The page asks not to write names | Payroll: a program of its own |
| Same file twice | Nothing double: day, amount, and a count of equal amounts on that day are the mark, so OFX and CSV of the same days fit too | The number of the bank: at one bank it is not unique |
| "Sure" | Only one thing fits, close in days, and a name, number or word agrees. A person still taps | By itself |
| Card fee | Up to 6% less is offered as a fee, never as sure. It becomes a cost | |
| Closed month | The database itself refuses any bill, payment, cost, deposit or statement with a day in it. A correction goes into the next month | A warning |
| Open again | Only the owner, with a reason. Both lines stay for ever | |
| Price of a plan | **Now on the bill**, for as many times as it was in the plan. More, a second bill or another payer takes the price list | |

## Part 3 in short
**In one look:** what is left, what waits, received and costs of six months. **Costs:** photo, yes, paid, every month by itself, orders of the store with one tap. **Bank:** read a file, match all sure ones, choose by hand, undo. **Doctors:** what is agreed, statement, questions. **Month:** what is missing, close, file and paper for the accountant. **My share:** only for the doctor.

**Switch:** `finance`. Off: the pages are closed, a closed month stays closed.
**Database, only added:** closed_months, cost_repeats, centre_costs, bank_files, bank_lines, bank_matches, share_terms, share_extras, doctor_statements. An amount or a day can never be changed. Names, words and shares are locked with the key of the centre. The amounts of costs and bank lines are not: the program adds them up.
**Demo:** `demo:centre ... --finance=PHONE` (the phone of the second doctor).

**Limits:** no payroll, no tax return, no ledger, no link to Xero or Sage: a CSV file only. No payment file. No live bank. Two accounts work, but are shown as one list. A file without an account number is taken as the main account: we cannot see if it is another one. Bank files are tested with made-up examples in the ways that banks are known to write, **not with a real file of a bank**. The words of a bank line stay as long as the line, with long numbers cut to four digits. Statements bring no message on the phone. Shares and costs are not in the care app. Does a medical aid pay less than billed, then somebody writes down what came, and the rest stays open; claims come later. Costs are in rand only.

**Not proven:** no centre, doctor or accountant has used it. **No accountant and no lawyer has read it.** The numbers in the previews are invented.

## The law, for part 3
**A lawyer and an accountant have to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| No sharing of fees with somebody who did not take a fitting part in the service, and no commission | [HPCSA booklet 19, June 2024](https://hpcsa.co.za/Content/upload/professional_practice/ethics/Booklet_19_Guidelines_on_matters_relating_to_ethical_billing_prcatices_June_2024.pdf) | Shares only for the care team, on the bills that carry their name. The page says: ask a lawyer |
| Sharing between practitioners in teams: **proposed** in 2023. We did not find that it is in force | [Board Notice 510 of 2023](https://www.gov.za/sites/default/files/gcis_document/202311/49720bn510.pdf) | We do not lean on it |
| A percentage of the fees for rooms and help can tempt to treat too much. A fixed amount is the other way | [HPCSA, speech and hearing board](https://www.hpcsa-blogs.co.za/?p=5697) | A fixed amount for rooms and help is a choice of its own |
| Employee or independent decides about tax on pay | [SARS note 17](https://www.sars.gov.za/lapd-intr-in-2012-17-employees-tax-independent-contractors) | The statement says: no payslip, no tax invoice |
| Records are kept for five years after the return | [SARS](https://www.sars.gov.za/allpages/record-keeping/) | Nothing is deleted, and nothing can be |

## Leaders, part 3
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Xero](https://www.xero.com/accounting-software/bank-reconciliation) | Live bank lines, certain matches by itself | **Far ahead: connected banks, full books** |
| [Cubiko](https://www.cubiko.com.au/solutions/practice-fees/), Australia | Shares per practitioner on billings or receipts, limits, payment files | Ahead: steps, payment files, real practices |
| [GoodX](https://goodx.co.za), South Africa | Books and medical aid payments in the practice program | **Ahead: claims and medical aid payments by itself** |

**Our score, own judgement, minimum 9:** shares add up 9, statement that the doctor agrees to 9, closed month 9, who sees what 9, same file twice 9, look 9. **Below our minimum:** real files of banks **5**, checked by an accountant **0**, link to accounting programs **2**, medical aid paid short **3**, payroll **0**, care app for finance **0**, message about a statement **0**. Plan and bill the same price: from 5 to **9**.

# Part 4: reception without internet

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Where | A page of its own, `/desk`. It holds no data and needs nobody signed in. What belongs to a centre lies locked in the browser | The whole program without internet: far more patient data on each computer |
| What is kept | Only today: names, file numbers, times, doctor, service, state, cash prices. Never ID numbers, phone numbers of the list, notes, medical aids or other days | A search in all patients: a stolen computer would then hold the whole centre |
| How it is locked | With a code of the person, 8 characters or more, that never leaves the computer. After 15 minutes without a tap it locks itself | The password of the sign-in: we do not have it, sign-in is by phone |
| When it goes | At sign-out, at the end of the day, or with one tap. **What waits to be sent is never thrown away by itself** | Keep a week |
| New person | Name and birth date. The server looks for the same person, and a human decides | Always a new file: two files for one person hide allergies |
| Number in the queue | Letters of the computer and a number, such as HB-6. The real number comes later | The next number: two desks would give the same one |
| Appointment | Goes on the waiting list. Nobody promises a time | Book a time that another desk may just have given away |
| Money | Cash only, the whole amount, with a paper and its own number. It cannot be taken back quietly | Card and online need the internet |
| Two desks, same step | The furthest step counts. Written down once | The last one wins: a patient could go back to "waiting" |
| Does not fit any more | Stays on the screen until a person solves it: the same person, somebody else, try again, solved by hand | Drop it |
| Wrong clock | We compare with the server and correct. Never later than now | Believe the computer |
| Late | Up to 3 days | |

## Part 4 in short
**Before:** open "Without internet", choose a code, done. Once for each person and computer. **The line breaks:** a yellow bar shows the way to the desk. **There:** has arrived, goes in, done, did not come, somebody without appointment, cash with a paper, wants an appointment, take back. **It is back:** all goes by itself, one tap after the other. What does not fit asks a person. **Later:** a list of everything that came in, which nobody can change.

**Switch:** `desk-offline`. Off: no new list, but what waits is still taken.
**Database, only added:** desk_taps. A tap has one key and counts once. Lines can never be changed or deleted.
**Demo:** `demo:centre ... --desk=PHONE` (the phone of a second desk).

**Speed, measured on 26 December 2026** on our build computer, with 4 106 patients, 32 062 visits and 2 219 bills: all 76 pages of the owner that we could open answered in **under 0.42 seconds**, most in 0.1. No slow question to the database was found, so none was changed. The script that each page needs went from 413 to 194 kB (58 kB on the road). A test now fails in each pull request if a page asks the database more than 110 times or takes more than a second, or if script and look of the first page weigh more than 160 kB on the road (133 now). **Measured without the road over the internet and with one user at a time.** Lists of one patient with other addresses than the test knows are not measured.

**Limits:** the first opening needs internet, on each computer and for each person. Private windows cannot do it. Reception only: no notes, no prescriptions, no old visits. A reason that reception types without internet waits on the computer too, locked. Cash counts on the day it is sent, not on the day it was taken: over midnight, or over a closed month, the drawer and the program differ by a day. The television in the waiting room stands still. No messages go out. The care app does not do this. Clearing the browser deletes what waits, and nobody can bring it back.

**Not proven:** the two hours are **two hours on a moved clock**, in one browser (Chromium) on four screen sizes. No real break of a line, no real reception, no Safari or Firefox, no printer. The 3 G speed of a clinic was not measured. Nobody outside has tried to break the lock.

## The law, for part 4
**A lawyer has to check our reading.** The law on personal information (POPIA) asks for fitting safety, and health information is a special kind. We keep as little as we can, for one day, locked. **To ask:** is this enough for a shared computer, what has to be told when one is stolen, and is our paper for cash a receipt in the sense of the tax office until the bill follows?

## Leaders, part 4
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Epic](https://www.rwjbh.org/documents/epic/Epic-BCA-DOWNTIME-Tip-Sheet-version-012023.pdf), as one hospital group describes it | A computer with a copy to read and print. New things go on paper forms | **Ahead in what can be read:** whole wards, medicines. Behind in writing down |
| [YAPI](https://yapi.zendesk.com/hc/en-us/articles/360039054393-) | Appointments of the last 7 days can be seen | We write too, but keep one day only |
| [Bahmni Connect](https://bahmni.atlassian.net/wiki/spaces/BAH/pages/40501300/) | Works on tablets without internet and sends later, also notes | **Ahead: treatment too, used in real clinics** |
| [NHS vaccinations in schools](https://nhsdigital.github.io/manage-vaccinations-in-schools/rdoc/next/docs/secure-offline-storage_md.html) | Locked storage in the browser with a password | Same idea. We took their way of locking as an example |

A [guide for clinics in South Africa](https://pabau.com/wp-content/uploads/2026/02/choosing-right-clinic-software-south-africa-ebook.pdf) tells buyers to look for work without internet. [OWASP](https://cheatsheetseries.owasp.org/cheatsheets/HTML5_Security_Cheat_Sheet.html) warns that what a browser keeps can be read by whoever has the computer: therefore the lock.

**Our score, own judgement, minimum 9:** nothing double 9, nothing lost 9 by test, conflicts 9, least data 9, words and look 9, speed of our own pages 9. **Below our minimum:** a real break of the line **0**, other browsers **2**, doctors without internet **0**, care app for reception **0**, real network speed **3**, lock tested by an outsider **0**.

# Part 5: laboratory start

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| Which test needs which tube | The centre copies it from the handbook of its laboratory, and ticks that it compared. **We deliver no list** | A list of ours: a wrong tube means a second needle, and we are no laboratory |
| When there is a label | **Only after the patient has said name and birth date.** Before that a tube has no code. The page does not show the birth date | Print all labels in the morning: carrying labels of several patients is how tubes get mixed up |
| Labels of two patients | Not possible. One person holds the labels of one patient, for 30 minutes | A warning |
| Is it the right tube | The label on the full tube is read by a scanner, or its last four signs are typed | A tick |
| New label | The old one stops counting at once, and the page knows it when somebody uses it | Print the same again: then it can be on two tubes |
| On the label | Name, birth date, code, tube, how to keep it. **Never the test** | The test: many hands hold a tube |
| No printer | The sticker of the laboratory counts too, with name and birth date written by hand | |
| Bars | Code 128, drawn by our own program and read back by another one | QR: many scanners in laboratories read only bars |
| Tests in one tube | Same laboratory, tube and way to keep it. The shortest time counts | One tube for each test: more blood |
| Same test again | Within 14 days (our choice) the page asks first | Block it: often it is right |
| Yes of the patient | For an outside laboratory always, with who said it | |
| Outside laboratory | Opens a page with the code on the paper, without an account, for half an hour. It sees one bag and what stands on the tubes | An account for each laboratory: nobody would do it |
| All received | Only with the counted number of tubes | One tap: then nobody counts |
| Refused or lost | Stays on the list until a person decides: take again, or not needed | Order again by itself |
| Late | After the time of the handbook, after the time of the bag, or when nobody took it for 3 days (our choice) | |
| Who came back most often | Reasons only, no names of colleagues | A list of people: then mistakes are hidden |

## Part 5 in short
**Tests:** what needs somebody, who gives a sample, bags to pack and on the way, every tube, why samples come back. **Patient:** order, and all orders. **Take:** who, label, read. **One sample:** its way, and lines that nobody can change. **Bag:** paper with a picture code, answers tube by tube. **`/lab`:** the page for the outside laboratory. **Care app:** list, check, scan with the camera, hand over a bag. **Patient (website and app):** what to do before, and where the sample is, only if the care team ticks it. Names of tests do not stay on the phone.

**Who:** doctor, clinical associate, nurse, midwife and dentist order. They, paramedics, sample collectors and technologists take. Reception and an owner without a care role see no test. A collector opens no patient file.
**Switch:** `laboratory`. Off: pages closed, but a laboratory can still answer for a bag on the way.
**Database, only added:** lab_places, lab_tests, lab_orders, lab_bags, lab_samples, lab_lines (nobody can change a line), lab_doors. Names of tests are locked with the key of the centre. **API v1, added:** `/centres/{centre}/tests...`, and `tests` in `/me/treatment`.
**Demo:** `demo:centre ... --tests=PHONE` (the phone of a sample collector). Its tubes and times are invented.

**Limits:** **no results**, they come with sprint 11E and later. No connection to a laboratory: nothing is sent, the paper goes along. Many laboratories want their own form as well. A laboratory with its own package can not yet take in orders of doctors from outside. The roles of a laboratory are only in the packages for laboratories and hospitals: in a centre a nurse or doctor takes the samples. No price of a test. No order in which tubes are filled. Nobody measures how warm a bag was. No message to the patient when a sample was refused: the centre calls. Taking needs internet. No list of codes such as LOINC, and no ICD-10. The care app does not order, receive or refuse. A page before "Take" can show the birth date to those who may open files.

**Not proven:** no nurse, collector or laboratory has used it. **The bars were read by a program from a picture, never by a real scanner from a printed label.** The camera of the care app was not tested on a phone. No label printer was used. The numbers in the previews are invented.

## The law, for part 5
**A lawyer has to check our reading.** We looked for guidance on the steps, not for a full reading of the law.

| Rule or advice | Where | What we did |
|---|---|---|
| At least two marks of a person, better three, one of them the full name | [European group for work before the test (EFLM)](https://www.degruyterbrill.com/document/doi/10.1515/cclm-2015-1089/html) | Full name and birth date, asked openly |
| Label after the blood is taken, with the patient present, as the American standard says | The same article, on CLSI H3-A6 | The label exists only after the check, and counts when the full tube is read |
| POPIA: health information is a special kind | Read for part 4 | Least on the label, yes for an outside laboratory, tests locked |

**To ask:** is one tick and a name enough as a yes, also for an HIV test, which has rules of its own? Until then a centre uses its own paper for it.

## Leaders, part 5
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [GoodX](https://learning.goodx.co.za/mod/page/view.php?id=3302), South Africa | Sends orders to Ampath, Lancet, PathCare and others, and gets results back | **Far ahead: connected, with results** |
| [Ampath Pro](https://apps.apple.com/mw/app/id1299017896?l=en-gb), South Africa | Doctors order and read results on the phone | **Ahead: orders and results of a real laboratory** |
| [NHLS, NOEST](https://www.sanews.gov.za/node/86200), South Africa | Since November 2026 a trial at two places in Gauteng: order, follow, results | Ahead: real patients, public laboratory |
| [Epic Rover, as Northwell uses it](https://labs.northwell.edu/epic/tips/uploads/documents/ROVER_PHLEBOTOMY_SOP.pdf), USA | Scans the patient, prints labels at the bed, one patient at a time | Ahead: wristband scan, printer on the belt. The same idea |
| Studies | [Johannesburg: about 4% of samples not tested or reviewed, and nearly 6% refused](https://www.scielo.org.za/j/phcfm/a/4Lhfy7Hk8tS8GwP5CtBZQfx/?lang=en). [Carrying several labels into a room was the main cause of wrong labels in one hospital](https://www.zebra.com/content/dam/zebra_new_ia/en-us/solutions-verticals/vertical-solutions/healthcare/white-paper/bedside-specimen-labeling-white-paper-en-us.pdf), says a maker of label printers | Why every tube needs an answer, and why nobody holds labels of two patients |

What we did not find on these pages: a label that cannot exist before the check, and a laboratory that answers without an account.

**Our score, own judgement, minimum 9:** right person and tube 9 by rule and test, no sample forgotten 9, answer without an account 9, least data 9, look 9. **Below our minimum:** results **0**, connection to laboratories **0**, checked by a laboratory **0**, real scanner and printer **2**, a laboratory as its own customer **3**, taking without internet **0**.

# Sprint 10 as a whole
**Finished:** all five parts are built, tested and merged. Reception works for two hours without internet in a test on a moved clock, and nothing is lost or double.
**Not finished:** nobody outside has used it. The programmes, the three professions, finance, the desk computer and the laboratory each wait for a person who has to read them. Until then they are for practice only.
