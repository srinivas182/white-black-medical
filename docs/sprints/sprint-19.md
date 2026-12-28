# Sprint 19: Launch of wave 2

Started 28 December 2026. Five parts, each its own pull request. Demo: claims from 10 centres are paid.

| Part | What | State |
|---|---|---|
| 1 | Results for everyone: all centres, watch questions, improve words | **Done on our side. No real centre has it, and no number on the page comes from a real patient** |
| 2 | Teach centres: training for orders and results, help articles, champions | **Done on our side. Nobody has learned with it yet, and no trainer has read the lessons** |
| 3 | Claims live: first 10 centres, daily watch, better checks (role 15) | **Done on our side. No centre sends real claims: there is no contract, no certificate and no open medical aid** |
| 4 | More cells: third cell, automatic cell setup, cost alarms (role 1) | **Done on our side. No server is rented, and no real second cell exists** |
| 5 | Hospital base: wards, beds and stays, hospital roles and shifts, visit becomes a stay | **Done on our side. No hospital has used it, and no clinical or nursing lead has read it** |

**Finished when** 90% is paid at the first try. **From others:** a clinical lead and a nursing lead for the hospital. **Going live is a decision of the owner.** We build what a launch needs, with made-up data, and write down what waits.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| How do all centres get it? | With the waves that exist since sprint 7. Six functions of results now have a second look before each step: not only errors of pages, also how patients fare | An own way for results: two ways that drift apart |
| What is looked at? | Told too late, not read in time, not opened, questions answered too late, words not understood. The last 14 days | Only errors: a page can work well while nobody reads it |
| What is too much? | **HQ writes it, with who decided it and when. We put none in.** Without it no new centre gets the function | A number from us: that would be a guess about safety |
| When it is too much | **It pauses by itself, and never goes back by itself.** Who has it keeps it, and HQ gets a message | Take it away: a result that is gone is worse than a late one |
| After a person has looked | It goes on. If the next night is still bad, it pauses again | |
| How often is it counted? | Once a night. Numbers older than two days stop the next step | Each minute: much work, and the same answer |
| Few cases | Under 30 it says "too few", and does not stop the first centres | Wait for them: with three centres that takes months |
| What does HQ see? | Sums only. **A number from fewer than 5 centres or 10 cases is hidden. The answer good or too much stays** | All numbers: with two centres everybody knows whose they are |
| Which words fail? | Taps for 100 people who opened it. From 100 people on | Count taps: then the most common test always looks worst |
| Did new words help? | Compared only from 100 people on each side, and only called better or worse when chance is unlikely (about once in twenty) | Show both numbers and let people guess |
| New words for a signed text | **The signed words stay until a doctor has signed the new ones.** Before, patients saw nothing in between. HQ has to say if the old words are wrong: then they are gone at once | As before |
| What holds a centre back? | Counted each night: no own laboratory, no second person, no doctor, no words chosen. With the next step for the call | Ask each centre |
| Care app | The list "Results" of the website is there now too, and says which new results still come from an old laboratory system | |
| Switch | None: the pages are for HQ. The page of the care app comes with `result-inbox` | |

## Part 1 in short
**HQ, "Results":** what to do now, four numbers, the five looks with their limit, each function with how many centres have it and how many can use it, centres to call and why, words to make better, results shown and opened by week, doubts of patients, how long they waited, which tests raise questions.
**HQ, "Words about tests":** new words beside the signed ones with the changes marked, and before against after.
**HQ, "Updates":** the same reason stands there when the next step waits.
**Care app, "Results":** what cannot wait on top, values after a tap, read, answer a question, "I called", "the patient knows it".

**Database, only added:** `result_weeks`, `result_looks`, `result_needs`, `result_limits` (nobody can change or delete a line of the last one). **API v1, added:** `/results`, `/results/{work}` and its `answer`, `called`, `told`. The start page has `results`.
**Each night at 04:50:** `results:measure`.

**Limits:**
- A tap "not understood" has no centre, on purpose. So this number is for the whole cell.
- Which words somebody read is taken from the day when the result was opened. On the day of a change that can be wrong by some hours.
- The numbers are of one cell. There is no sum over all cells.
- "Not opened" also counts patients without a phone, as long as nobody wrote down a call.
- When new words are signed, other languages show English until two native speakers have read them again.
- In the app nobody can write down who stands in. That is on the website.

