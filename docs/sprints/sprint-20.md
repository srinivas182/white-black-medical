# Sprint 20: Admission and beds

Started 29 December 2026. Five parts, each its own pull request. Demo: a person is admitted to a bed.

| Part | What | State |
|---|---|---|
| 1 | Prepare at home: forms and consent, cost and own part, what to bring (role 51) | **Done on our side. No hospital and no patient has used it, and no lawyer has read a paper** |
| 2 | Admissions: authorisation and deposit, identity band, valuables (role 37) | **Done on our side. No hospital has used it, and no nursing lead has read how the band looks** |
| 3 | Hospital prices: price lists per scheme, deposits, estimate (role 48) | Next |
| 4 | Hospital access: by ward and shift, own cell for hospital groups, printers for bands (role 1) | Open |
| 5 | Bed board: live beds, find a bed, cleaning status (role 38) | Open |

**Finished when** there is no band without an identity check.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| What is a planned stay? | An own record: who, which day, where, why. **It becomes a stay on the day when the person is there** | A new state of a stay: then every bed page has to know people who are not there |
| Which papers? | **The hospital writes them. We put none in.** Each paper says what happens after a no | Texts from us: a guess about law |
| May somebody say no? | Yes. A no is an answer, so the person is ready. The hospital sees it first | Only a yes: then it is no consent |
| Consent for an operation | **Not here. Both sides read that.** It comes in sprint 24 with a talk | A tap at home |
| New words of a paper | A new paper. Whoever still comes is asked again. The old answer stays with the old words | Change the text: then nobody knows what the yes was for |
| Change of an answer | A new line. No line can be changed or deleted, also not by the program | One field |
| The form | Begins with medicines and allergies of the passport. **Nothing goes to the hospital before the tap** | Send the passport by itself |
| Who reads it? | Medicines, allergies and the reason: only who treats. Whom to call, food and help: also the desk | Everybody with the page |
| The cost | A person of the hospital writes it: whole stay, at least, at most, and what is not in it. Called an estimate everywhere. Old estimates stay | A number from us: we have no hospital prices. Lists come in part 3 |
| Reminder | Once, three days before, only when something is open | Each day |
| Who prepares? | The patient, and a parent for a young child. A code from the desk is needed once | Anybody with the link |
| Switch | `stay-ahead`, for hospitals. Needs `wards` | |

## Part 1 in short
**Hospital, "Beds", "Who comes":** who comes when, who is ready, what is open, who said no, and the next 14 days. Plan a stay, another day, call it off, this person is here. Papers and the list of what to bring.
**Patient, website and app, "Your stay":** the form, the papers with yes and no, the likely cost, the list to tick.

**Database, only added:** `stay_plans`, `stay_papers`, `stay_things`, `stay_forms`, `stay_answers`, `stay_costs`. Nobody can change or delete a line of the last two. **API v1, added:** `/me/stay` and its `form`, `packed`, `papers/{paper}`; `/me/people` has `stay`.
**Each hour:** `stays:remind`.

**Limits:**
- Whoever has no code from the desk cannot prepare. The page says so, and the form is then filled in at the desk on paper. Since part 2 the staff can type it in, with who said it.
- For an adult who cannot decide, nobody else can answer here.
- Papers of a hospital are in the language in which the hospital wrote them.
- A stay does not check if a bed is free on that day.
- The words of patients are not put into the medicine list of the file. A person has to read and ask.
- The money that a medical aid has left is about visits, and the page says so.

**Not proven:** no hospital, patient or lawyer has used it. All names, papers and amounts in the pictures are invented.

