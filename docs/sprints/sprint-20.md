# Sprint 20: Admission and beds

Started 29 December 2026. Five parts, each its own pull request. Demo: a person is admitted to a bed.

| Part | What | State |
|---|---|---|
| 1 | Prepare at home: forms and consent, cost and own part, what to bring (role 51) | **Done on our side. No hospital and no patient has used it, and no lawyer has read a paper** |
| 2 | Admissions: authorisation and deposit, identity band, valuables (role 37) | **Done on our side. No hospital has used it, and no nursing lead has read how the band looks** |
| 3 | Hospital prices: price lists per scheme, deposits, estimate (role 48) | **Done on our side. No hospital has written its prices, and no contract of a medical aid was compared** |
| 4 | Hospital access: by ward and shift, own cell for hospital groups, printers for bands (role 1) | **Done on our side. No hospital has written a rule, no lawyer has read it, and no band printer was used** |
| 5 | Bed board: live beds, find a bed, cleaning status (role 38) | **Done on our side. No hospital has given a bed with it, and nobody who cleans has used the page** |

**Finished when** there is no band without an identity check. **Met in the program:** the database refuses it, and tests show it (part 2). Not yet seen in a hospital.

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

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Whose prices? | **Only those of the hospital. We put none in**, and no code of a tariff | A list to start with: somebody would use it as it is |
| What is a stay made of? | Things with names of the hospital, counted by night, day, minute or once. A package is one thing, counted once | Fixed kinds from us: each hospital sells it in another way |
| Night or day? | Both exist. For a planned stay of 2 nights the program proposes 2 nights, or 3 days | Only nights: one large group counts calendar days |
| For whom? | One list for people who pay themselves, one for each medical aid, and one for a plan if it differs | One price for all |
| No list for this medical aid | **It says so, and takes no other list by itself.** A person can choose one | The list of people who pay themselves, without a word |
| When does a list count? | **After a second person said yes**, from its first day on. Whoever changed a price cannot say yes. The database says so too | One person |
| Change of an agreed list | Never. A new list begins with the old prices, and a raise if wanted | Change it: then nobody knows what somebody was told |
| Many prices | Pasted from a spreadsheet, or a file. All lines are taken, or none, and it says which line is wrong | Skip wrong lines: then prices are missing in silence |
| A price is missing in an estimate | No sum. Write it, or name it as not in it | A sum with a hole |
| What does the medical aid pay? | **The program does not guess.** It shows what was written about the permission. A person writes from and to | A share worked out by us |
| Who pays alone | From and to are the whole sum, and can be changed | |
| Deposit | The hospital writes a rule: nothing, a part of what the patient pays at most, or a fixed amount. **It only proposes.** A person asks, and nobody is sent away | Ask by itself |
| Was it right? | After the stay a person chooses its bills. Then the page shows told and billed | Find the bills by date: another visit would be counted too |
| Switch | `stay-prices`, for hospitals. Needs `wards` and `stay-ahead` | |

## Part 3 in short
**"Beds", "Prices of a stay":** lists and their state, medical aids of people who come without a list, what a stay is made of, the rule for deposits, and told against billed.
**One list:** write, paste, ask for a yes, compare with the list before.
**Estimate:** choose what the stay will have, the sum stands there at once, send it. After the stay: how close was it.
**Admission:** the rule proposes the deposit.
**Patient, website and app:** how the estimate was counted, line by line.

**Database, only added:** `stay_items`, `stay_lists`, `stay_list_prices`, `stay_deposit_rules`, `stay_estimates`, `stay_bills`. An agreed list and its prices cannot be changed, also not past the program. **API v1, added:** `lines` in the `cost` of `/me/stay`.

**Limits:**
- A bill is still made by hand from the services of the centre. The lists do not make a bill yet (sprint 25).
- Rules inside contracts, for example "the first 3 days in one price, then by day", are two things that a person counts.
- An estimate needs a planned day. Somebody who comes at once has none.
- "Told against billed" counts only stays whose bills somebody has chosen.
- The name of a medical aid has to be written as in the files. Capitals and spaces do not matter, other spellings do.
- Prices are with VAT.

