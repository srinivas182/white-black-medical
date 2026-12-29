# Sprint 21: Ward care

Started 29 December 2026. Five parts, each its own pull request. Demo: a day on a ward, from the list of tasks to the round.

| Part | What | State |
|---|---|---|
| 1 | Family updates: only with a yes, short messages, visiting times (role 52) | **Done on our side. No hospital and no family has used it, and no lawyer has read how the yes is given** |
| 2 | Ward doctor: round by voice, order sets, answer warnings (role 41) | **Done on our side. No doctor has gone on a round with it, no service for speech is connected, and no hospital has written a set or a time** |
| 3 | Case manager: days given and used, ask for more, explain costs (role 48) | **Done on our side. No case manager and no patient has used it, and no medical aid is connected** |
| 4 | Without network: ward lists on paper, enter later, practise it (role 39) | **Done on our side. No ward has worked with it, no real printer has printed it, and no lawyer has read how the papers and the kept list are handled** |
| 5 | Ward nurse: tasks by time, charts, early warning score (role 39) | **Done on our side. No nurse has worked a shift with it, and no clinical lead has signed a score. The score in the pictures is invented** |

**Finished when** a clinical lead has signed the warning rules. Not met. The rules are never ours.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| What counts as a yes? | **The patient taps it in the own app, or signs a paper.** The ward writes down where the paper lies | A yes said at the bed. We planned that, read the law, and left it out: it asks for a yes in writing |
| And without a yes? | Nothing goes out, not even that somebody is here. The outside page says the same for a wrong link, no yes and a stay that is over | "We cannot say": that already tells it |
| What is it a yes to? | Three things, each with its own tick: is here and when to visit, when I go home, a short word. Nothing is ticked before | One yes for everything |
| Take it back | One button for the patient, or by the ward. **It counts at once: also a page that is open now closes.** A later yes gets a new link and a new code, and old news stays hidden | At the next message |
| Somebody who cannot decide | The hospital writes down who decided and why. We do not say who may | A list of relatives from us: a guess about law |
| A young child | The parent taps it, as for all other things of the child | |
| What does the SMS say? | Only that there is news, and a link. No name of the patient, no ward, no words, no code | The words in the SMS: other people see a screen |
| The code | Six numbers. The patient tells them, or the ward by voice. Never in the message. Five wrong ones close it | A code by SMS: whoever holds the phone reads all |
| What can be told? | Four fixed texts, or up to 240 letters of the ward. For own words a tick is needed: "I have read it once more" | Free text without a second look |
| Bad news | **Never by message.** The page says it above the form. After a death the page of the family closes, and nothing can be sent | A text for it |
| After the stay | The page stays open for two days, then closes | For ever |
| Visiting times | The hospital writes them, for all wards or for one, with own words, how many people, and days that are different. **None from us** | Usual times filled in |
| Switch | `family-news`, for hospitals. Needs `wards` | |

## Part 1 in short
**Hospital, "Beds", "Family news":** how many patients have somebody who may be told, who heard nothing today, who has no yes, the visiting times, days that are different, and 14 days as a chart or a table.
**Hospital, a stay, "Family":** who may be told and what, the ground of the yes, send news, what was told, by whom, and when it was opened. A paper to sign.
**Patient, website and app, "Who may be told":** add somebody, change, take back, a new code, and read everything that was told. Works at home before the day too, and goes along into the stay.
**Family, without an account:** a link and a code, the news, and when to visit today.

**Database, only added:** `family_people`, `family_yeses`, `family_news`, `family_looks`, `visit_times`, `visit_breaks`, `family_links`. Nobody can change or delete a line of the yeses, the news, the looks and the times. The database refuses a yes without a ground. **API v1, added:** `/me/stay/family` and what belongs to it; `/me/people` has `inside`.

**Found by our own tests, and repaired:** two visiting times on the same day were refused without a word on the screen.

