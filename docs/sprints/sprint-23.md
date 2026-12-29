# Sprint 23: Emergency

Started 30 December 2026. Five parts, each its own pull request. Demo: a chest-pain patient from ambulance to theatre.

| Part | What | State |
|---|---|---|
| 1 | Ambulance page: request and place, nearest able team, the trip closes the data (role 67) | **Done on our side. No ambulance service has used it, no real car has driven for it, and no lawyer has read what a crew may see** |
| 2 | First hour: order sets, emergency summary with a reason, handover (roles 24, 42) | **Done on our side. No emergency department has used it, and no doctor has read the examples** |
| 3 | Pay after care: never before, unknown person, later claim (role 15) | Next |
| 4 | Always on: a second site takes over, practise the switch, alarm rules (role 1) | |
| 5 | Emergency board: colours and timers, unknown patient, bays (role 42) | |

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
| [TrakCare](https://intersystems.com/trakcare/settings-departments), InterSystems | Emergency as a part of a whole hospital program: orders, medicines, handovers, going home | **Far ahead: orders and medicines in one step.** The page does not say when something counts as late, and who decided it |

**Better in our design:** no time without a signature of the own doctors; a reason in words that the patient reads; the page says who has read a card; nobody takes over without having read the newest line; the crew of the own house and the department are on one page. **Not better:** no video, no monitor, no direct order for tests or medicines, no real use.
