# Sprint 17: Payments matched, second country prepared

Started 27 December 2026. Five parts, each its own pull request. Demo: one day of payments of medical aids is matched in minutes.

| Part | What | State |
|---|---|---|
| 1 | Repeats and delivery: ask for the next prescription, ready, sent, handed over, a code at the counter and the door (roles 51, 63) | **Done on our side. No pharmacy, driver or patient has used it** |
| 2 | Checks and policies: walks with photos, policies with sign-off, risk list, checklists with proof for inspections (role 19) | **Done on our side. No quality lead or inspector has used it** |
| 3 | Match payments: files of the bank and of medical aids, short payments, statements and payment plans (roles 15, 16) | **Done on our side. No real file of a bank or a medical aid has been read** |
| 4 | Country kit: language, money, tax and rules per country, own data place, a test country (role 2) | **Done on our side. No second country is chosen, and no rule was checked by a person of any country** |
| 5 | Real machines: three machines of the pilot laboratory, a person confirms, by hand when it fails (role 31) | **Done on our side. No real machine is connected, only made-up ones** |

**Finished when** 95% of payments match without typing. **From others:** list and manuals of the machines from the laboratory.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Does the patient ask for each repeat? | **No, when the doctor has allowed it already:** then the patient goes to any pharmacy, as since sprint 7. Only when all is used up, the patient asks | Ask each time: more work, and no safer |
| What is a "yes"? | **Only a new prescription with a signature.** The old medicines stand in the form, the doctor changes and signs. The program never answers | A button "yes": then nobody has looked, and the law wants a prescription |
| Who answers | Yes and no: who may write prescriptions. "Come first": all of the care team, so a nurse can stop a danger | Only doctors: slower |
| What the patient says | Has something changed? Yes or no has to be chosen, then in own words | A form with questions about illness: that is medicine |
| How fast | Two working days, then red. **Our own number** | Each centre chooses: later |
| When is the next one due? | The doctor types the days between two times. **The program never works out how long a pack lasts** | Amount divided by dose: wrong as soon as somebody writes "when it hurts" |
| Schedule 5 | Days between two times must be written. That was missing since sprint 7, and is repaired | |
| Earlier than the day | Only with a reason in the words of the pharmacist | Block it: people travel |
| When does it count as given? | **When somebody has it in the hand**, not when it is packed. Until then it is held, so no second pharmacy gives it too | At once: then a parcel that came back is missing |
| Who may take it | The patient, or one person whom the patient named. Naming is the yes in writing | Whoever opens the door: against the rules |
| The code | Six numbers. Only the patient has them, in the message and the app. **Not the pharmacy, not the centre, not the driver** | The pharmacy sees it: then it proves nothing |
| No phone, or five wrong tries | At the counter, with an ID and a reason. At the door never | |
| Schedule 6 | Only at the counter, no repeat, and the patient cannot ask without a visit. **The first is our own careful choice** | |
| Courier company | Only medicine that is repeated, as the Pharmacy Council says. Somebody of the pharmacy may bring all but Schedule 6 | |
| Who brings it | An own page without account: pharmacy, cold or not, who may take it. **No patient, no medicine** | Our delivery app: that is for vendors, and needs an account |
| Money | None. The patient pays the pharmacy as always | |
| Switch | `repeats` | |

## Part 1 in short
**Patient, website and app:** what comes next for each medicine, ask for a new one, the answer in the words of the doctor, ready or on the way with the six numbers, who else may take it.
**Centre, page "Repeats":** who waits and how long, yes, no or come first, who has not collected the next one, where the medicine is, answered in time, ready in time, handed over, how it ended. **Care app:** questions of patients, and the form with the old medicine in it.
**Pharmacy, `/rx`, still without an account:** ready, handed over, sent with a label for the outside, back. **Whoever brings it, `/drop`:** the six numbers, or why it did not work.
**By itself, once each:** a reminder five days before the next one, and one when something waits for three days. Without a word about medicine.

**Database, only added:** `repeat_asks`, `repeat_calls` and `script_parcel_lines` (nobody can change a line in these two), `script_parcels`, `script_parcel_links` (no name in it), one column on `shelf_gives`. **API v1, added:** `/me/scripts/{link}/{script}/ask`, `/off`, `/receiver`, `/centres/{centre}/repeats`, `every` and `ask` for a prescription. **One thing is stricter:** a repeat of Schedule 5 without `every` is refused, because the law wants it. **Messages, added:** repeat_answer, repeat_due, parcel_ready, parcel_waits, parcel_sent, parcel_missed. **Scheduler:** `repeats:remind` 10:40. **Demo:** `demo:centre <phone> <name> --repeats=<phone of a patient>`