**Not proven:** no hospital has used it. Every price and every medical aid in the pictures is invented.

## The law and the rules, for part 3
Read on 29 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| Consumer Protection Act, [section 15](https://www.acts.co.za/consumer-protection/15_pre_authorisation_of_repair_or_maintenance_services): in the cases that it names, nobody may charge more than the estimate without a new yes | **To ask: does it count for a stay in a hospital?** Until then the page says "estimate, not a promise", and keeps every number that was told |
| [Basics of consent](https://www.medicalprotection.org/southafrica/casebook-and-resources/factsheets/factsheets/sa-consent-the-basics): costs can be told with a written estimate that shows the parts | The patient sees how it was counted |
| Health professions, [booklet 19](https://hpcsa.co.za/Content/upload/professional_practice/ethics/Booklet_19_Guidelines_on_matters_relating_to_ethical_billing_prcatices_June_2024.pdf) about bills, June 2024 | Doctors with their own bill are named as not in it. To read with the lawyer |
| The government works on [rules for how prices are set](https://www.sanews.gov.za/south-africa/transparent-tariff-determination-needed-address-high-private-healthcare-costs) | Prices stay in lists that a person can change from a day on |

## Leaders, part 3
| Who | What they do | What we saw as a gap |
|---|---|---|
| [Mediclinic](https://www.mediclinic.co.za/en/corporate/fixed-fees/glossary.html) | Fixed prices for planned operations. The quote names a price for each day more. Its list for people who pay themselves is public | **Ahead: real prices, used every day.** We found no quote that people with a medical aid can follow line by line |
| [Life Healthcare](https://www.lifehealthcare.co.za/media/4345/life_private-fixed-fees-faq_june2026_v1.pdf) | Fixed prices, and says clearly what is not in them, such as surgeon and X-rays | **Ahead: real prices.** For people who pay themselves |
| Hospitals in the USA | [Estimates for people who pay themselves are a duty](https://www.aha.org/fact-sheets/2023-02-24-fact-sheet-hospital-price-transparency). [Experian](https://www.experian.com/content/dam/marketing/na/healthcare/brochures/price-transparency-fact-sheet-2025.pdf) sells a tool that also looks how right they were | **Ahead: joined with insurers.** Large and made for one country |

**What we have that we did not find on their public pages:** a second person for each price list, no sum when a price is missing, and told against billed on the same page. We read public pages, not their programs.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Who may open which ward? | **The hospital writes its own rule. We have none**, and it is off until the owner turns it on | A rule from us: nobody asked us, and each hospital works in another way |
| Which ward is mine? | The one where I am planned now, and a time before and after that the hospital writes | The ward of my contract: wrong as soon as somebody helps out |
| Who sees all wards? | Roles that the hospital ticks. At least one | None: then nobody can help when a plan is wrong |
| Whom does it meet? | **Before it counts, the page names everybody who would see no ward** | Find out at night |
| An emergency | **"I need it now": a reason, and it opens at once.** Nobody has to say yes first | Ask somebody: that costs time |
| Afterwards | Another person looks at each one: right or not. Nobody looks at the own one. The database says so too | Only a list that nobody reads |
| What does the closed door say? | Which ward. No name | "No access": then nobody knows whom to call |
| Lists | People of other wards are counted, not named | Leave them out in silence |
| Somebody on no ward | No ward decides. The role counts, as before | Close it too: then the practice of the hospital stands still |
| Own cell for a group | **The cell says about itself "only for this group". Only while it is empty.** Then nobody else can be opened there, not with a yes either | A note that people have to remember |
| Existing centres | The program moves nobody | Move by itself: cannot be undone |
| Size of a band | The hospital writes what stands on the box. The page is exactly as large | A fixed size |
| Which code? | Bars as before, or a square | Only bars: long ones bend around a thin wrist |
| Printing | The computer of the hospital prints the page | Speak to the printer ourselves: needs a program on each computer |
| Switch | `ward-access`, for hospitals. Needs `wards`. The band belongs to `admissions` | |

## Part 4 in short
**"Beds", "Who opens what":** the rule, who would be left out, everything that was opened on another ward, who opened most, a chart of 14 days.
**The closed door:** which ward, "I need it now", and back to the page where the person wanted to go.
**"Wards and shifts", "Size of the bands":** size, bars or square, a test band with a made-up name, and a field that says if the scanner reads it. Another size has to be tested again.
**HQ, "Cells" and "Open a centre":** "only for one group", and the question to which group a new centre belongs.

**Database, only added:** `ward_access_rules`, `ward_openings`, `ward_opening_looks`, `band_settings`, `cell_groups`. Rules, openings and looks cannot be changed or deleted by the program. **API v1:** the answer 403 with `other_ward` is new, only where a hospital turned its rule on.

**Limits:**
- The door stands in front of the file, the story, the stay, the admission and the planned day. A bill, a visit or a prescription that somebody opens from another list still follows the role alone.
- The search for patients still shows names to roles that may search.
- Ward nurses and ward doctors still do not open the patient file. What they need of it comes with the ward record in sprint 21.
- In the app somebody at a closed door is sent to the website to write the reason.
- An opening stands there until somebody looks. Nobody is called about it.
- The program prints with the window of the browser. Somebody has to choose the printer and 100 percent.
- A group in its own cell does not see its hospitals together on one page.

**Not proven:** no hospital has written a rule, and no band printer and no scanner was used. We only measured the page: 279 by 25 millimetres, one page.

## The law and the rules, for part 4
Read on 29 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| [MPS on personal information](https://www.medicalprotection.org/southafrica/hub/record-keeping/sa-protection-of-personal-information): name the employees who need patient information, and give each one an own password | Own sign-in for everybody, and a rule that the hospital writes down |
| [Rules for health information of 6 March 2026](https://www.gov.za/sites/default/files/gcis_document/202603/54268gon7198.pdf) under the privacy act. The list of who has to follow them begins with insurers and medical schemes | **To ask: do they touch a hospital, for example as an employer?** |
| [Health professions, about confidentiality](https://werksmans.com/the-legal-and-ethical-processing-of-healthcare-information/) | When somebody opened a patient without a reason, the page says: ask your information officer if the patient has to be told |

## Leaders, part 4
| Who | What they do | What we saw as a gap |
|---|---|---|
| [Hospitals in South Australia](https://avant.org.au/resources/when-is-it-appropriate-to-access-medical-records) | "Break the glass": a window asks for the reason, the opening is marked, and a team can look at it | **Ahead: used every day.** The same idea as ours |
| [Hospitals in Great Britain](https://www.gov.uk/government/news/the-difficult-reality-of-inappropriate-access-to-health-and-care-records-by-staff) | Rights by role. A page of the government says that this alone does not keep people to their own patients | This is the gap that a ward and a shift close |
| [Netcare CareOn](https://netcare.co.za/NewsHub/Articles/pioneering-electronic-medical-record-system-a-game-changer-for-hospital), [MEDITECH](https://ehr.meditech.com/global/meditech-south-africa), South Africa | Records for whole hospital groups | **Ahead: many hospitals, many years.** We found nothing public about access by ward |
| [Zebra](https://www.zebra.com/gb/en/products/spec-sheets/printers/desktop/zd510-hc.html) | Printers and bands made for hospitals. [Adult bands of 25 by 279 millimetres](https://prod-www.zebra.com/content/dam/zebra_dam/en/guide/portfolio/healthcare-guide-solution-wristband-en-us.pdf) | **Ahead: tested material.** We print on them, we do not replace them |

**What we have that we did not find on their public pages:** the page names who would be locked out before the rule counts, the ward follows the plan of the shifts, and a size of band counts as ready only after a scan. We read public pages, not their programs.

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| How does the board stay fresh? | It asks for news every 15 seconds, only while somebody looks, and says when it was last fresh. **Without internet it says so in red** | A line that stays open: more to run and to repair |
| Somebody is typing | What is typed stays | Load the page again |
| What does a bed have? | **Words of the hospital, no list from us** | A list from us: each hospital has other beds |
| Who may lie where? | **No rule.** The program sorts the beds and says what stands against each one. Every free bed can be given | A program that chooses: it does not know the person |
| Free soon | "May go", as before, and new: a likely day. Written as a guess, without a name | Only what is free now |
| A bed for somebody who comes | It is held from the day on, or from now on. **To give it to somebody else needs a reason. It is never locked** | A lock: then an emergency waits before an empty bed |
| How many hold one bed? | One. The database says so too | A calendar for each bed: too much for the first step |
| Who sees the page for cleaning? | Whoever cleans, and whoever gives beds. **No name of a patient, and not why a bed is empty** | The whole board |
| In which order? | What somebody put first, then beds that are needed today, then who waits longest | By ward |
| When is a bed late? | By the number of the hospital. No number: no bed is late | A number from us |
| How is it cleaned? | The page does not say it. The hospital has its own rules | Our list of steps: we are no experts for infections |
| Which number in the chart? | The one in the middle of a day | The average: one bed that stood empty all night spoils it |
| Swap two people | Not here. Move one, clean, then move the other | In one step |
| Switch | `bed-board`, for hospitals. Needs `wards`. Holding a bed needs `stay-ahead` too | |

## Part 5 in short
**"Beds":** live, what each bed has, what is held, what may be free today. New charts: from empty to clean, and waiting for a bed.
**The stay:** what the bed should have, then the beds in three groups: fits, free but look first, free soon. A likely day to go.
**A planned stay:** what the bed should have, and a bed that is held. The wishes go with the person.
**"Cleaning":** one card for each bed, one large button: "I clean it now", then "It is clean". Take over, something is broken, this one first with words for the cleaner.
**"Wards and shifts":** words for what beds have, and the own aim in minutes.

**Database, only added:** `bed_marks`, `bed_holds`, `bed_cleanings`, `cleaning_aims`, and new columns in `beds`, `stays`, `stay_plans`. **API v1:** nothing new.

**Limits:**
- Nobody gets a message that a bed has to be cleaned. The page and the number in the menu show it.
- The care app has no page for it. The website works on a phone.
- A bed can be held for one planned person at a time.
- Beds of several hospitals do not stand on one board.
- How long a cleaning takes is counted also when the function is off, so the chart does not begin empty.
- The time for a bed begins with the question for it, not with the arrival in the emergency room.

**Not proven:** no hospital has used it. All beds, words and minutes in the pictures are invented.

## The law and the rules, for part 5
Read on 29 December 2026, public pages only. **The person for infection control of a hospital has to check it.**

| What we read | What it means for us |
|---|---|
| [Practical manual of the health department](https://knowledgehub.health.gov.za/system/files/elibdownloads/2023-04/National%2520Infection%2520Prevention%2520and%2520Control%2520Practical%2520Manual%2520%2528Web%2520version%2529.pdf) about infection control. We found it, and did not read all of it | **To ask: does somebody have to look at a bed after it was cleaned, before it can be used?** Today whoever cleans says it |
| [CDC and the African network for infection control](https://www.cdc.gov/healthcare-associated-infections/hcp/cleaning-global/procedures.html): how to clean where money is short | We name no steps and no product |

## Leaders, part 5
| Who | What they do | What we saw as a gap |
|---|---|---|
| [Epic](https://epic.com/epic/post/mobile-teamwork-faster-bed-turnaround), USA | Cleaners take jobs on a phone. One group of hospitals names 7 minutes less for each bed | **Far ahead: used in large hospitals, joined with transport** |
| [Oracle Health](https://www.oracle.com/ua/customers/silver-cross-hospital/), USA | Names 30 percent less time for cleaning in one hospital | **Ahead: measured in real use** |
| [Kontakt.io](https://kontakt.io/?p=13884) | Small senders notice that somebody has left, and tell the cleaners | **Ahead: by itself.** Needs devices in the whole house |
| [Bed system of Gauteng](https://www.southafrica.info/about/health/electronic-bed-management-210416), South Africa, 2016 | Beds of several hospitals on one page. The department named at least two hours less waiting in some of them | **Ahead: real use, several hospitals.** We found nothing about how it goes today |

**What we have that we did not find on their public pages:** the reasons against each bed in plain words, a held bed that is never locked, and a cleaning page that says that it carries no name of a patient. We read public pages, not their programs.