## The law and the rules, for part 1
Read on 29 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| National Health Act, [section 6](https://www.acts.co.za/national-health/6__user_to_have_full_knowledge): a person is told about choices, risks and costs, where possible in a language that the person understands | The cost stands there before the day. **To ask: is an estimate in the app enough?** |
| National Health Act, [section 7](https://www.acts.co.za/national-health/7__consent_of_user): consent, and who may give it for somebody else | We only let a parent answer for a young child. Everything else waits for the lawyer |
| [Basics of consent](https://www.medicalprotection.org/southafrica/casebook-and-resources/factsheets/factsheets/sa-consent-the-basics) of a society that protects doctors | Consent for treatment is a talk, not a form. So it is not here |

## Leaders, part 1
| Who | What they do | What we saw as a gap |
|---|---|---|
| [Mediclinic](https://www.mediclinic.co.za/en/corporate/stay-and-visit.html) | Step by step on the internet before the day, with health questions, and [a message after booking](https://www.mediclinic.co.za/content/dam/mc-sa-corporate/downloads/mcsa-pre-admission-kloof.pdf) | **Ahead: used every day.** On the public pages we found no own part per person |
| [Netcare](https://www.netcare.co.za/netcare-hospitals/patient-information/hospital-pre-admission) | Before the day in an own account, also for the family | **Ahead: used every day.** Only for its own hospitals |
| [Epic MyChart](https://mhealthfairview.org/-/media/MHealthFairview/Project/MHealthFairviewOrg/PDFs/Video-Visits/MyChart-eCheck-In.pdf) | Medicines, allergies, papers and payment up to seven days before | **Ahead: medicines go into the file, and payment works.** Made for very large hospitals |

**What we have that we did not find on their public pages:** each paper says what a no means, the hospital sees a no first, and an answer stays with the exact words. We read public pages, not their programs.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| When is there a band? | **Only after somebody looked who this is. Two of three have to fit: name, birth date, a paper with a photo.** The database refuses a band without it too | A rule only in the program: one mistake later it is gone |
| How is the birth date checked? | It is typed as it was said, and the program compares. The page says "do not say the name yourself", and does not show the birth date | A tick "it fits": everybody nods |
| It does not fit | No band. That somebody tried stays written down | Only a message |
| Nobody knows who it is | A band "NOT KNOWN YET", with how to recognise the person. Later a new check and a new band | No band: then nobody can tell two such people apart |
| What stands on the band? | Name, birth date, file number, name of the hospital, and ten numbers by chance | An allergy or a colour: colours mean different things in different hospitals |
| A new band | Ends the old one, with a reason. Whoever scans an old one is warned | Two that work |
| Permission of the medical aid | A person writes it: asked, yes, for a part, no. With number, who said it, days. New words are a new line. The page says when the days are over | A connection: there is no contract and no certificate |
| Deposit | **It lies in the drawer or the account of the hospital, and stands on the cash-up. It never stops anybody.** Without it the bed can be given all the same | A lock: emergency care may not be refused, and the program cannot know what is an emergency |
| What is left | Pays a bill of the same person, or goes back the way it came. When it pays a bill, no money moves: it leaves the deposits and enters the bill in the same drawer | Card in, cash out: nobody could follow it |
| Cash | Only people who have a drawer | A drawer for everybody |
| Things that are kept | Always two people. How a thing looks, never what it is worth. To somebody else than the patient only with two people of the hospital | One name |
| Somebody without the app | The hospital writes the form and the answers, with who said it and who wrote it. Medicines only by people who treat | Only the app |
| Does anything here block a bed? | No. The list shows what is open, the most important first | |
| Switch | `admissions`, for hospitals. Needs `wards` | |

## Part 2 in short
**"Beds", "Taking in":** who has no sure band, what the medical aid has to answer, open deposits, and people who have gone while we still hold something of them. A field for the scanner. Who came in with and without a band, the last 14 days.
**One person:** who is this and the band, things that are kept, medical aid, deposit. A paper for the patient, with room for names.
**The stay:** says when there is no band yet, and when somebody leaves while we still have a deposit or a ring.
**Patient, website and app:** what the medical aid said, and how much deposit is asked and is there.

**Database, only added:** `admissions`, `stay_permissions`, `stay_deposit_asks`, `stay_money`, `stay_checks`, `stay_bands`, `stay_valuables`, `stay_valuable_moves`. Nobody can change or delete their lines. Only a band can end. `stay_forms` and `stay_answers` know who wrote. **API v1, added:** `deposit` and `aid` in `/me/stay`.

**Limits:**
- The band is a strip for a normal printer and needs a clear sleeve. Printers for bands come in part 4.
- The second person at a list of things is chosen from the team. That person does not confirm in an own account: the signature on the paper does.
- A deposit by bank transfer is not matched with the bank file by itself. It is, once it has paid a bill.
- Deposits are not taken online.
- The clerk of the admissions desk takes no cash, unless this person also has the role of reception.
- Nobody is told by a message that the days of a permission are over. The list shows it.
- Scanning needs a scanner that types. The camera of a phone cannot do it yet.
- The care app has no page for it yet.

**Not proven:** no hospital has used it, no printer and no scanner was tried, and nobody wore a band. All names and amounts in the pictures are invented.

## The law and the rules, for part 2
Read on 29 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| The Constitution, section 27(3): nobody may be refused emergency treatment. [LegalWise](https://www.legalwise.co.za/news/national-health-act) writes that this counts for private hospitals too, that it is not free there, and that no law says what an emergency is | A missing deposit or permission never blocks. A person decides |
| [Solutions for patient safety](https://mri.alexu.edu.eg/images/patiden.pdf) of the World Health Organization: look with at least two things, for example name and birth date, and a way for people whom nobody can name | Two things, and the band "NOT KNOWN YET" |
| [A fact sheet from Australia](https://www.safetyandquality.gov.au/sites/default/files/migrated/FactSheet-PatID-Band.pdf): in one hospital a yellow band was read as "do not bring back to life", which was wrong | No colours and no signs on the band |
| [A medical aid](https://testamswww.discovery.co.za/portal/ams/ams-all-about-authorisation) writes that a permission is not a promise to pay everything | The page says: a yes is not yet money |

## Leaders, part 2
| Who | What they do | What we saw as a gap |
|---|---|---|
| [Netcare](https://patient.netcare.co.za/FAQs) | Helps to ask the medical aid before the day. Day hospitals ask [private patients for a deposit](https://www.netcare.co.za/netcare-hospitals/day-hospitals) | **Ahead: used every day.** We found no page where the patient sees the answer and the deposit |
| [Life Healthcare](https://www.lifehealthcare.co.za/patient-information/going-into-hospital/admission/) | The own part is paid when the person arrives. Clear lists of what to bring | **Ahead: used every day.** The patient has to bring the number |
| [Epic Grand Central](https://ehealth.connect-care.ca/epic-systems/epic-modules/grand-central) | The whole way from before the day to going home, with beds, cleaning and transport | **Ahead: far bigger, and real printers and scanners.** Made for very large hospitals |
| Hospitals in Britain, for things that are kept: [one](https://www.dgft.nhs.uk/wp-content/uploads/2024/11/Patients-Property-Policy.pdf), [two](https://www.wihb.scot.nhs.uk/wp-content/uploads/2024/10/Item-9.1.1-24-148-Appendix-1-FP11-Patient-Valuables-Operating-Procedures-v5-August-2024-BM-30.10.24.pdf) | A paper book, two names, a signature when it goes back | The same idea. In a book nobody sees that somebody went home without the ring |

**What we have that we did not find on their public pages:** the database itself refuses a band without a check, a warning when an old band is scanned, and one list of people who left while the hospital still holds something. We read public pages, not their programs.