**Found on the way, and repaired:**
- The strict rule "tell no other site where you come from" was overwritten on all pages with a code or link: pharmacy, laboratory, courier, medical aid, inspector. Now it holds, with a test.
- The list of messages showed codes that belong to the patient, also the code for a driver since sprint 9. Now the team sees that there was a code, not which.
- The label for the outside printed the whole page, with the name of the patient. Now only the label.
- The patient had to look for the parcel at the end of the page. Now it stands on top.
- Imaging, since sprint 13: a picture that goes on over midnight was offered as a free time on the next day, and then refused. A browser test found it late in the evening. Now the list knows it, with a test.

**Limits:** the own dispensary of a centre prepares and hands out at the counter as before; **it cannot send to a home yet.** A pharmacy opens each prescription with its code, it has no list of all its parcels. No map, no route, no signature on glass. No price, no stock and no medical aid of the pharmacy. The pharmacy is not told by itself when the doctor stops something on the way: the page at the door stops it. Public holidays are not counted.

**Not proven:** no pharmacist, driver, doctor or patient has used it. No real pharmacy, courier or list of medicines is connected.

## The law and the rules, for part 1
Read on 27 December 2026. **A pharmacist and a lawyer have to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| Schedule 2 to 4: repeats only as often as written, at most six months. Schedule 5: also the days between, at most six months. Schedule 6: a new prescription each time | [Section 22A(6) f, g and i](https://www.acts.co.za/medicines-/22a__control_of_medicines_and_scheduled_substances) | Checked when signing and when giving. **To ask: Schedule 5 against fear or pain has more rules (h), and we only know the schedule** |
| A prescription has to be used within 30 days | The same, 6(d) | As since sprint 7 |
| For some time twelve months were allowed for Schedule 2 to 4 | [Notice 252 of 2021](https://www.gov.za/sites/default/files/gcis_document/202103/44322gon252.pdf) | We stay with six. **To ask: does anything of it still count?** |
| In an emergency a pharmacist may give a little without a prescription | The same, 6(k) and (l) | Not in the program. The patient reads: call now when nothing is left |
| The number of repeats stands on the prescription | [Regulation 33](https://www.acts.co.za/medicines-/n859_33__particulars_which_mus) | As since sprint 7, now with the days |
| An adult takes it, over 14. Nobody there: keep it well, or bring it back | [Pharmacy Council, rule 2.7.5.2](https://www.gov.za/sites/default/files/gcis_document/201706/40892gon431.pdf) | A tick at the door, and "I bring it back". **To ask: the Act speaks of 12 years in another place** |
| Somebody else only with the written yes of the patient | The same, 2.7.5.3 | The patient names the person. **To ask: is a tap in the app "in writing"?** |
| Not brought by a pharmacist: written instructions, leaflet | The same, 2.7.5.2(b) | A tick before it goes |
| Say that medicine is inside, prove that it came, **signed** by the patient | The same, 2.7.5.4(g) and (h) | Code, name and time. **To ask: does the code count as a signature?** |
| Who drives needs training, with a paper | The same, 2.7.5.4(d) | **Not checked by us** |
| By mail or courier: nothing for an illness of today, nothing that must be cold unless it stays cold | [Pharmacy Council, rule 1.9.7](https://www.acts.co.za/pharmacy/bn108_1_9_control_over_medi) | Refused, or an extra tick |
| POPIA: health information is a special kind | Read for sprint 10 | No medicine in a message or on the outside |

## Leaders, part 1
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Clicks](https://clicks.co.za/repeat-meds-reminder), South Africa | Packed each month, message, collect or free delivery | **Far ahead: real shops, stock and drivers** |
| [Dis-Chem](https://www.dischem.co.za/pack-my-meds), South Africa | Message with a link to order the next one, and when it is ready | **Far ahead, the same reason** |
| [Pelebox](https://raeng.org.uk/programmes-and-prizes/programmes/international-programmes/lif/lif-entrepreneurs/advance-innovators/lif-advance-awardees-2024/neo-valentine-hutiri/), South Africa | A locker that opens with a PIN | **Ahead: day and night, no queue** |
| [NHS App](https://www.nhs.uk/nhs-app/help/prescriptions/check-progress/), England | Ask, approved or not, then each step at the pharmacy | **Ahead: millions of people, pharmacies connected** |
| [Patient Access](https://support.patientaccess.com/repeat-medication/smart-pharmacy), England | Part yes, part no, message at each step | **Ahead: connected.** Says itself that a no can come without a reason |
| [Amazon Pharmacy](https://pharmacy.amazon.com/how-it-works), USA | Packs by day and hour, tracking | **Far ahead: packing and delivery** |

**Their gap, as far as their pages show:** the shops in South Africa start at the pharmacy, at Clicks the patient collects repeats where he registered, and we found no page that shows the doctor what happened afterwards. **Ours joins patient, doctor, any pharmacy and the door,** and a no always has a reason.

**Our score, own judgement, minimum 9:** a yes only with a signature 9, the right hand 9, privacy on the way 9, a reason for each no 9, reminder without a hint 9, look 9. **Below our minimum:** pharmacies connected **0**, stock and price **0**, routes **0**, delivery from the own dispensary **0**, used by anybody **0**.

## What we need from others, for part 1
**One pharmacist, two hours:** the table of rules above, and ten made-up parcels. **One pharmacy with a driver, half a day.** **A lawyer:** a tap as a written yes, the code as a signature, twelve months. **The owner:** nothing.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| A new checklist? | **No.** The rounds of sprint 11 get photos, and are called walks now | A second list next to the first: double work |
| Policies | **The same store as the methods of the laboratory:** versions, a second person, who has read. Laboratory and policies never see each other | Own tables: the same rules twice |
| Whose list? | **Only the centre's own,** typed or pasted, at most 60 points. We deliver no text of ISO, SANAS, COHSASA, Ideal Clinic or the OHSC, and claim no accreditation | Copy an official tool: not ours to give |
| Photo | Of places and things. Asked each time: no person, no name, no paper of a patient. Drawn again without place and time, locked. The lead can erase it, and the reason stays | A computer that finds faces: later, and it misses some |
| A "no" | Stands under "without a person" until somebody has a task or the next walk is fine | A task by itself: then nobody feels responsible |
| When is a repair finished? | **When somebody else has looked.** Works somebody alone: allowed, and it is shown everywhere | The person who did it says so |
| New version of a policy | Everybody reads again | Only for big changes: who decides that? |
| Who sees who has not read? | Only who leads quality, not the colleagues | A list on the wall |
| Reminder | The lead sends it, at most one per person in three days, without the name of the policy | By itself each day: then nobody reads it any more |
| How high is a risk? | A person says how likely and how bad, 1 to 3 each. **The program multiplies and decides nothing.** From 6 high, from 3 middle: our own numbers. The words can be the centre's own | Five steps: more to think about, no better answer |
| Walk in time | Not more days since the walk before than the list says. **A list that waits today counts as late,** so nobody looks good by not walking | Count only what was done |
| Without internet | Care app: list, answers, words and photos stay locked on the phone and go later. The day of the walk counts, up to 14 days back | Website: only place and answers stay on the device |
| Switch | `checks`, and it needs `quality` | |

## Part 2 in short
**Page Quality:** points without a person, repairs that wait for a look, doors to policies, risks and the folder. **Walks:** words and a photo for each "no", a task for each point, paste a list. **Policies:** write or add a PDF, who has to read, approve, read, remind. **Risks:** nine boxes to press, what we do, who watches, look again, what was thought before. **Folder for an inspection:** walks in time, points that were fine, repaired in time, policies read, then all walks, repairs with photos before and after, policies and risks, to print. **Care app:** walks, own tasks with a photo, policies to read. **Inspections of sprint 16:** three new sheets for the office that asks for them, without photos.

**Database, only added:** `quality_risks`, `quality_risk_lines`, `quality_scales`, `quality_task_lines`, `quality_marks`, `policy_nudges`; new columns on `quality_tasks`, `quality_rounds`, `lab_methods`, `lab_method_versions`. **API v1, added:** `/centres/{centre}/checks`, `/lists/{list}/rounds`, `/tasks/{task}/done`, `/policies/{policy}`, `/versions/{edition}/read`. **Message, added:** policy_read. **Demo:** `demo:centre <phone> <name> --quality=<phone of a quality lead> --checks`

**Found on the way, and repaired:**
- The demo of the laboratory quality broke on a Monday and a Tuesday, because days of its story fell on a weekend. Now it is tested.
  The check "the program before this one" stopped for the same old mistake, so it gets the repaired demo file once; all its other tests ran and passed.
- Forms took "today" from the clock of the computer. On a computer outside South Africa a letter could then be sent before it was signed, and was refused. Now the day at the centre counts on all of them. A browser test found it between 22:00 and midnight, world time.

**Limits:** a PDF policy is read on the website, not in the app. A task with a photo needs internet. No plan of walks by person or shift. Photos stay until somebody erases them: **the time to keep them has to be decided.** The check of the backup does not count these photos yet. No comparison between branches. No test with questions after reading.

**Not proven:** no quality lead has walked with it, no inspector has seen the folder, and the camera and the locked box were tested in a browser, not on a real phone.

## The law and the rules, for part 2
Read on 27 December 2026. **A lawyer and a quality lead have to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| Norms and standards for health establishments: among others infection prevention, waste, governance, staff, safety at work and adverse events | [Government Notice 67 of 2018](https://www.gov.za/sites/default/files/gcis_document/201802/41419gon67.pdf) | The centre makes its own lists for them. We show proof, we do not say "you comply" |
| They count for doctors in private practice too, and the office makes its own tools | [OHSC](https://ohsc.org.za/11949-2/), [webinar for GPs](https://dev.ohsc.org.za/wp-content/uploads/2024/03/GPs-Norms-and-Standards-Regulation-25-March-2021-Webinars-v2-B.pdf) | Pages for a small practice too, also for somebody who works alone |
| Safety representatives may look at the workplace at agreed times | [OHS Act, section 18](https://www.acts.co.za/occupational-health-/18__functions_of_health_and_safety_representatives) | A walk with days between. **To ask: who is the representative in a small centre?** |
| Some employers have to write a health and safety policy and hang it up | [OHS Act, section 7](https://www.fedsas.org.za/FileHandler/99c5a26f-0618-48d1-b4d5-8b33ac53f271) | Policy with a version. **Hanging it up stays with the centre** |
| A photo with a face or a name is personal information | [Michalsons on POPIA](https://www.michalsons.com/blog/is-your-use-of-employee-photos-compliant-with-data-protection-law/50408) | No people in photos, asked each time, and a way to erase |

## Leaders, part 2
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [SafetyCulture](https://safetyculture.com/lp/inspection-reporting-app), world | Inspections on the phone without internet, photos, plans, actions | **Far ahead: used everywhere, many ready lists, real phones** |
| [RLDatix PolicyStat](https://www.rldatix.com/en-mea/solution/policy-management/), hospitals | Policies with approval, versions, owners, links to standards | **Ahead: big hospitals and standards** |
| [Process Street](https://www.process.st/?p=107731) | Proof of the exact version, read again after a change, reminders | About the same for reading |
| [PracticeHub](https://www.getapp.za.com/software/2049028/practicehub), Australia | Ready policies per speciality, training per role | **Ahead: ready texts and training** |
| [elle.health](https://www.elle.health/ohsc), South Africa | The rules for GPs in plain words, a list to judge yourself, free | **Ahead: explains the South African rules** |
| [Ideal Health Facility](https://www.idealhealthfacility.org.za/App/Document/Download/327), South Africa | The official tool of public clinics | **Official. We are not** |

**Their gap, as far as their pages show:** walks, policies and risks are products of their own, next to the program for patients. **Ours stand in the same place as incidents, infections, laboratory and inspections,** and one folder shows them together, also what is late.

**Our score, own judgement, minimum 9:** from a "no" to a proof that somebody else has seen 9, who has read which version 9, privacy of photos 9, honest numbers 9, look 9. **Below our minimum:** ready lists for the South African rules **0**, training with questions **0**, finding faces in photos **0**, used by anybody **0**.

## What we need from others, for part 2
**A quality lead or infection nurse, two hours:** one walk with a phone through a real centre, without patients. **Somebody who has been through an inspection of the OHSC, one hour:** is the folder what they ask for? **A lawyer:** how long photos and old policies stay, and the two questions above. **The owner:** nothing.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| When is money written down? | **Only when the bank shows it.** The list of a medical aid alone changes nothing | With the list: then the books say more than the account |
| What is sure? | Our bill number and the medical aid fit, and day, amount or member too, and nothing speaks against it. Without our number: member, day and amount leave exactly one bill | A score in percent: nobody can check it |
| What is never sure? | A number we do not know, two lines for one bill, money taken back, more than open, another medical aid. **A person says yes, with one tap** | Take the nearest: a guess with other people's money |
| Unknown columns | A person says once which column is what. Kept for this kind of file | A template for each bank from us: we have no real files |
| Paid short | Three ways: the patient pays, ask again, let it go. **Nobody asks the patient before a person decides** | By itself to the patient: wrong as long as the medical aid has to pay |
| Let it go | A credit note over a part, with a reason and a second person. Works somebody alone: allowed, and it is shown | One person: too easy to hide money |
| Undo | Writes the opposite. The history cannot be changed | Delete |
| Payment plan | **No interest and no fee.** At most 12 parts, each R50 or more. It counts after a yes in the account or on paper | With interest: then the law on credit applies |
| Reminder | One 3 days before, one kind message after a missed day (3 days grace). **No amount, no word about debt, and the text cannot be changed by a centre.** Then a person calls | Hand over to a debt collector: we do not build that |
| Overview for a patient | Bill numbers and amounts, **not what was done** | All services: private things on a paper |
| Day closed | Only when the bank shows all money of the day that is not cash. A later change opens it again | A tick by hand |
| The percent | Claims in payments that are at the bank, and lines with money in, matched by themselves, last 90 days | Only the easy ones: looks better, says less |
| Switch | `match-payments` | |

## Part 3 in short
**Match payments:** lists of medical aids, what needs one tap, paid short, money let go, days closed, charts. **One payment:** each claim with its bill, why it fits, what speaks against it, take back, what happened. **Bank:** own columns, and what is sure goes by itself. **Overviews and payment plans:** who still pays, one paper for each, plans that run, are missed or kept. **Patient, website and app:** yes or no to a plan, and what is next.

**The aim of the sprint:** 120 claims in three payments, with typing mistakes among them, matched to **95% or more, and none to a wrong bill**. The files are made up by us. **That says how the rules work, not how good real files are.** The demo centre, with more trouble in it, shows less, and the page says so.

**Database, only added:** `file_shapes`, `remits`, `remit_lines`, `remit_notes`, `bank_days`, `bill_let_gos`, `pay_plans`, `pay_plan_bills`, `pay_plan_days`, and the column `by_itself` on `bank_matches`. **API v1, added:** `plans` in `/me/money`, `POST /me/money/{link}/plans/{plan}`. **Messages, added:** statement_ready, plan_day, plan_missed. **Each day 10:50:** `plans:remind`. **Demo:** `demo:centre <phone> <name> --claims= --link --answers --money=<phone of a patient> --matching`

**Limits:** only CSV lists of medical aids, no PDF, Excel or e-mail. One line of the bank for two payments of a medical aid is not split. Nothing is fetched from a bank or a medical aid. The patient sees no overview as a paper in the app, only the bills. A plan is not changed, it is ended and made again.

**Not proven:** no real file, no claims clerk, no patient with a real plan.

## The law and the rules, for part 3
Read on 28 December 2026. **A lawyer and an accountant have to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| An unpaid account with interest counts as credit after 20 business days | [National Credit Act, section 5](https://www.acts.co.za/national-credit/5__limited_application_of_act_to_incidental_credit_agreements) | No interest and no fee anywhere |
| A medical aid pays within 30 days, says within 30 days what is wrong, and gives 60 days to correct it | [Regulation 6](https://www.acts.co.za/medical/r1262_6__manner_of_payment_of_benefits), [HPCSA](https://www.hpcsa-blogs.co.za/?p=2770) | Days until paid for each medical aid, and "ask again" at each short payment |
| The account to a patient shows what the patient pays | [HPCSA booklet 19](https://hpcsa.co.za/Content/upload/professional_practice/ethics/Booklet_19_Guidelines_on_matters_relating_to_ethical_billing_prcatices_June_2024.pdf) | The overview has only the part of the patient |
| What a practice knows about a patient is private | [Medical Protection](https://www.medicalprotection.org/southafrica/casebook-and-resources/factsheets/factsheets/sa-confidentiality-general-principles) | Messages without an amount, nobody else is told |
| Debts end after 3 years, and saying "I owe it" starts the time again | [Legal 500](https://www.legal500.com/intelligence/south-africa/finance-and-banking/prescription-revisited) | **To ask: does a yes to a plan do this, and must we tell the patient?** |

**Also to ask:** may a centre let the part of the patient go often? Is a credit note right for money let go, or is it a bad debt, and what about VAT?

## Leaders, part 3
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [GoodX](https://goodx.co.za/?p=472), South Africa | Payment lists straight from medical aids, matched, refusals shown | **Far ahead: really connected** |
| [CGM MEDEDI](https://www.cgm.com/zaf_en/news/articles/monthly-blog-posts/simple-finance-management-makes-cents-to-your-healthcare-practice-1.html), South Africa | Reads payments of medical aids in minutes | **Ahead: real lists, many practices** |
| [Waystar](https://nirmitee.io/blog/best-payment-posting-software-2026-comparison-healthcare/), USA | Posts about 95% by itself according to a comparison, finds payments that are too low | **Ahead: compares with contracts** |
| [athenahealth](https://athenahealth.com/solutions/practice-management), USA | Posting by itself, payment plans | **Ahead: proven at scale** |
| [PCC](https://learn.pcc.com/help/post-insurance-payments/), USA | Posting with a list of exceptions | About the same way of working |
| [RemitClear](https://apps.xero.com/za/app/remitclear), for Xero | Reads PDF, Excel, CSV and e-mail | **Ahead: more kinds of files** |

**Their gap, as far as their pages show:** they say how much is matched, not why one claim is on one bill. **Ours writes the reason in plain words at each claim,** waits for the bank, and follows the same rand to the patient, with a plan without interest.

**Our score, own judgement, minimum 9:** never a guess 9, reason in plain words 9, undo with history 9, plan that is kind and clear 9, look 9. **Below our minimum:** straight from the medical aid **0**, PDF, Excel and e-mail **0**, compare with contracts **0**, used with real files **0**.

## What we need from others, for part 3
**Three real files,** with names covered: one of the bank and two of medical aids. **An accountant:** credit note or bad debt, VAT. **A lawyer:** the plan, the messages, and letting go often. **A claims clerk, one hour:** a day of payments with the program. **The owner:** nothing.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| One program for many countries? | **One program, one installation per country.** A cell belongs to one country and has its own database, papers and backups | Many countries in one cell: then data of one country lies beside another |
| Where do the rules stand? | In one file of the program, `packages/domain/countries.json`. **All tests run over a country before anybody uses it** | Typed at HQ and used at once: a typing mistake would be on each bill |
| What does HQ type? | Answers for a country that is not in the program yet, and who has checked what | |
| When does a check count? | **As long as the answer stays the same.** When it changes, somebody checks again | For ever |
| Who may check? | Each point says who can answer it: lawyer, doctor, pharmacist, accountant, somebody who lives there. HQ writes down name, day and source. **We do not check that this person is who we wrote** | Accounts for outside people: later |
| A second real country | **Empty.** No rule is taken over from South Africa and none is guessed | Fill it from the internet: wrong rules look like right ones |
| Test country | "Testland", code XT: money without cents, other tax that changes, other phones, other paper, weekend on Friday and Saturday, 5 hours 45 minutes from world time | Only a list of things to look at: people forget |
| Functions with rules of a country | **Closed** until somebody writes the rules: prescriptions, store, claims, papers for medical aids, inspectors, repeats, counselling, births, imaging, exchange | Open with the rules of South Africa: dangerous |
| Opening a country | **Not possible from here.** A made-up country is refused on the live system | A button |
| Free days | Count as no working day: repeats, orders of the store, answers to inspectors, days off | As before: Monday to Friday |
| Switch | `countries` for the pages of HQ. **The repaired places and the free days have no switch,** for South Africa nothing else changes | |

## Part 4 in short
**HQ, Countries (role 2 and super admin):** each country with what is checked, not checked, wrong or empty, who has to answer next, checks per month. **One country:** 26 points in five groups, the answer, who has checked it, what stood there before, where the data stands, free days of the next year, functions that stay closed. **Papers with questions:** one for each helper, to print or send.

**South Africa stands there too.** On the live system it begins with 0 of 26 checked, because nobody has confirmed our reading yet.

**Repaired, because South Africa was written in the program:** the time zone in 103 places, the sign and form of money on the website and in three apps, phone numbers, the ID number, emergency numbers in the apps and on the page for incidents, the names of the council, the medicines office, the company office and the privacy office, papers of staff, reading of bank files, and a lock in the database for notes of a counsellor.

**How we know:** a test makes a full centre in Testland, opens each page without an own number in its address for the centre, a patient and HQ, and looks for words, money and phones of South Africa. A second test reads the program itself. In the browser tests a second server runs in Testland.

**Database, only added:** `country_plans`, `country_lines` (nobody can change a line). **Settings of a server:** `PLATFORM_COUNTRY`, new `PLATFORM_DATA_PLACE`. **API v1, added:** each answer says the country in `X-Country`. **Cells** tell each other country and place. **Demo:** `demo:countries`, and `PLATFORM_COUNTRY=XT php artisan demo:centre ...`

**Limits:**
- **No people in a real cell of a second country before there is one central list of people.** Still open since sprint 13, see decision 0003.
- The apps are built for one address. Which country an app belongs to is chosen when it is built.
- The word "VAT" and "medical aid" stay, also where people say it another way.
- Pages of a single patient, bill or visit are not all opened in Testland, and the clickable first screens are not changed.
- The texts for HQ under Launch, Updates and Levels name laws of South Africa.
- Consent, ages of children and the time to keep files are the rules of South Africa for each country. The kit asks for them, the program does not read them from the country yet.
- Lines written from right to left, other calendars and other letters are not prepared.
- Days that a government gives once have to be added to the file.

**Not proven:** no second country, no outside person has answered a point, no second cell in another country.

## The law and the rules, for part 4
Read on 28 December 2026, from pages of lawyers and journals. **Only a list of questions. A lawyer of each country has to answer them.**

| Country | What we read | What it means for us |
|---|---|---|
| South Africa | Data may leave the country only under conditions, for example when the other side is bound to protect it as well ([Michalsons](https://www.michalsons.com/focus-areas/privacy-and-data-protection/transfers-of-personal-information-outside-south-africa), [CMS](https://cms.law/en/zaf/publication/managing-cross-border-data-transfers)) | Data stays in the cell. **To ask: support and backups from another country** |
| Zambia | Sensitive data has to stay in the country, with a narrow exception ([Bowmans, on Africa.com](https://africa.com/headlines/cross-border-transfers-of-health-information-are-facing-increasing-scrutiny-in-africa)) | An own data centre there |
| Botswana | New Act since January 2025, transfer has limits, and a full copy may have to be in the country ([guide at Mondaq](https://webiis10.mondaq.com/pdf/1661282.pdf)) | To ask |
| Kenya | Transfer under conditions ([Clyde & Co](https://www.clydeco.com/en/insights/2026/03/health-data-protection-in-kenya-strategic-complian), [guidance of the office](https://www.odpc.go.ke/wp-content/uploads/2026/04/Guidance-Note-on-Cross-border-Data-Transfers.pdf)) | To ask, also the Digital Health Act |
| Nigeria | One source says that data of citizens has to be stored there ([Strathmore](https://cipit.strathmore.edu/?p=10523)) | To ask |
| Namibia | The guide says that there is no full law yet ([guide at Mondaq](https://webiis10.mondaq.com/pdf/1661282.pdf)) | To ask if this has changed |

Free days of South Africa: [the government](https://www.gov.za/node/63) says that the Monday after a holiday on a Sunday is free too. Our list for 2026 and 2027 follows from that.

## Leaders, part 4
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [InterSystems TrakCare](https://www.intersystems.com/au/trakcare/), world | Used in 29 countries and more than 600 hospitals, set up for local rules | **Far ahead: really used in many countries** |
| [Helium Health](https://solve.mit.edu/solutions/41290), Africa | Hundreds of facilities in seven African countries | **Far ahead: real centres in Africa** |
| [Odoo](https://www.odoo.com/documentation/20.0/applications/finance/fiscal_localizations.html), world | Ready packages with taxes and accounts per country, many in Africa | **Ahead: ready tax rules** |

**Their gap, as far as their pages show:** we found no page that shows who has confirmed each local rule, on which day and from which source. **Ours does,** keeps functions closed without written rules, and tests each release in a country where everything is different.

**Our score, own judgement, minimum 9:** nothing of one country hidden in what we test 9, honest list of what is missing 9, no invented rule 9, papers for helpers 9, look 9. **Below our minimum:** real second country **0**, ready tax packages **0**, central list of people **0**, rules confirmed by a person **0**.

## What we need from others, for part 4
**The owner:** which country comes second, and may it wait until South Africa works? We recommend: South Africa first, then one country with a partner there. **A health lawyer, an accountant, a pharmacist, a doctor and a claims person in South Africa:** the papers with questions are ready to print, about one hour each.

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| How does a machine reach us? | **A small program on a computer in the laboratory. It only calls out, over https.** Nobody can reach the laboratory from outside | A door into the laboratory: no |
| Which languages | ASTM records in frames, HL7 version 2 in blocks, a file in a folder. Read from openly readable manuals and guides. **No text of a paid standard is copied, and we do not say that we follow one** | Ready drivers of a company: costs a contract |
| Where is a message understood? | On our server. The program only takes it over safely. A repair needs no visit to the laboratory | In the program |
| When does the machine hear "I have it"? | When the message lies on the disc there. Without internet it waits, in the same order | When our server has it: then a cut of the line stops the machine |
| What is a message worth? | **It is a proposal.** One person confirms, a second one releases, as with typed values | Release by rules, as leaders do: only when the laboratory and a lawyer want it |
| What do the codes mean? | A person chooses each one and says that it was compared. Codes that came in stand there already. **We never guess** | A ready list: we know no machine yet |
| Another unit | To a person. **Nothing is converted** | Factors: invented by us, so no |
| A comma in a number | To a person, because it can mean a thousand | |
| Signs of the machine | To a person, only those that the laboratory names need no second look | |
| Typed already | The machine never writes over it. The second person sees both values | |
| Its own control | It comes in as a proposal too. **Outside: the machine stops at once, also for typing by hand. A newer good one does not hide it** | A check without a person |
| The machine asks what to do for a tube | Not answered yet. The person chooses the test at the machine, as today | Both ways: after the first real machine |
| The key | One for each machine, shown once, ended at once. It can only put in, never read | One for the laboratory |
| Law of a country in it | None, so it is not marked as a function with rules of a country | |
| Switch | `lab-machines` | |

## Part 5 in short
**Laboratory, Sent by machines (role 31):** what waits with values and reasons, confirm, look first, put away with a reason, read again. Controls, silent machines since when, results without typing, minutes until confirmed, per day by machine and by hand, why somebody had to look.
**Machines, How it sends:** language, key with ready settings, codes and controls, the last messages as they came.
**One test:** the values of the machine stand in the fields. **Whoever releases sees at once when a typed value is not the one that the machine sent**, also for results typed by hand.

**Reasons that stop it:** not readable, tube unknown, not received, old label, code unknown, not asked for, other unit, other machine, two values, impossible value, typed already, control unknown. **Reasons that want a look:** sign of the machine, sent twice, a value missing, message broke off.

**The program:** `apps/machine-link`, one folder, nothing else to install but Node. `machines.mjs` in it is three made-up machines for tests.

**When it fails:** results are typed by hand as before. The page says since when a machine is silent.

**Database, only added:** `lab_links`, `lab_messages` (nobody can change or delete a message, locked with the key of the centre), `lab_says`. **New door:** `/api/machines/{centre}/say` and `/beat`. API v1 is not changed. **Demo:** `demo:centre ... --results= --machines`

**How we know:** the real program runs in the browser test, a made-up machine sends to it, one person confirms, a second one releases. Other tests: broken frames, a full disc, no internet and a restart, a lost answer, an ended key, rubbish instead of a message.

**Found on the way, and repaired:** the care app, since sprint 15. On a slow phone, "Begin a trip" right after opening the page said "Open this page once with internet", although there was internet. Now the app waits for the first answer. The same for opening an emergency card while the app is sending. Under load the browser test failed 8 of 8 times before, and passed 10 of 10 times after. **Still open:** the notice "No internet" pushes the page down when it comes, so a tap in that moment can miss. We think that this stopped one test, but could not make it happen again.

**Limits:**
- **No real machine was ever connected.** Manuals differ, so each one needs a day side by side with its screen.
- One way only: the machine does not learn from us which tests to do.
- A machine with a serial plug needs a small box that puts it on the network.
- Pictures and curves of a machine are not shown.
- The program does not start by itself after a restart of the computer. The laboratory sets that up once.
- The program does not update itself.
- Nobody gets a message on the phone when a machine is silent. It stands on the page.
- No rules for a slow drift of the controls.
- When a person types a control again by hand, one that was outside still has to be looked at.

## The law and the rules, for part 5
Read on 28 December 2026. **We are no lawyers. Each line is a question for one.**

| What we read | What it means for us |
|---|---|
| The office for medical devices puts software that steers or influences a device into the class of that device, and an instrument for tests into class A ([guide of SAHPRA, version 5](https://sahpra.org.za/wp-content/uploads/2022/01/SAHPGL-MD-04_v5-Guideline-for-Classification-of-MD-and-IVDs.pdf)). In the parts we could read, we found nothing about software of a laboratory | Our program steers nothing and judges nothing. **To ask the office: does it count as a device, and does somebody need a licence?** Before a real machine |
| Nobody may make or sell a medical device without a licence for the company ([SAHPRA](https://sahpra.org.za/?p=799)) | The same question, for the company |
| Tests of body fluid for a diagnosis belong to the profession of medical technology. Copying results that are recorded already does not ([rules of 2004](https://www.gov.za/sites/default/files/gcis_document/201409/26497b0.pdf)) | Confirming is for who may type results today. **To ask: is a look at a sign of the machine more than copying?** Whether these rules were changed since then we did not find out |
| ISO 15189 | Only by name. We copied nothing and claim nothing. The laboratory shows for itself that values arrive as they were measured |

## Leaders, part 5
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Data Innovations](https://datainnovations.com/?p=1768), world | More than 1,200 ready drivers. Some laboratories [release 95% of the core chemistry by rules](https://www.captodayonline.com/broadening-productivity-spectrum-middleware/?print=pdf) | **Far ahead: real machines, rules, both ways** |
| [DisaLab](https://www.softwareadvice.com/lim/disa-lab-profile/), South Africa | Laboratory system since the 1980s, a user says that it connects many machines | **Far ahead: real laboratories in many African countries** |
| [OpenELIS Global](https://uwdigi.atlassian.net/wiki/spaces/oeg/pages/640319495/New+Features+and+Functionality+Roadmap), open, Africa | ASTM, HL7 and files. New machines come as [an extra piece of program](https://uwdigi.atlassian.net/wiki/x/FIBLDg) | **Ahead: used in countries** |

**Why it matters:** in one study 3.7% of 6,930 values typed by hand were not the same as the ones sent by the machine ([JAMIA 2019](https://academic.oup.com/jamia/article/26/3/269/5287977)).

**Their gap, as far as their pages show:** a new machine often needs a programmer or a driver. **Ours:** a person of the laboratory chooses the codes on a page. And a value typed by hand is compared with the machine before anybody releases it.

**Our score, own judgement, minimum 9:** nothing lost 9, reasons in plain words 9, nothing guessed 9, look 9, typed values compared 9. **Below our minimum:** real machines **0**, ready drivers **0**, both ways **0**, release by rules **0 on purpose**.

## What we need from others, for part 5
**The pilot laboratory:** a list of its machines (maker, model, year), the manual "host interface" or "LIS" of each, one day per machine side by side, and somebody who may decide which signs need no second look. **The office for medical devices, or an adviser:** one written answer whether this program is a device. **A lawyer:** who may confirm.

## Looking back at sprint 17
| Part | What a centre can do now | What only a real person can prove |
|---|---|---|
| 1 | Next prescription asked, answered and followed to the door | A pharmacy and a driver |
| 2 | Checks with photos, policies signed, risks, one folder for an inspection | A quality lead, an inspector |
| 3 | A payment of a medical aid finds its bills | Three real files |
| 4 | One program for several countries | A second country, and people who confirm the rules |
| 5 | Machines send, a person confirms | A real machine |

**"95% of payments match without typing" is not proven.** It works with made-up files. The real number comes with real files.
