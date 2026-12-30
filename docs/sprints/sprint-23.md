# Sprint 23: Emergency

Started 30 December 2026. Five parts, each its own pull request. Demo: a chest-pain patient from ambulance to theatre.

| Part | What | State |
|---|---|---|
| 1 | Ambulance page: request and place, nearest able team, the trip closes the data (role 67) | **Done on our side. No ambulance service has used it, no real car has driven for it, and no lawyer has read what a crew may see** |
| 2 | First hour: order sets, emergency summary with a reason, handover (roles 24, 42) | **Done on our side. No emergency department has used it, and no doctor has read the examples** |
| 3 | Pay after care: never before, unknown person, later claim (role 15) | **Done on our side. No desk has used it, and no lawyer has read when an emergency is over** |
| 4 | Always on: a second site takes over, practise the switch, alarm rules (role 1) | **Done on our side. Practised on one computer only: there is no hosting and no second place yet** |
| 5 | Emergency board: colours and timers, unknown patient, bays (role 42) | **Done on our side. No emergency department has used it, and no real sorting system is in it** |

**Finished when** the board is back within 5 minutes when a site fails. **From others:** the sorting system of the hospital.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Is this the emergency number? | **No, and each page of a centre says so, on top, with the numbers to tap.** Before sending, a person ticks: nobody is in danger now, or I have called | Replace the number: a page can be without internet, and nobody may hear it |
| Whom can a centre ask? | Services that it lets in itself. It has seen the licence on paper and types its last day. After that day the service cannot be asked | A list of services from us: we have checked none |
| One service, many centres | **One account for the service.** It keeps its teams once, and each centre is apart | An account in each centre: then a control room looks into ten lists |
| Several services at once | Yes. The first one that says yes gets it, and the others see it at once | One after the other: slow |
| What does a service read before its yes? | From where, to where, when, and what the crew has to be able to do. **No name, no illness** | Everything: then five companies know who is ill |
| An address that somebody typed | Can be the home of the patient. **Before and after the trip only the area stands there** | Show it: that is how we had it first |
| When does it close? | In the moment when somebody with a name has taken over. The service keeps numbers, area and times | After some hours |
| Who opened it? | Each person of the service who reads about the patient stands in the list of the centre | |
| Which team? | **Able comes before near.** Level and what is in the car, as the service has ticked it. Then the shortest way in a straight line, always with the age of the place | A map with traffic: needs a contract and costs money |
| When will it come? | The control room types its own guess. If the time is over, the page says so in red | A time from the program: it would be invented |
| Where is a crew? | It shares the place with a tap. Only the newest one is kept, and it is forgotten when the team has finished | Follow all the time |
| The car breaks down | The control room gives the trip back, and the others are asked again, with a message | Begin from zero |
| The patient is in the car | Nobody can simply end it any more. Only the handover ends it | |
| Levels | The words of the South African rules: planned, intermediate, advanced. **A person decides which one is needed** | The program proposes one |
| Money | Nothing about it. A bill goes from service to centre, outside of the program | |
| Switch | `ambulances`, for every centre | |

## Part 1 in short
**Centre, "Ambulances":** ask in four short parts, or from the file of a patient; follow each step with its time; write to the crew; who waits for a yes; how long each part takes; trips each week as a chart with a table. **Services and places:** let a service in, new licence, end it, own doors with a point.
**Control room, website:** requests with the nearest able team, yes or no, own teams and people.
**Crew, website on the phone:** one large button for each step, share the place, call the centre, hand over to a person with a name.

**Database, only added:** inside each centre `ambulance_links`, `ambulance_places`, `ambulance_asks`, `ambulance_steps`. For the services `ambulance_services`, `ambulance_teams`, `ambulance_people`, `ambulance_doors`, `ambulance_sends`: no patient and no name of a centre stands there. Nobody can change a step.

**Found while looking at the pictures:** a typed address stood in the list of every service that was asked, and stayed there after the trip. It can be the home of a patient. Repaired before the pull request, with a test.

**Limits:**
- **No link to the emergency centres 112 or 10177, and none to the program of an ambulance company.** A service that has its own program types twice.
- A straight line is not a road. A team behind a river looks near.
- The place comes only when the crew taps. No car is followed.
- No sound in the control room. A message goes to three people at most, and the page looks for news every 10 seconds.
- Without internet the crew has no page. It writes on paper, as today.
- The crew uses the website. The care app does not have these pages.
- What a crew sees and does (sprint 15) and this trip are two pages, not joined yet.
- A trip does not stand in the health passport or in "my data" of the patient yet.
- The program does not check a licence. It knows only what the centre has typed.