**Not proven:** no centre, doctor or patient has used it. Every number in the pictures is invented.

## The law and the rules, for part 1
Read on 28 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| The council of health professions has a booklet about care from a distance ([booklet 10, 2021](https://foh.fra1.digitaloceanspaces.com/activity/14666/article/RnMy1UigBepNcPjogLRmHxE8VCYh47hOUueRcZq9.pdf)) | We found no clear page about results in an app. **To ask: how long may a patient wait for an answer?** |
| POPIA: only what is needed, and only for its purpose | HQ gets sums over many centres, and what a centre has not set up. No name, no value, no words of a patient |

## Leaders, part 1
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Ampath](https://www2.ampath.co.za/patients/lab-results), South Africa | Patients get results 48 hours after the test with a yes of the doctor, else after 9 days. Some only from the doctor | **Far ahead: real patients.** Ours waits for the doctor too, and shows the words of the doctor with it |
| [Epic](https://www.epic.com/epic/post/memorial-hermann-health-system-clinicians-use-epics-ai-tool-to-help-patients-better-understand-test-results/), USA | A computer writes a first note about the result, the doctor checks it. One hospital group had 32% fewer questions after that | **Ahead: measured with real patients** |
| [Stanford Health Care](https://pmc.ncbi.nlm.nih.gov/articles/PMC12374212/), USA | Asked its doctors how good such drafts are | **Ahead: it was studied** |

**Why it matters:** in a [survey in the USA](https://bloustein.rutgers.edu/?p=76158) about two of three people saw their result before they heard from anybody. One in three of them understood it only fairly well or badly.

**Their gap, as far as their pages show:** none of them says that a rollout stops by itself when patients wait too long, or shows which words fail. That does not mean that they do not do it.

**Our score, own judgement, minimum 9:** stops by itself 9, nothing about a patient at HQ 9, new words beside the old ones 9, honest with few cases 9, care app 9, look 9. **Below our minimum:** used by a real centre **0**, limits decided by a real person **0**, computer drafts for each result **0** (waits for the decision where such data may go).

## What we need from others, for part 1
**A doctor and the quality lead, half an hour:** the five limits, for example how many urgent results may be told too late. **A health lawyer:** how long may a patient wait for an answer? **The owner:** which centres get results first, and when.

# Part 2: Teach centres

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| One long course or small steps? | 13 steps of one or two minutes in four courses: order and read, take samples, laboratory, tell patients. Each person sees only what belongs to the own work and to pages that are open there | One course for all: a nurse then sits through the laboratory |
| What does a step ask? | One question about the program, with three answers. Where we have a film, it can be watched there. **No medicine is taught and nobody gets a certificate** | A test with marks: people are then afraid of it |
| A wrong answer | It says so, and is **not kept anywhere** | Count the tries: that is a mark in disguise |
| What does the manager see? | Course done or not. Not when, not how often | Everything: then it becomes a control of people |
| Something in the program changes | Only the step about it is new again, for everybody | Do the whole course again |
| Answers | 13 short ones, three lines at the most, in the words of the buttons. **A test fails when a button in an answer does not exist** | Long pages: nobody reads them beside a patient |
| Did it help? | Yes or no. We keep how many, with a scrambled mark so nobody counts twice. HQ sees a number from 10 people on | With a name |
| Words that nobody finds | Only when somebody taps "Tell HQ". The words are kept scrambled. **They can be read only when 5 people in 3 centres miss the same.** Thrown away after 90 days | Write down every search: names of patients would be in it |
| Champion | One person in each centre. A manager asks, **that person says yes or no**. Only a yes brings the name to HQ. She can stop or hand over at any time, and the one before stays until the next one says yes | The manager names somebody |
| Pay, points, a race | None, on purpose | |
| What does HQ see? | For each centre: everybody, some, or nobody has learned it. Never who, never how many. Courses in percent from 5 centres on | Numbers of people: in a small centre that is a name |
| Who is called first? | Centres where something is missing (from part 1) **and** nobody has learned it. When all have learned it, the page says that training will not help there | A list by name of the centre |
| Trainers of HQ | A new topic "Orders, samples and results" when they plan a training | |
| Switch | `teach`. Off: the pages and the card on My day are gone, and what was done stays | |

## Part 2 in short
**Centre, Help, "Short lessons":** the next step, four numbers, the courses, answers with a search, the champion, and for managers the team. **My day:** how many minutes are left, or the question to be the champion.
**HQ, Training, "Lessons about results":** what to do now, centres trained, with a champion, to call, answers that fail; where training and trouble meet; courses; did our answers help; looked for and not found; champions, and news for them.

**Database, only added:** `lesson_steps` and `champions` (each centre sees only its own), `champion_names`, `champion_news`, `teach_counts`, `answer_votes`, `answer_gaps`, `answer_wishes`. **API v1:** nothing.
**Each night at 05:05:** `teach:count`. It also throws old searches away.

**Limits:**
- Only on the website, which works on a phone. Not in the care app.
- English only. Staff pages have no other language yet.
- Steps are not counted in the practice centre, and the lessons do not check what somebody did there.
- The version of a step is raised by us, by hand, when the program changes. Nothing forces us, except for the names of buttons in the answers.
- A question with three answers shows that somebody has read it, not that somebody can do it. The topic of the trainer is for that.
- What somebody has learned stays while the centre exists, also after the person has left.

**Not proven:** nobody has learned with it. All numbers in the pictures are invented. Whether trained centres make fewer mistakes can only be seen with real ones.

## The law and the rules, for part 2
Read on 28 December 2026, public pages only. **A lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| POPIA wants a yes to be free, about one thing, and with knowledge of it. Nobody may be pushed ([a law firm explains](https://www.cliffedekkerhofmeyr.com/en/news/publications/2020/Employment/employment-alert-2-november-POPI-and-consent-dont-get-caught-in-your-own-net.html)) | The champion reads what HQ sees before the yes. A no has no reason and no consequence here. **To ask: is a yes at work free enough when a manager asks?** |
| Records about staff need a purpose, and may not be kept longer than needed ([another one](https://bowmanslaw.com/insights/south-africa-ai-in-the-workplace-2-of-6-popia-considerations/)) | Done or not, and nothing more. **To ask: how long may it stay after somebody has left?** |

## Leaders, part 2
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [GoodX](https://courses.goodx.co.za/), South Africa | Free online courses for each role, with exercises in a copy of the program, and certificates. Paid courses with points for health workers | **Far ahead: many more courses, and people use them.** Ours are smaller and stand inside the program |
| [athenahealth](https://www.athenahealth.com/knowledge-hub/ehr/implementation), USA | A person leads the training, live classes, own learning, a catalogue, and training for somebody who becomes the expert of the practice | **Ahead: people who train, and many years** |
| [Epic](https://klasresearch.com/archcollaborative/report/epic-ehr-initiatives-2023/506), USA | Courses for doctors who want to become very good at it. Those who took part find it worth it, and want more chances to use it | **Ahead: measured** |

**What studies say:** in [one hospital](https://link.springer.com/article/10.1186/s12911-015-0154-6) helpers on two wards did not work equally well, and how managers chose them played a part. A [training of a large clinic](https://pmc.ncbi.nlm.nih.gov/articles/PMC9382368) made people more sure of themselves, still after six months. Both were hospitals in the USA, so nobody knows if it is the same in a small centre here.

**Their gap, as far as their pages show:** none says that it shows where missing training and a missing setup come together, or that only the changed step comes back. That does not mean that they do not do it.

**Our score, own judgement, minimum 9:** small steps for each role 9, only what changed is new 9, answers in the words of the buttons 9, champion with an own yes 9, HQ sees who to call and no names of learners 9, look 9. **Below our minimum:** used by a real person **0**, number of courses beside GoodX **3**, lessons in the care app **0**, other languages for staff **0**.

## What we need from others, for part 2
**Somebody who trains centres, one hour:** read the 13 steps and 13 answers beside the pages. **Three people of a centre** (doctor, nurse, laboratory), fifteen minutes each: do the lessons while we watch. **A lawyer:** the two questions above.

# Part 3: Claims live

**The goal of the sprint, 90% paid at the first try, is not proven.** Everything runs with made-up medical aids. We can only show that it is counted right.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Who lets a centre begin? | **A super admin of HQ, one centre after the other.** Before that nothing new goes to a real switch, also when certificate and medical aid are there | By itself when all is green: then nobody has talked to the centre |
| What has to be there? | A link, the real switch, its certificate, one open medical aid, the practice number, a code for a service, somebody who confirms codes. **Without these it is not possible** | Trust a list on paper |
| What may be missing? | The list of codes, and the weeks side by side. Then HQ writes why. A new practice has no old system to compare with | Always all: a new practice could never begin |
| How many? | Ten, as the plan says. Then somebody of HQ writes another number, with who decided it | No end |
| What does "paid at the first try" mean? | The first thing that comes back after a claim went out the first time is: paid in full. A question, a part, a no, or silence is not. **Repaired and paid later does not make it good.** Our own mistake, taken back before an answer, counts for nothing | Only "accepted by the switch": that looks much better and helps nobody |
| What is watched each night? | Refused at the door, no answer after all tries, not paid at the first try, no word in the time that is allowed | Only the first |
| What is too much? | **HQ writes it, with who decided it and when. We put none in.** Without it no centre can begin | A number from us |
| When it is too much | The next centre waits, and the person on call gets a message. **Claims on their way go on, and open centres stay open** | Stop everything: then nobody is paid |
| What does HQ see? | Of a centre that said yes: how many were sent, paid, wait. Money only as a sum over all centres. Medical aids and weeks only from 5 centres on. **A name of a medical aid that HQ did not write itself is called "Other"** | All: a centre could type anything into that field |
| Better checks | A claims person writes one from seven kinds. **It is tried on the claims of the last 180 days: how many came back, and how many were paid all the same.** A second person turns it on | A computer writes them: nobody would know why |
| What does a check do? | It warns before the claim is finished. It never changes a claim, never stops it, never chooses a code | |
| Nightly counts that fail | New on "On call": results or claims not counted for 30 hours. That closes the gap 904 of part 1 | |
| Switch | `claims-better` for the page and the own checks. **The yes of HQ before the first real claim has no switch: it is a lock** | |

## Part 3 in short
**HQ, Claims links, "Claims live":** what to do now, four numbers, each centre with what is missing, let it begin, stop, look again; what is too much; answers by week; paid at the first try by medical aid; money that waits.
**Centre, Claims, "Paid at the first try":** the number against the goal, what comes back most, own checks with what they would have done, by week, how they came back.
**Centre, Claims, link:** "Before your first real claim".

**Database, only added:** `claim_tries` and `own_checks` (each centre only its own), `claim_opens`, `claim_needs`, `claim_nights`, `claim_limits`. **API v1:** nothing.
**Each night at 05:12:** `claims:measure`.

**Limits:**
- Claims from before this part have no first try, so the count begins now.
- An own check knows the medical aid, the service, what is missing, days and amount. It does not know the illness, on purpose.
- It cannot be shared with other centres. HQ does not see it.
- In a practice with one person nobody can turn a check on.
- "Look again" and the page of a centre count the weeks side by side anew. With 300 claims that takes a moment.
- The care app does not have it.

## The law and the rules, for part 3
Read on 28 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| A medical aid has to pay, or say within 30 days what is wrong and why. Then there are 60 days to correct it ([HPCSA](https://www.hpcsa-blogs.co.za/?p=2770), [the regulation](https://www.gov.za/sites/default/files/gcis_document/201409/233790.pdf)) | "Nothing said in the time that is allowed" uses the 30 days. The 60 days stand in the program since sprint 14 |
| POPIA: only what is needed | HQ sees how many, never who. The centre says yes to that before it begins, and the name of that person is written down |

## Leaders, part 3
From public pages, 28 December 2026. We have not used these products ourselves, and their numbers are their own.

| Leader | What they do | Compared with us |
|---|---|---|
| [Healthbridge](https://healthbridge.co.za/reducing-medical-claim-rejections/), South Africa | Checks the member at the booking, checks the claim, and tells practices to look for patterns in what comes back | **Far ahead: real claims to real medical aids** |
| [GoodX](https://goodx.co.za/blog/medical-billing-software-south-africa-2026/), South Africa | An answer within seconds, and rules that are kept up to date | **Far ahead, for the same reason** |
| [Waystar](https://www.waystar.com/our-platform/claim-management/claim-manager/), USA | Says that 98.5% go through the first check, with own rules that a computer helps to write | **Ahead: millions of rules** |
| [athenahealth](https://www.athenahealth.com/resources/blog/9-proof-points-ai-in-healthcare), USA | Says that over 99.3% go out clean, with rules learned from all its practices | **Ahead: it learns from everybody** |

**Read these numbers with care:** "clean" often means taken by the switch, not paid. athenahealth itself says that [others count it in different ways](https://www.athenahealth.com/knowledge-hub/healthcare-technology/reasons-why-athenaone-is-best-EHR-system). For another product it gives [about 87 to 94% paid at the first try](https://www.athenahealth.com/case-studies/revenue-cycle-management). Ours counts paid in full.

**Their gap, as far as their pages show:** none says that a new check is tried on the own old claims, with how often it would have warned for nothing, and that a second person has to turn it on. That does not mean that they do not do it.

**Our score, own judgement, minimum 9:** nothing real goes out by itself 9, honest count of the first try 9, checks tried on old claims 9, HQ sees no patient 9, look 9. **Below our minimum:** real claims **0**, rules of medical aids **0** (we have none and may not copy them), learning from all centres **2**, care app **0**.

## What we need from others, for part 3
**The owner:** which claims switch, with a contract and test keys. **The switch:** its trial and certificate. **Somebody who works with claims, one hour:** the four limits, and if the seven kinds of checks are the right ones. **A health lawyer:** may HQ see how many claims of a centre go well, with this yes?

# Part 4: More cells

**There is no real second cell, and we have rented nothing.** All of it is tried with databases on one computer.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| How is a cell set up? | **One command on the new server, eight steps, each says done, stopped or failed and what to do.** It can be started again without harm | A list on paper: somebody forgets a step. A tool that orders servers too: needs a hosting account and spends money |
| Who makes the keys? | The new server itself. Nobody sees them. Two keys come from the safe, and it stops without them | Make all new: then nobody finds a person of another cell, or can open a backup |
| How do we know that it works? | `--try`: the whole cell in a database that is thrown away, twice, with a backup that is put back. A test does it with each change | Only try it on the day it is needed |
| Where does a new centre go? | Into this cell under 80 percent. Then the emptiest other one that works, has a fresh backup, the same country and the same key. **It says why, and a person decides** | By itself: nobody would know where their centre is |
| When does somebody hear that a cell gets full? | 12 weeks before, by the speed of new centres, or at 80 percent | Only at 80 percent, as until now |
| Who writes what a month may cost? | A super admin, for each cell and for all together, with who decided it | A number from us |
| Where do the costs come from? | Bills typed in by a person, finance or super admin. **No account of a hosting is connected** | Read them from the hosting: when there is one |
| When is it too much? | A message at 80 percent of this month, when last month went over it, or when a full month as counted goes over it | Only after the limit |
| What happens then? | A message. **Nothing is switched off because of money** | Switch off: a clinic would stand still |
| A package costs more than it brings | A message, and the page shows it. No centre is touched | |
| What does the person on call read? | Percent and names of cells, never an amount. That person may not see costs | |
| A wrong bill | Taken back with a line of its own and a reason. The old one stays | Delete it |
| Switch | None: only pages of HQ. Centres notice nothing | |

## Part 4 in short
**HQ, Cells:** all cells with room, weeks until full, last backup, version and alarms; where the next centre goes. **Setup:** 14 steps, what is next, the command, who ticked what.
**HQ, Room and cost:** what a month may cost, bills, six months as a chart.
**Open a centre, and a request:** where it goes and why.
**On call:** two new things to look at, "cost" and "price", and "nearly full" comes earlier.

**Database, only added:** `cell_setup_runs`, `cell_marks`, `cost_limits`, `cost_charges`. None of them can be changed or deleted by the program. **Between cells:** three new numbers, and a cell with the older program is still heard. **API v1:** nothing.

**Repaired on the way:** a list of the old laboratory system was refused as a whole when a tube had a new label and its old number had letters only.

**Limits:**
- Each cell has its own HQ. Limits and bills stand in the cell where they are typed. We recommend the first one.
- As counted: only this cell. Of the others we only know the bills.
- The advice does not know which cell is near the centre, or what its package is.
- It is an advice. Whoever opens a centre can say yes to a worse place.
- The page of another cell only knows if its setup came to the end, not which step stopped.

## The law and the rules, for part 4
Nothing new was needed for people: no name of a patient or a centre goes between cells. **A lawyer has still to say in which country the servers may stand**, as written since sprint 18.

## Leaders, part 4
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Amazon Web Services](https://docs.aws.amazon.com/wellarchitected/latest/reducing-scope-of-impact-with-cell-based-architecture/what-is-a-cell-based-architecture.html) | Its guide describes cells with a largest size, and a program above them that makes cells and moves customers | **Far ahead: it orders the servers too, and moves customers.** We do neither |
| [AWS Budgets](https://docs.aws.amazon.com/cost-management/latest/userguide/budgets-best-practices.html) | Messages for what was spent and what is expected, from bills that are renewed at least once a day | **Ahead: we type bills in** |
| [Google Cloud](https://docs.cloud.google.com/billing/docs/how-to/budgets-spend-caps) | Budgets with steps, and for some services a hard end | **Ahead for the same reason.** A hard end is wrong for a clinic |
| [Altron HealthTech](https://healthtech.altron.com/practice-management-and-electronic-health-records), [Healthbridge](https://healthbridge.co.za/), [GoodX](https://goodx.co.za/), South Africa | Say that they are in the cloud. Altron says from one doctor to a group | **Far ahead: they run for real practices each day** |

**Their gap, as far as their pages show:** none of the three from South Africa says how practices are kept apart when a server breaks, or that a new one is tried out before. The big clouds do not know what a medical package brings in, so they cannot say that it costs more than that. That does not mean that nobody does it.

**Our score, own judgement, minimum 9:** setup that can run again 9, tried with each change 9, where a centre goes 9, message before it is full 9, costs against packages 9, look 9. **Below our minimum:** a real second cell **0**, ordering servers **0** (not without the owner), bills read by themselves **0**, moving a centre between cells **0**, one central list of people **0**.

## What we need from others, for part 4
**The owner:** a hosting offer with prices, and what a month may cost. **Finance, half an hour:** type in three bills and say what is missing. **Whoever sets up the servers:** start `cell:setup` once on a real one. **Two people with a safe:** for the keys. **Decide later:** when the central list of people is built. It has to stand before the second real cell.

# Part 5: Hospital base

**No hospital works with it.** The hospital wave opens in sprint 28, after a clinical lead and a nursing lead have signed. This part is the ground for sprints 20 to 26.

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| Who writes down wards, beds and shifts? | **The hospital, in its own words and numbers.** We put in none | Kinds of wards and nurses for each bed from us: that would be a rule about safety |
| How does a stay begin? | From a visit of somebody who is here, or was here since yesterday. Whoever treats asks and says why, whoever looks after beds gives one | A stay without a visit: planned ones come with admissions in sprint 20B |
| What becomes of the visit? | It ends when the bed is given, and nobody waits in the queue any more. **A step of the visit that is still open never stops a bed**, the page only says so | First finish everything: then a sick person waits for paperwork |
| Two people in one bed? | **The database itself refuses it**, and one person in two beds too | Only a check in the program: two people may tap in the same second |
| After somebody leaves | The bed has to be cleaned. A person says when it is | Free at once |
| Who says that somebody may go? | Whoever treats. When nobody has, the stay can still end, with words why | A list of rules from us: discharge belongs to the hospital, and to sprint 26 |
| Names on the board | **Hidden. They come with a tap and hide again after 2 minutes.** The server does not send them before | Initials: in a small town that is a name |
| What does a porter see? | A bed is taken, free, or has to be cleaned. No number, no name, no stay | |
| Who reads why somebody lies here? | People who treat, and the case manager. Not whoever only gives beds | |
| Shifts | The day on which it begins counts, also over midnight. **Joined with days off and visits that exist** | A second list of days off |
| Too little rest between two shifts | The program says how many hours are left, and does not judge. What is allowed stands in law and contract | Stop it: some hospitals have agreements |
| Days off that come after the plan | The person stands there as "Is away", and counts as missing | |
| Beds of the invoice | Still written by HQ. The page says so | From the board: that changes what a hospital pays, so it needs a decision |
| Switch | `wards`, **only for the package Hospital**. New: an update can belong to one package, and others never hear of it | |

## Part 5 in short
**Beds:** who waits, four numbers, each ward with its beds and who is on duty now, two charts. **Ask for a bed. Stay:** where, since when, every step with name and time, may go, another bed, the stay ends. **Who works:** a week for each ward, who is missing, my next shifts. **Wards and shifts.**

**Roles:** the 14 hospital roles could do nothing until now. All of them see the board. Doctors of the ward and the emergency room ask for a bed. Admissions clerk, bed manager and ward manager give one. Ward nurse and discharge coordinator write down that somebody has gone. Porters say that a bed is clean.

**Database, only added:** `wards`, `beds`, `stays`, `bed_times`, `ward_shifts`, `ward_needs`, `ward_duties`. Each hospital sees only its own, and nothing can be deleted. **API v1:** nothing.

**Limits:**
- Only on the website, which works on a phone. Not in the care app.
- A ward nurse and a ward doctor cannot open the file of the patient yet, only the stay. That comes with access by ward and shift (20D) and the ward day (21).
- "Emergency nurse and doctor" is one role, so a nurse with it can ask for a bed too. The hospital decides who gets the role.
- At night somebody with the right role has to be there to give a bed.
- No bill for the nights, no authorisation, no identity band, no message to anybody. The patient does not see the stay in the app.
- "Has died" ends the stay and nothing else. Reminders to the family have to be stopped in the file. A proper way comes with sprint 26.
- Planned people get no message. They see it on the page.
- A baby who lies with its mother has no bed of its own here, unless the hospital makes one.

## The law and the rules, for part 5
Read on 28 December 2026, public pages only. **A health lawyer and a labour lawyer have to check our reading.**

| What we read | What it means for us |
|---|---|
| A hospital has to give a report when somebody leaves ([rules for health establishments](https://www.gov.za/sites/default/files/gcis_document/201802/41419gon67.pdf)) | **We do not make this report yet.** It comes with sprints 25 and 26. Until then it is written as before |
| 12 hours of rest each day, 36 each week, unless something else is agreed ([summary of the Western Cape](https://westerncape.gov.za/your_gov/48/documents/public_info/B/19288)) | We show the hours and stop nobody. **To ask: should it stop, and does it count for this hospital?** |
| Records of patients have to be kept safe and private (the same rules) | No name on the board without a tap, and whoever opens a stay is written down |

## Leaders, part 5
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Epic](https://epicsupport.sites.uiowa.edu/node/676), USA, as a university hospital describes it | One page for a ward: say yes or no to somebody who comes, move, block beds, send home. [Porters use a phone](https://www.epic.com/software/patient-flow/) | **Far ahead: used day and night in large hospitals,** with transport, cleaning jobs and swapping two patients |
| [Bed system of Gauteng Health](https://www.sanews.gov.za/south-africa/technology-improves-hospital-beds-management), South Africa, 2016 | Free beds of several hospitals on large screens and phones. One hospital said that waiting in casualty became two hours shorter | **Ahead: real use, and over several hospitals.** We found nothing about how it goes today |
| Smaller hospital programs in [South African lists](https://www.capterra.co.za/directory/30096/hospital-management/software) | Beds, wards, bills in one program | **Ahead: bills for the stay.** Ours come in sprints 20 and 25 |

**Their gap, as far as their pages show:** none says that names are hidden until somebody taps, or that a page of beds shows a cleaner only the bed. That does not mean that they do not do it.

**Our score, own judgement, minimum 9:** one bed one person 9, names hidden 9, from visit to stay 9, shifts joined with days off 9, look 9. **Below our minimum:** used by a hospital **0**, bill for the stay **0**, care app **0**, swapping two patients **0**, several hospitals on one board **0**.

## What we need from others, for part 5
**A clinical lead and a nursing lead, one hour each:** who may ask for a bed, who may say that somebody can go, who gives beds at night. **One bed manager:** half an hour on the board. **A labour lawyer:** rest between shifts. **The owner:** should the number of beds on the invoice come from this page?