**Limits:**
- The program cannot know if own words of the ward name an illness. It asks for a second look.
- Own words of a ward about visiting can hint which ward it is. The name of the ward is never shown to the family.
- Whoever passes on link and code passes on the news. The page asks to keep it private.
- Nobody can answer to a message. The page says: call.
- News goes to phones only, not to e-mail.
- The paper to sign is a draft and says so on it.

**Not proven:** no hospital, patient, family or lawyer has used it. No SMS service is connected. All names, times and words in the pictures are invented.

## The law and the rules, for part 1
Read on 29 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| National Health Act, [section 14](https://www.acts.co.za/national-health/14__confidentiality): the stay itself is confidential too, and the patient has to agree in writing before it is told | No message without a tap or a paper. **To ask: does a tap in the app count as "in writing"?** |
| A [society that protects doctors](https://www.medicalprotection.org/southafrica/casebook/casebook-september-2012/disclosing-patient-records): relatives have no right of their own to know, except parents | We never offer "next of kin" as a ground |
| Adults who cannot decide | **To ask: who may say yes to family news for them, and what has to be written down?** |

## Leaders, part 1
| Who | What they do | What we saw as a gap |
|---|---|---|
| [Vocera Ease](https://www.stryker.com/us/en/acute-care/products/vocera-ease.html), used for example by [Lehigh Valley](https://lvhn.org/ease-app) | Texts, photos and videos to the family during an operation or a stay. The patient signs and chooses who | **Ahead: pictures, and many hospitals.** The family needs an app |
| [Houston Methodist](https://pmc.ncbi.nlm.nih.gov/articles/PMC10037736) | Texts that start by themselves from the hospital program, to people whom the patient named. [Most patients ask for it](https://it.houstonmethodist.org/?p=28420) | **Ahead: measured with real families.** Built for one hospital group |
| [Mediclinic](https://mediclinic.co.za/en/home/visiting-hours.html) | Visiting hours and the number of visitors for each kind of ward, on the internet | We found no news for families, and no page for one patient |

**Better in our design:** one yes for each kind of news, taken back at once also on an open page; the patient reads all that was told; no name in the SMS; no app needed; an automatic stop after a death. **Not better:** no photos, nothing starts by itself, and nobody has used it.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Who may open the file on a ward? | Ward doctors and ward nurses open the story with the notes, **and only of people who have a stay, or had one in the last 30 days**. The rule by ward and shift of sprint 20 stands in front of it. The list of all patients stays closed for them | All patients of the hospital |
| A page of its own for the note? | **No. It is the note that exists**, with speaking, the check of each line and the signature. One story for one patient | A second kind of note: then nobody finds anything |
| Who was seen today? | Whoever has a note about today, signed by a doctor. A note of a nurse does not count | A tap "seen": quick, and it proves nothing |
| Who writes the sets of orders? | **The hospital. None comes from us.** Another doctor than the writer has to sign. The database refuses the own signature | One person alone |
| A change of a set | A new version. The old one is used until the new one is signed. Signed lines cannot be changed, also not by the program | Change it in place |
| What is ticked before? | Nothing, and there is no button for all lines | All lines: quick, and nobody reads them |
| Medicines | **Not in a set and not in a task.** Words with a dose are refused. Medicines on the ward come in sprint 22 | Free text: no check stands behind it |
| Tests that need a talk first | Not in a set. The doctor orders them on the page of the patient | |
| How does a ward call? | How soon, which doctor, what happened, how the patient is, what is needed. Three answers: I come, an instruction, or a colleague takes it | A chat: the reason gets lost |
| How long may an answer take? | **The hospital writes it.** Without its rule nothing gets red | Times from us: a medical rule |
| Nobody answers | The call turns red, the page names the next person with a phone number, and this person gets one message | Call everybody |
| The message to the doctor | "A ward calls you", and a link. No patient, no ward. What can wait for the round sends nothing | |
| Danger to life | Every page with calls says: use the emergency call of your hospital, this is not it | Pretend to be one |
| Early warning score | Not here. It comes in part 5, with rules that a clinical lead signs | |
| Switch | `ward-round`, for hospitals. Needs `wards` | |

## Part 2 in short
**Hospital, "Beds", "Round and calls":** who calls, who was not seen, new results, open tasks, the usual time to an answer, and 14 days as a chart or a table. It looks for news by itself. **One patient on the round:** speak or write the note, order from a set, tasks for the ward, calls, and who is next. **"Sets of orders":** write, sign, new version.
**Care app, "Round and calls":** the same list, answer or make a call, finish a task, open the story and write the note. Orders and sets are on the website.
**Each minute:** `wards:calls` tells the next person.

**Database, only added:** `ward_sets`, `ward_orders`, `ward_tasks`, `ward_calls`, `ward_call_lines`, `ward_call_rules`. Orders, the steps of a call and the rules cannot be changed or deleted. **API v1, added:** `/ward-round`, `/stays/{stay}/round`, `/tasks`, `/calls`; the story has `round`.

**Limits:**
- The program finds a dose by its unit, such as mg. "Give the blue tablet" gets through. People have to know the rule.
- Tasks have no hour and do not come back each day. That is part 5.
- A ward doctor cannot write prescriptions here yet. Whoever also has the role of a doctor can.
- The next person is one phone number, not a plan of who is on call.
- A message can come late or not at all. In a hurry people have to use the phone.
- Pictures are ordered on the page of the patient, not from a set.

**Not proven:** no doctor, nurse or hospital has used it. Speech was tested only with the test service. All names, sets, times and calls in the pictures are invented.

## The law and the rules, for part 2
Read on 29 December 2026, public pages only. **A health lawyer and a clinical lead have to check our reading.**

| What we read | What it means for us |
|---|---|
| Council for health professions, [keeping of records](https://www.hpcsa-blogs.co.za/?p=5329): what is added later has to show who wrote it and when | Orders, answers and notes carry a name and a time |
| The same council, [about changes](https://www.hpcsa-blogs.co.za/patient-records-hpcsa-ethical-principles-and-professional-conduct/): what stood there first stays readable, with the reason for a change | Nothing is changed. A task that is not needed keeps its words and says why |
| **To ask:** may a nurse act on an instruction that a doctor types here, and what may never be ordered this way? | We refuse doses. The rest is a rule of the hospital |

## What studies say, for part 2
- [A study of delays](https://dx.doi.org/10.1007/s11606-016-3654-x): when a patient gets worse and more help comes late, more people die. So the time to an answer stands on the first page.
- [Messages between nurses and doctors in Toronto](https://yorku.ca/yfile/?p=242076): only 3% had the full order of what happened, how it is and what is needed. So the form asks for each of them.

## Leaders, part 2
| Who | What they do | What we saw as a gap |
|---|---|---|
| Netcare [CareOn](https://citizen.co.za/south-coast-sun/?p=226004) | Tests, results and notes on tablets at the bed and outside. [Used in the whole group](https://www.pressreader.com/south-africa/business-day/20221122/281801402962814), with thousands of people | **Far ahead: real hospitals, and machines at the bed.** It belongs to one group. We found no way for others to buy it |
| [Epic](https://www.epic.com/software/acute-and-inpatient-care/) | Chat, alerts and calls on one phone; [sets of orders on the phone](https://healthit.vumc.org/sites/default/files/2022-09/eStar%20Update_October%202022_Clinical%20Changes.pdf); [a summary for the round](https://www.fiercehealthcare.com/ai-and-machine-learning/epic-building-out-agentic-ai-it-also-broadens-focus-beyond-ehrs) | **Ahead: orders on the phone, and machines that write.** Made for big hospitals. |
| [Abridge](https://www.fiercehealthcare.com/health-tech/abridge-launches-gen-ai-tool-inpatient-clinicians-adds-outpatient-orders-feature) | Writes the note of a round from the talk, inside Epic | **Ahead: used by many doctors.** Only as good as the program around it |

**Better in our design:** each call ends with an answer that has a name and a time, and the hospital's own next person is told; nothing is ticked before; a set needs two people; small hospitals can have it. **Not better:** no real use, no orders on the phone, no machines at the bed.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| How are days counted? | The last day that the medical aid said. Only "5 days in all": from the first day on. Both: the earlier one. **The form says: ask them which day is the last one** | A rule for each medical aid: we have none and invent none |
| A no to more days | **What was given before still counts.** The hospital has to write what happens now, and until when | Only "refused" |
| And the patient? | Stays as long as the doctors say. The page says so in three places. **No answer ends a stay or changes a bed** | |
| Asking | A person asks by phone, on the page of the medical aid, by e-mail or letter, and writes it down. One open question at a time | A link to a medical aid: first a contract and a certificate |
| Something is missing from the doctor | A follow-up for a doctor by name, with a day. The answer comes back to the case | A call to the ward |
| Summary for the medical aid | Only lines that a person ticks. Nothing is ticked before, things about health stand apart. **We send it nowhere.** It cannot be changed later | A full copy of the file |
| Codes of illnesses | None. The program proposes none, and the form warns to write only what somebody knows for sure | Codes from the file: after the licence |
| Nights | From the bed board: the ward where the patient lies at midnight. The number can be changed | Typed by hand |
| Prices | Only from a list that two people signed. The one of the first day counts; if there was none, the one of today. **A price is missing: no sum** | A sum with a hole in it |
| What does the medical aid pay? | **We do not guess.** The hospital writes from and to. For somebody who pays alone the sum is filled in | A share by our own rule |
| What does the patient see? | What he pays most likely, the whole sum until today and until home, how it was counted, and what is not in it. Called an estimate | Only at the end, on the bill |
| Who may see what? | Case managers: all. Who only counts costs: no number of the member, nothing about health, no summaries. Nurses and doctors: not these pages | |
| Switch | `stay-cases`, for hospitals. Needs `wards` and `admissions`. Costs also need `stay-prices` | |

## Part 3 in short
**Hospital, "Beds", "Days and costs":** whose days are over or end today, who has no yes, who waits for an answer, who has not heard the costs, and a chart of the next 7 days. **One case:** ask, write down the answer, ask a doctor, make a summary, count the costs, print them, write down a talk.
**Patient, website and app, "Your stay":** what the stay costs until now and most likely until home.

**Database, only added:** `case_asks`, `case_tasks`, `case_papers`, `case_counts`, `case_talks`, and the kind of ward beside each answer. Summaries, counts and talks cannot be changed or deleted. **API v1, added:** `now` in `/me/stay`, `stayNow` in `/me/people`. The costs are also in "my data".

**Limits:**
- Nobody is told by a message when days run out. The number stands in the menu and on the first page.
- Only nights and days come by themselves. Medicine, theatre and material are typed until sprint 22 and 25.
- The estimate is not a bill. The bill of a stay comes in sprint 25.
- The program cannot see if a medical aid breaks the law with a no. A person has to know that.
- Not in the care app.

**Not proven:** no hospital, medical aid or patient has used it. All names, numbers, days and prices in the pictures are invented.

## The law and the rules, for part 3
Read on 29 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| Council for Medical Schemes, [guide for members](https://www.medicalschemes.com/files/Consumer%20Education%20Material/PMB_ConsumerGuideBookLet.pdf): emergencies and a list of conditions are paid in full | We never write what a medical aid pays. **To ask: should the form remind people of this after a no?** |
| [Regulation 15D](https://www.acts.co.za/medical/r1262_15d__standards_for_managed_health_care.php): decisions follow written rules, based on evidence | The reason of a no is written down, with number and name |
| [Regulation 15J](https://www.acts.co.za/Medical/r1262_15j__general_provisions), [explained for doctors](https://www.mondaq.com/Article/823744): a medical aid may see records about the treatment | A summary is allowed. We still show only what a person ticks, and ask if the patient knows it |
| [A guide of a medical aid](https://bankmed.co.za/wcm/medical-schemes/bankmed/assets/find-a-document/benefit-guides/2025/bankmed-prescribed-minimum-benefits-for-in-hospital-treatment.pdf): a yes before the stay is no promise to pay everything | The patient reads "estimate, not a promise" |

## Leaders, part 3
| Who | What they do | What we saw as a gap |
|---|---|---|
| South African hospital groups, for example [Life Healthcare](https://www.lifehealthcare.co.za/careers/vacancies/case-manager-general-life-fourways-hospital/) and [Mediclinic](https://careers.mediclinic.co.za/SouthernAfrica/job/Mediclinic-Bloemfontein-Hospital-Case-Manager-Bloe-Cnr-Kellne/1054139801/) | Own case managers, trained nurses, and messages to medical aids from computer to computer | **Far ahead: real contracts and links.** We read only adverts for jobs, not their programs. What the patient sees during the stay is not described there |
| Medical aids, for example [Momentum](https://knowledge.momentum.co.za/help/obtaining-authorisation-for-major-medical-benefits) and [Polmed](https://www.polmed.co.za/members/managed-care/hospital-benefit-management/) | The hospital has to ask when a stay takes longer | Each one has an own way. The hospital needs one list for all |
| Epic with [a link to payers](https://www.fiercehealthcare.com/payers/look-elevance-healths-push-streamline-clinical-reviews?rand=57452) | The payer reads what it needs during the stay. It reports 60% fewer cases that wait because something is missing | **Ahead: nobody types.** Made for the United States |

**Better in our design:** one list for all medical aids, a no always has a next step, no guess and no hole in a sum, and the patient reads the costs while still in the hospital. **Not better:** no link to any medical aid, no messages, no real use.

---

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| What stands on the list? | Bed, name, birth date, file, day of the stay, allergies with their source, open calls, open tasks, room to write, phone numbers | The whole file: many pages that nobody finds anything in |
| Nobody wrote down an allergy | **"Nobody wrote anything down. Ask the patient."** The list never says "none" | An empty line: people read it as "none" |
| Why is somebody here? | Only when a person asks for it, and never on the list that a computer keeps | Always |
| Medicines | **Not on it, and no words with a dose.** The paper says: use the medicine paper of your hospital. Medicines come in sprint 22 | A list that may be old: dangerous |
| The network is gone already | A computer of the ward keeps a fresh list, renewed every 3 minutes while somebody works, locked with the own code of that person, gone after 12 hours. **It uses the page `/desk` that reception has since sprint 10** | A computer that is always on and open to everybody |
| Loose pages | Ward, time and page number stand on each page | |
| Typing it in later | Patient by patient. The time starts empty. Marked "From paper, typed in by", with the name on the paper, both times, and never mixed with live lines | Free text for the whole ward |
| A wrong line | Is marked as wrong and stays readable | Delete it |
| Nothing was written | A person has to say so: "Nothing stood on the paper" | Count silence as done |
| When is everything in? | When nobody is missing **and somebody who typed nothing has compared the papers** | One person alone |
| How often to practise? | **The hospital writes it. None from us** | Every three months: our guess |
| Switch | `ward-paper`, for hospitals. Needs `wards` | |

## Part 4 in short
**Hospital, "Beds", "Without network":** print the list of a ward, get a computer ready, see what is not typed in, numbers, practice, and a chart of the hours without network. **When the line is gone:** the bar at the top leads to the list, own code, print. **Afterwards:** begin and end of the time, then each patient, then the second person. **Card for the wall:** four steps and the numbers.

**Database, only added:** `ward_numbers`, `ward_gaps`, `ward_prints`, `ward_lates`, `ward_gap_looks`, `ward_drills`, `ward_drill_rules`. Prints, lines, looks, practice and rules cannot be changed or deleted. Printing without network is written down when the line is back, once.

**Found while testing:** the first print had no page numbers. Our own content policy had thrown the rule away without a word. Now a test looks for it.

**Limits:**
- Without power there is no printer. The card says: write names and beds down by hand. A computer with its own battery and a printer on emergency power are for the hospital.
- A computer has to be made ready by each person, once. Nobody is forced to.
- A patient who came during the failure is taken in as usual afterwards. Then the lines can be typed.
- Results of tests, warning scores and medicines are not on the list.
- Not in the care app. Paper lines are not yet in "my data" of the patient.

**Not proven:** no ward, no printer, no real failure. All names, numbers and times in the pictures are invented.

## The law and the rules, for part 4
Read on 29 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| Council for health professions, [about changes](https://www.hpcsa-blogs.co.za/patient-records-hpcsa-ethical-principles-and-professional-conduct/): later entries carry a date and a full signature, the original stays readable | Two times, two names, nothing is deleted |
| A [guide for doctors](https://www.medicalprotection.org/docs/default-source/pdfs/Booklet-PDFs/sa-booklets/medical-records-in-south-africa---an-mps-guide.pdf): mark a late entry as late | "From paper, typed in by" stands on each line |
| **To ask:** are the papers part of the record, how long are they kept, and may a list lie locked on a computer for 12 hours? | The paper says "where your hospital says", and not "shred it" |

## What studies say, for part 4
- [76 reports about failures](https://pmc.ncbi.nlm.nih.gov/articles/PMC7647128): in 46% there was no procedure, or nobody followed it. Often the wrong person was the problem. So name and birth date stand on each entry, and practice has its own page.
- [Two hospitals](https://pmc.ncbi.nlm.nih.gov/articles/PMC6620179): papers written during a failure were not complete afterwards. So the page counts who is missing.
- The [SAFER guide](https://www.healthit.gov/wp-content/uploads/2025/06/SAFER-Guide-2.-Contingency-Planning-Final.pdf) of the United States asks for paper forms and trained staff.

## Leaders, part 4
| Who | What they do | What we saw as a gap |
|---|---|---|
| Epic, [three levels](https://www.rwjbh.org/documents/epic/epic-downtime-tip-sheet.pdf) | A second system to read, a web page, and one chosen computer on each unit that works also without network | **Ahead: medicines and results are there too, and it has been used for years.** What was written on paper is typed in like other notes. We found no count of who is missing |
| Oracle, [724Access](https://www.oracle.com/uk/corporate/accessibility/templates/t2-16273.html), for example in [Australia](https://www.nh.org.au/?p=24200) | A laptop and a box with paper on each ward | Same |
| Netcare [CareOn](https://netcare.co.za/NewsHub/Articles/pioneering-electronic-medical-record-system-a-game-changer-for-hospital) | Electronic files at the bed in South Africa | We found no public page about what a ward does when it fails. That does not mean there is none |
| The public laboratories in South Africa | Their [plan had no answer](https://www.scielo.org.za/pdf/samj/v114n12/06.pdf) for the attack in June 2024 | The best reason to practise |

**Better in our design:** typing in is a task with an end, a second person compares, the list never says "no allergies", and practice has a date. **Not better:** no medicines and no results on paper, and no real use.


---

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| A second list of tasks? | **No. The tasks of the round got an hour, and can come back** | An own list: two lists, and things fall between them |
| When is something late? | 30 minutes over the hour. Our own choice for the list, it says nothing about health | Red at once: soon nobody looks at red |
| Not possible now | A reason and a new hour. Name and reason stand beside it | Delete it |
| A task was missed for hours | It comes back once, at its next planned hour, not five times | |
| Who planned it? | Everybody sees the name. How often a doctor wants somebody measured is not changed by a nurse | |
| Hand over | **It ends only when the other one takes it.** Until then the first name stays | Give it away with one tap: then nobody has the patient |
| Which score? | **None from us.** The hospital writes it: ages, values, points, what follows. The page links to NEWS2, and we fill in nothing | NEWS2 filled in: a medical decision of ours |
| Who signs? | Another person than the one who wrote it, and a doctor, as the clinical lead. A signed one never changes, a new version needs a new signature | |
| Something was not measured | **No sum with a hole.** The page names what is missing, the task stays open, and an older sum says that it is older | A half sum looks better than the patient is |
| Children and pregnancy | No score, unless the hospital has signed one for exactly these people. Where a pregnancy is possible, no score before somebody asked | |
| Colour | Follows from what the hospital wants to be done, not from the number | Limits of ours |
| After the score | The next measurement is planned: the shorter time of doctor and hospital. One tap opens the call to a doctor, with the values filled in | Call by itself: then nobody has looked at the patient |
| Is it an alarm? | **No.** Each page says: danger now, use the emergency call of the hospital | |
| Switch | `ward-nurse`, for hospitals. Needs `ward-round` | |

## Part 5 in short
**Hospital, "Beds", "Tasks by the hour":** who needs a doctor, late, now, later, my people or everybody, who has no nurse, and what was done each hour. **The chart of one person:** score, last and next measurement, measure, correct, call, plan, hand over, and one line for each value, each with its table. **"Warning score":** write, compare, sign, new version. **Care app:** the list, done, not now, measure, call, take over and hand over.

**Database, only added:** hour, repeat and kind on `ward_tasks`; `ward_task_moves`, `ward_cares`, `ward_scores`, `ward_score_rules`. Reasons, hand overs and scores cannot be changed or deleted, a signed score neither.

**Found while testing:** the chart showed signs with our own two steps of colour beside points of the hospital. That would have been a limit of ours, so they are gone. And a finished task sent the nurse to the page of the round; now it stays on the list.

**Limits:**
- No message on the phone when something is late. The list and the menu show it.
- A score can be right and the patient still in danger. It never replaces looking.
- No link to monitors at the bed. Everything is typed.
- Writing and signing a score, planning, and correcting only on the website.
- Not yet in "my data" of the patient. No medicines: they come in sprint 22.

**Not proven:** no ward, no nurse, no real patient. Every name, value and point in the pictures is invented. **The sprint counts as finished only when a clinical lead has signed the rules of a real hospital.**

## The law and the rules, for part 5
Read on 29 December 2026, public pages only. **A lawyer and a clinical lead have to check our reading.**

| What we read | What it means for us |
|---|---|
| The Royal College of Physicians, [NEWS2](https://www.rcplondon.ac.uk/projects/outputs/national-early-warning-score-news-2) and its [summary](https://www.rcp.ac.uk/media/ctulqqbn/news2-executive-summary_0.pdf): free to use when the College is named and the charts are not changed | We link to it and copy nothing. A hospital that writes it down names the source |
| [Questions about NEWS2](https://news.ocbmedia.com/faq/): not for children or in pregnancy | The program is silent there, until the hospital signs another one |
| **To ask:** does a program that adds points count as a medical device in South Africa? | The switch stays off for real patients until there is an answer |

## What studies say, for part 5
- [Cape Town](https://pmc.ncbi.nlm.nih.gov/articles/PMC6937946), and the [trial before it](https://pmc.ncbi.nlm.nih.gov/articles/PMC4374204): a chart with a score made nurses write down more, but not call for help more often. **So the call is one tap away, filled in, and the page shows until then that nobody has called.** If that helps is not proven.
- [Writing at the bed on a screen](https://www.ndorms.ox.ac.uk/publications/672214) took 150 seconds instead of 215 on paper. That was another program.
- [A look at stays in hospital](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC6236204/) after such a change: mixed. We promise nothing about it.

## Leaders, part 5
| Who | What they do | What we saw as a gap |
|---|---|---|
| Epic, [Brain](https://epicsupport.sites.uiowa.edu/node/281), for example at [Vanderbilt](https://www.vumc.org/vclic/node/236) | The shift of a nurse on one line of time, with medicines | **Ahead: medicines, monitors and years of use.** We found nothing about a hand over that waits for a yes |
| Netcare [CareOn](https://netcare.co.za/NewsHub/Articles/pioneering-electronic-medical-record-system-a-game-changer-for-hospital) | Files at the bed in South African hospitals | **Ahead: real wards, and devices at the bed.** Public pages do not show the tasks of a nurse |
| Columbia, [CONCERN](https://www.dbmi.columbia.edu/concern-study/) | Learns from how often nurses look at somebody | Research. It needs years of data, and we have none |

**Better in our design:** no half sum, a score that two people signed, the hand over needs a yes, and from the score to the doctor in one tap. **Not better:** no monitors, no medicines, no real use.
