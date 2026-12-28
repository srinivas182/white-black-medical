# Sprint 20: Admission and beds

Started 29 December 2026. Five parts, each its own pull request. Demo: a person is admitted to a bed.

| Part | What | State |
|---|---|---|
| 1 | Prepare at home: forms and consent, cost and own part, what to bring (role 51) | **Done on our side. No hospital and no patient has used it, and no lawyer has read a paper** |
| 2 | Admissions: authorisation and deposit, identity band, valuables (role 37) | Next |
| 3 | Hospital prices: price lists per scheme, deposits, estimate (role 48) | Open |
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
- Whoever has no code from the desk cannot prepare. The page says so, and the form is then filled in at the desk on paper. The staff cannot type it in yet (part 2).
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