**Not proven:** no service, crew or control room has used it. All names, services, places and times in the pictures are invented.

## The rules, for part 1
Read on 30 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| [Rules for ambulance services, 2017, needs](https://www.acts.co.za/national-health/n1320_annexure_a__requirements): a service works under a licence, for a level. At least two people in an ambulance | Licence day and level stand here. How many people sit in a car, we do not ask |
| [The same rules, part 5](https://www.acts.co.za/national_health/n1320_27__information_concerni): the service keeps its own record for each patient | **Our page does not replace that record.** After the handover nothing stands there any more. To ask: does the service need a copy before? |
| [Draft standards, 2021](https://www.gov.za/sites/default/files/gcis_document/202102/44161gon94.pdf), with a [final text of 2022](https://lawlibrary.org.za/akn/za/act/gn/2022/2819/eng@2022-12-02): one fixed way to arrange a transfer, to fetch, to bring and to hand over; times are watched at each stage | Four steps with their time, and a handover with a name. **We have read a summary of the draft, and not the final text** |

## What studies say, for part 1
- [Children in Johannesburg who had to move to another hospital](https://pmc.ncbi.nlm.nih.gov/articles/PMC6376918): people spoke of waiting, too few trained crews, bad talking between the places, and missing equipment. So the request asks first what the crew has to be able to do. It is one small study with talks, and shows no number.
- [A public ambulance service in a South African city](https://www.journals.ac.za/sajpec/article/view/5879/3745): long waits between the arrival at the hospital and the handover. So "arrival to handover" is a bar of its own here.
- We found no study that shows that a page like this makes a patient better. We do not promise it.

## Leaders, part 1
From public pages, 30 December 2026. We have not used these products ourselves.

| Who | What they do | What we saw as a gap |
|---|---|---|
| [VectorCare](https://www.vectorcare.com/feeds/service/scheduling-transportation), USA | A hospital asks all its transport partners at once, from inside its record, and sees when they come | **Far ahead: many partners, links to large hospital programs.** Its page says that it is for trips that are no emergency. We found nothing there about what a partner reads before its yes |
| [Western Cape](https://d7.westerncape.gov.za/news/emergency-services-technology-solution-first-its-kind-africa), South Africa | A public service with 45,000 to 50,000 patients each month. The crew writes on a device, and the hospital knows when it comes | **Far ahead: real emergencies, a whole province.** It is the program of that service. If a private centre can ask there, the page does not say |

**Better in our design:** a service learns who the patient is only after its yes and loses it with the handover; one page for many centres that never see each other; no distance without its age; a small clinic can use it without a large hospital program. **Not better:** no map, no traffic, no own program of a service connected, no real use.

---

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| What is needed to begin? | **Why somebody came, and how. No name, no file** | A file first: then care or the record waits |
| Which clock counts? | From the door. If the own crew tapped "at the door", that time counts. The time of the server, not of the phone | From the first click |
| When is something late? | **Only after minutes that the hospital wrote and a doctor signed.** Counted from the door | Times from us: we do not invent any |
| Who writes a set? | The hospital. A doctor who did not write it signs. No medicine and no dose can stand in it | Sets from us |
| Who opens a set? | Nurses and doctors of the department, with their name. **To decide by the clinical lead:** without a doctor beside the bed? | Only doctors |
| Who signs? | The role of a GP or a ward doctor. "Emergency nurse and doctor" is one role for two jobs, so it cannot sign | Give this role the signature |
| The card of the patient | Number of the card, a reason to choose, **and a reason in own words that the patient reads**. For one person, one hour, and closed when the patient leaves | Without a card: **stays closed until a health lawyer has confirmed the rule** |
| What colleagues know from a card | The page says who has read it. With one tap this person writes for all what must not be given. A mistake is taken away with a reason, and both stay readable | Open the card for everybody: more people than needed |
| From the crew | Everything it wrote, live. **One person reads and takes over, once.** If the crew writes something new, the old page does not count | |
| Handover | In the order that the hospital has signed. An empty part says that it is empty. **Somebody else takes over, who has read the newest line** | A known order from a book: belongs to somebody else, or needs a permission |
| Without a signed order | One free text, and the page says so | No handover |
| Order of the list | Late lines, then handovers, then the longest wait. **The page says that this is not who is most ill** | Colours: part 5, with the sorting of the hospital |
| Switch | `first-hour`, for every centre, off until somebody turns it on | |

## Part 2 in short
**First hour (list):** who is here with minutes, late lines, handovers that wait, who is on the way; who came each week as a chart with a table; how long each part takes.
**One patient:** clock, "must not get" on top, what has to be done, measured numbers over time with the numbers of the crew, words, card, file, handover, every step with name and time.
**Sets and handover:** write, sign, new version.

**Database, only added:** `hour_forms`, `arrivals`, `arrival_lines`, `arrival_tasks`, `arrival_handovers`. In `emergency_looks` a card can now belong to a trip or to somebody who has arrived. The database itself refuses that somebody takes over from himself, that a signed set changes, and that a line changes.

**Found while looking at the pictures:** a nurse had read an allergy on the card, and the doctor who took over saw "Nobody has written an allergy". That was true for the program and dangerous for the patient. Now the page says who has read the card, and one tap writes it on top for all. Repaired before the pull request, with a test.

**Limits:**
- **A test in a set is a reminder.** The order for the laboratory or for pictures is still made on the page of the patient, and needs a file.
- **Not the record of giving a medicine.** What was given is written as words. It is not compared with allergies.
- Numbers measured here stand on this page and as one line in the story of the patient. They do not go into the chart of a stay.
- After the handover to a ward, the bed is still given on the page of the beds.
- Without network the page does not work. Paper has to lie ready.
- The page looks for news every 10 seconds and has no sound.
- It is the website, also on a phone. The care app does not have it.
- "Must not get" compares nothing. People read it.

**Not proven:** no nurse and no doctor has used it. All sets, minutes and the order of the handover in the pictures are invented examples.

## The rules, for part 2
Read on 30 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| [National Health Act](https://www.saflii.org/za/legis/consol_act/nha2003147.pdf): it recalls that nobody may be refused emergency treatment | Nothing on this page asks for money, a name or a file before care |
| [The same Act, section 14](https://source.acts.co.za/national-health-act-2003/14__confidentiality.php): information goes to others only with a written yes, by law or a court, or if the public is in serious danger | A card is a yes that the patient gave before. To ask: is it enough, and what holds for somebody who cannot answer? |

## What studies say, for part 2
- [Johannesburg, 15 talks with ambulance crews](https://journals.sagepub.com/doi/ref/10.33151/ajp.18.913): nobody there to take over, interruptions, and the same patient handed over several times. So the crew hands over once, to a name.
- [Johannesburg, a thesis](https://open.uct.ac.za/items/822e6b4c-70e3-4dc6-9678-4363f2345fc1/full): the memory words for a handover were little known, and crews knew others than the hospital. So each hospital writes one order in own words.
- [Order sets, a review of 2012](https://pubmed.ncbi.nlm.nih.gov/22980699/): a benefit is likely, and good proof is missing.
- [Checklists for badly injured patients, a review of 2019](https://link.springer.com/article/10.1007/s00068-019-01181-7): more steps may be done, and it is not proven that patients do better. **We do not promise it either.**

## Leaders, part 2
From public pages, 30 December 2026. We have not used these products ourselves.

| Who | What they do | What we saw as a gap |
|---|---|---|
| [Pulsara](https://www.pulsara.com/josh-jordan), USA | One channel for each patient, for crew and hospital, with [video and pictures of the heart trace](https://www.pulsara.com/blog/10-ways-pulsara-helps-during-time-sensitive-emergencies) | **Far ahead: real use in many hospitals, video, monitors connected.** On the pages that we read we found nothing about sets that a second doctor signs |
| [TrakCare](https://intersystems.com/trakcare/settings-departments), InterSystems | Emergency as a part of a whole hospital program: orders, medicines, handovers, going home | **Far ahead: orders and medicines are part of the same program.** The page does not say when something counts as late, and who decided it |

**Better in our design:** no time without a signature of the own doctors; a reason in words that the patient reads; the page says who has read a card; nobody takes over without having read the newest line; the crew of the own house and the department are on one page. **Not better:** no video, no monitor, no direct order for tests or medicines, no real use.

---

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| When does money begin? | **When the emergency is over.** Gone home: at once. Handed over inside the house: only when a nurse or a doctor has written that it is over | When the first hour ends: then somebody is asked in theatre |
| What is stopped before that? | For this file: new bills and discounts, sending a bill, a link to pay, payments at the desk, deposits, asking a medical aid, writing down an own part, new payment plans, overviews and reminders | Only a warning |
| What is not stopped? | A patient who opens the own page and pays an old bill alone. Money that a payment service has taken already is written down | |
| If nobody writes that it is over? | 30 days after the handover the program lets go by itself. This is a technical limit, and not a rule of care | For ever: then a forgotten tap blocks a desk |
| Somebody without a file | **The program cannot know who it is, and stops nothing.** The page for a new bill says that somebody without a file is here now, and asks if it could be this patient | |
| Who writes what was done? | The care team, from the own price list, only after the first hour. It sees its finished lines as a help | The program turns lines into services: they are free words, and can tell an illness |
| What does the desk read? | Name, times, services. **Not why somebody came, no words of the team, not where somebody went** | |
| Who makes the bill? | A person. The services are filled in | By itself |
| Nobody pays twice | One emergency, one bill. A second one only after the first is cancelled. Not beside a request to a fund, and not after "not to charge" | |
| Name comes later | Number and birth date have to fit. Everything moves into the file. Never into a second one | |
| Road Accident Fund, injury at work, employer | Asked on their own forms, outside of the program. We write down day, number and answer. If they say no, somebody chooses again | Send it from here: each one has its own forms and rules, and we know none |
| Last days | **We deliver none.** The hospital types a day and what has to happen. It stands on top when it has come | A list of last days: a wrong one costs money |
| Not to charge | One asks with a reason, another one says yes. The database refuses the own yes, except where nobody else could say it | |
| Message | One, by hand, without an amount, and it says that there is no hurry. Never after a death | By itself on the next day |
| Paper | Times, services, and if the care team wrote that it was an emergency. No illness. Before printing the page asks whom it is for | |
| Switch | `after-care`, for every centre | |

## Part 3 in short
**After care (list):** what the desk can do, what waits for the care team, who has no name, days that have come; by the week of leaving as a chart with a table; who pays; days from leaving to the bill.
**One emergency:** over or not, what was done, name, who pays, bill or form outside, a day to look again, not to charge, every step with name and time, a paper with the times.

**Database, only added:** `after_cares`, `after_care_lines`. A bill keeps its old shape: which emergency it is for stands in `after_cares`.

**Found while looking at the pictures:** the page said that the program stops every question about money "for them", and one of these people had no file. For somebody whom the program does not know, it can stop nothing. Now it says so, and the page for a new bill asks. The paper could also have told an employer something about an illness, so the page asks first whom it is for. Both repaired before the pull request.

**Found by the checks on GitHub:** made-up patients of sprint 22 could not be made between midnight and ten in the morning, because "ten hours ago" was yesterday. It touched only the demo, and never the program. Repaired, and a test makes the demo at three times of a day now.

**Limits:**
- If the desk opens a new file and nobody puts the emergency into it, bills are possible. A person has to think of it.
- "Yes, all of it" is the only way to end a request outside. A part that was paid is not counted here.
- Money from outside is not written into the books. It stands in the bank and in the page for income only when somebody types it there.
- The costs of a stay after the emergency are another list (sprint 21).
- An employer who pays is not joined with the page for employers yet.
- The message goes out only if the file has a phone and messages are wanted.
- It is the website, also on a phone. The care app does not have it.

**Not proven:** no desk and no care team has used it. All people, prices, funds' numbers and answers in the pictures are invented.

## The rules, for part 3
Read on 30 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| [Answer of the Minister of Health in parliament](https://pmg.org.za/committee-question/38101/): no fee before emergency services, and nobody may be refused | The program stops the desk, and does not only remind it |
| [Medical Schemes Act, regulation 8](https://www.acts.co.za/medical/r1262_8__prescribed_minimum_benefits): a medical aid may not forbid that care begins before it has said yes | No question to a medical aid during an emergency |
| [Which costs a medical aid has to pay](https://core.ac.uk/download/230878296.pdf): an emergency is one of the groups that the law names | The page for the own part says it already: think first, perhaps the patient owes nothing |
| [Road Accident Fund, a court of appeal, 2008](https://www.saflii.org/za/cases/ZASCA/2008/18.html): a hospital can ask the fund itself for its costs | "Road Accident Fund" is one of the choices. **What the fund accepts, and until when, we do not say** |

## What studies say, for part 3
- [A private emergency department in Tshwane, 2014, people without a medical aid](https://wiredspace.wits.ac.za/bitstreams/1e0a42ab-2b2e-42d2-a69c-8e70666b73ed/download): it counted who came, how long they stayed, and why moving them to a public hospital took time. It is one house and three months.
- [A report of June 2026](https://www.dailymaverick.co.za/article/2026-06-16-zimbabwean-mothers-deadly-ordeal-highlights-migrant-healthcare-crisis-after-sa-hospital-demands-upfront-payment-/): a newspaper writes that a woman in Johannesburg died after money was asked for first. It is a report, and no judgment.
- We found no study that shows that a stop in a program changes what a desk does. We do not promise it.

## Leaders, part 3
From public pages, 30 December 2026. We have not used these products ourselves.

| Who | What they do | What we saw as a gap |
|---|---|---|
| [Oracle Health Emergency Medicine](https://oracle.com/health/service-lines-departments/emergency-medicine) | Writes care down and collects what can be billed from it. A [short registration](https://www.niagarahealth.on.ca/files/his_tip_sheets/ED-EmergencyMedicinePatientAccess-EDQuickRegistration2024-10-111126Approved.pdf) also for people who cannot say who they are | **Far ahead: what was done comes by itself, a whole hospital program.** We found nothing there about a stop for questions about money |
| [A hospital in the USA](https://reliasmedia.com/articles/137676-ed-registration-time-cut-from-30-minutes-to-15), with an own page | The desk gets a sign when the first examination has ended, and comes then | **Proven in one house.** It is a sign for the desk, not a stop |

**Better in our design:** the server refuses, not only the page; the desk reads no illness; an emergency has one bill at most; no last day is invented; not to charge needs two people. **Not better:** services are tapped by hand, no form of a fund, no money from outside in the books, no real use.

---

# Part 4 (23D): always on

Goal: the emergency board is back within 5 minutes when a site fails. All of it stands in [second-site.md](../second-site.md).

## Plan and decisions, part 4
| Question | Decision | Why not the other way |
|---|---|---|
| Who switches? | Two people with their codes, by a command on the second site | By itself: with two sites nobody can tell a dead site from a broken line. Then both would write |
| Is the first site off? | A person says it with a name. If it still answers, the program stops it itself | Take silence for off |
| An old site comes back | It asks first. No answer: it stands still, until two people decide | Go on: this is how two truths begin |
| How is "stop" kept? | In the database, which then refuses every line, also after a new start | Only in the program: a worker or a table change would go past it |
| Where does the second site look? | Mostly into its own copy: program, keys, time of the last line | Believe what the first one says about itself |
| Who calls when the first site is dead? | The second one, from the copy of the duty weeks. It writes nothing | Only a service outside. We have none yet |
| Emergency pages | Counted alone. Two bad ones in 5 minutes wake somebody at any hour | Two percent of all pages: a hospital at night would never reach it |
| Nobody planned, no test alarm | Alarms of their own, in the daytime | |
| Reading during the failure | **Nothing. Paper** | A copy to read is what the leaders have. It is our largest gap here |
| Switch | None for centres. Without a second address nothing is on | |

**Only for HQ:** no centre and no patient sees anything of it, except the page "We are not here at the moment".

**Database, only added:** `site_terms`, `site_beats`, `site_practices`, two columns in `watch_minutes`.

**Found while looking at the pictures:** the button "Try again" was white on white, because this page has no React and the colours come with it. Repaired, and it can be read without colours too.

**Limits:** no page to read during a failure. After a switch everybody signs in again. Work that waited in the memory is lost, except messages. The numbers of minutes and days are our own choice.

**Not proven:** no hosting, no real line between two sites, no person woken at night, no full cell. The numbers in the pictures are invented, those in second-site.md are measured.

## Leaders and rules, part 4
Read on 30 December 2026, public pages only. We have not used these products ourselves.

| Who | What they do | What it means for us |
|---|---|---|
| Epic, as hospitals describe it ([one](https://www.rwjbh.org/documents/epic/epic-downtime-tip-sheet.pdf), [two](https://public.powerdms.com/CCOR/documents/3432254)) | A copy to read, a small website with the basics, and marked computers for when the network is gone | **Far ahead.** We have paper only |
| [Amazon, pair of databases](https://docs.aws.amazon.com/en_en/AmazonRDS/latest/UserGuide/Concepts.MultiAZ.Failover.html) | Switches by itself, usually in one to two minutes | Use it for a broken machine. Ours is for the whole place |
| [PostgreSQL](https://www.postgresql.org/docs/17/warm-standby-failover.html) | Says that the old one has to be told, and that it does not bring a tool for it | That is what we built |
| [Law on personal information, section 19](https://www.medicalbrief.co.za/?p=155243), and the [rules on health information of 6 March 2026](https://justice.gov.za/legislation/notices/2026/20260306-gg54268gon7198-Paia-Regulations-Amended.pdf) | Protect against loss, and check regularly that it works | Practices are written down with a day. **A lawyer has to check our reading** |

---

# Part 5 (23E): the emergency board

Goal: everybody in the emergency department sees who is here, how urgent the team says it is, where each patient lies, and whose time is over.

## Plan and decisions, part 5
| Question | Decision | Why not the other way |
|---|---|---|
| Which sorting system? | **None from us.** The hospital writes names, order, meaning and minutes, and a second doctor signs. We offer only six colours to choose from | Build in a known one: it belongs to somebody else, or needs a permission, and a mistake of ours would hurt somebody |
| Who gives a colour? | A person with a name. **The program never proposes one**, also not from numbers | A score from us: that can be a medical device |
| No colour yet | Stands on top, before every colour | At the end: then nobody looks |
| From when do the minutes count? | The first colour from the door. A new colour from the moment it was given. The same colour again starts only "look again" anew | Always from now: then looking again would hide a long wait |
| Somebody has to wait longer now | Words are needed | |
| A new version of the colours | Old ones stay readable, and somebody has to look again | Turn them into new ones by themselves |
| When does the wait end? | When somebody writes which doctor is there | |
| Bays | Written by the hospital. One patient each, kept by the database. A room for several people is possible | |
| Not cleaned | It says so, and stops nobody | Lock the bay: an emergency does not wait |
| Somebody without a name | The number counts. It never changes, also when the name is found. A band to print. A warning when two are here | An invented name: it can sound like a real one |
| Screen on the wall | Its own page. Names, reasons and words **are not sent** to it | Hide them in the page: then they are still there |
| Sound or a call | **None.** It says so | An alarm that rings all day is an alarm that nobody hears |
| Switch | `emergency-board`, for every centre, only together with `first-hour` | |

**Database, only added:** `arrival_bays`, `arrival_sorts`, three columns in `arrivals`. The colours use `hour_forms`, with the same rule of two people as the sets.

**Found while looking at the pictures:** in the room where people wait, somebody without a colour stood at the end of the list. And the top line said only that a colour is missing, while the time of three others was over. Both repaired, with a test.

**Limits**
- The band has no code to scan. It is not joined with the bands of the wards (part 22D).
- No orders from the board. They are made on the page of the patient.
- The care app does not have it. The website works on a phone.
- The screen on the wall needs a person who has signed in.

**Not proven:** no emergency department has used it. All people, colours, names and minutes in the pictures are invented.

## Studies and leaders, part 5
Read on 30 December 2026, public pages only. We have not used these products ourselves.

| Who | What we read | What it means for us |
|---|---|---|
| [Three private hospitals in South Africa](https://pmc.ncbi.nlm.nih.gov/articles/PMC8956917) | Nurses gave almost a quarter of the patients a colour that was not urgent enough | Looking again matters as much as the first colour. We only remind, and do not check |
| [A district hospital in South Africa](https://pmc.ncbi.nlm.nih.gov/articles/PMC6277536) | Many were seen later than the system wants | The page shows "in time" for each colour, for the hospital itself |
| [One hospital in Germany](https://www.jmir.org/2024/1/e45593/XML) | The minutes were taken off the screen. The most urgent waited less after that, all together waited longer | **Minutes on a screen can also do harm.** So the order of the colours counts first, and a hospital can leave the minutes empty |
| [A review of 11 studies](https://eprints.whiterose.ac.uk/id/eprint/86585/1/SHTI210-0389.pdf) | Boards change how people work. Nothing shows that patients do better | We do not promise it |
| [Epic](https://epicsupport.sites.uiowa.edu/epic-resources/asap-emergency-department) | Numbers are written on the board itself, expected patients stand there, doubles are joined | **Far ahead:** orders, results and years of use |

