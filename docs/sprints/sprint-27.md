# Sprint 27: Pilot in one ward

Started 30 December 2026. Five parts, each its own pull request. Demo: report of the first two weeks in the ward.

| Part | What | State |
|---|---|---|
| 1 | Patient and family fixes: what families report, words and languages, calls | **Done on our side. No family has reported anything yet** |
| 2 | Doctor and nurse fixes: fewer taps, faster round, night shift test | **Done on our side. No nurse and no doctor has tried it** |
| 3 | Bill check: compare every bill, fix price rules, test with a medical aid | **Done on our side. No real bill was compared, and no real medical aid was asked** |
| 4 | Failure practice: power, network and server, paper, support at night (role 5) | **Done on our side. No hospital has practised, and nobody was woken at night** |
| 5 | Ward pilot: two weeks side by side, daily safety talk, compare charts (roles 39, 40, 41) | **Done on our side. No ward has tried it, and nobody has signed** |

**Finished when** clinical and nursing leads sign that it is safe. **From others:** hospital staff released for training, and a hospital that wants to try.

# Part 1 (27A): what families say

The plan says "fix what families report". There is no pilot, so no family has reported anything. We built the way in which they can, and we walked through their pages ourselves.

## Plan and decisions, part 1

1. **Three taps and own words.** What it is about, how it was, and words in any language. No score, no stars, no text of a paid questionnaire.
2. **Without a name, if not chosen otherwise.** The page says openly that somebody may still guess it from the words. The answer comes to the phone in both cases.
3. **Not for illness.** On top stand the numbers for an emergency, and the words that something urgent does not belong here.
4. **A person at the centre reads and answers.** What was very hard and waits longest is on top. An answer cannot be changed or taken away.
5. **Somebody without a phone tells it to a person,** who writes it down. Their own name stands beside it.
6. **"The program has to change" goes to HQ, but never the message itself.** A person writes anew what does not work. The name is stopped by the program.
7. **Somebody was hurt: that is a report under Safety,** not a message with an answer. The page says so.
8. **Nobody is counted by name,** neither families nor staff. The charts say that only those who wrote are in them.

Switch: `family-says`. Ability: `HearFamilies` (owner, practice manager, quality lead, ward manager). Tables: `family_says`, `family_say_lines`, only added to. Also in the patient app, and in the download "my data".

## Our own walk

Eight walks through the pages of patients and families on the smallest phone, once with large letters and once at one and a half times the size, with the automatic check for accessibility. Found and repaired:

- Buttons where a screen reader said other words than the ones on the button (visits, prescriptions, passport, stay, going home, places).
- The welcome panel and the emergency card were wider than the phone with large letters.

The walks now run with every change (`tests/e2e/family-pages.spec.ts`).

## Limits, part 1

- **This is not the register of complaints of a centre.** The page counts days, but it does not know the terms of the national guideline (below), gives no number and has no letter.
- The words of a family are not translated. Somebody who does not read this language has to ask a colleague.
- No message goes to the phone when an answer has come. It is seen when the page is opened.
- The centre sees no name, but the database keeps which phone wrote it, because the answer has to come back. Our program does not show it to anybody.
- The name check for HQ knows only the name that was given. It cannot see other names or an illness.
- "Calls" were looked at only in the tests with made-up sound and picture. No bad network with a real phone was tried.

## Not proven, part 1

- No family has used it, and no native speaker has read the new words.
- An automatic check finds only a part of what is hard for blind people. Nobody with a screen reader has tried it.
- Whether families trust "without my name".

## What we read, part 1

- [Study of a hospital in Scotland](https://pmc.ncbi.nlm.nih.gov/articles/PMC6978824): 77 stories, all with an answer after 3.9 days on average, but only two changes reported. That is why "the program has to change" is a button of its own.
- [Care Opinion](https://www.careopinion.org.uk/info/advent-2024-12): answers can carry a mark for a change; it is not used often.
- [Press Ganey at Rush](https://www.pressganey.com/?p=14059): surveys built into the program of the hospital brought more answers.
- [Poster of the health department](https://knowledgehub.health.gov.za/system/files/elibdownloads/2023-04/English-complaints%2520Poster.pdf) and [guideline of 2022](https://knowledgehub.health.gov.za/node/1150): a complaint is confirmed in 5 working days and solved in 25.

# Part 2 (27B): fewer taps, and the night

There is no pilot, so no nurse and no doctor has reported anything. We went through a night on the ward ourselves: with a phone, a dark page, and somebody who sleeps.

## Plan and decisions, part 2

1. **One button to the next bed.** After measuring, after the medicines and after the signed note of the round. Measuring one person and going to the next: 3 taps instead of 5, counted by the test.
2. **In the order of the beds, going on from here.** Before, "next" was always the first one on the list. With one patient at the X-ray, a doctor went to and fro between two beds and never came to the third.
3. **The button never says who is more ill.** It says name, bed and hour. Whoever needs a doctor stays the main thing on the page, and so does what is late at this bed.
4. **The own people first.** Whoever looks after nobody walks to everybody.
5. **No check is left out.** At the next bed the band comes first again. The scan of the last patient does not count. The page to measure now shows birth date and bed, and says to ask for the name.
6. **What a question or a signature holds back calls nobody.** It cannot be given, so it is no reason to go there.
7. **Hand over everybody at once, take over one by one.** One colleague, own words for each person, all or nothing. Until somebody takes them, they stay with whoever had them.
8. **A dark page, chosen by a person,** kept in this browser. It covers all pages of the beds and the note of the round. Paper stays white.
9. **"Sleeps" is one tap.** The reason and the new hour are still written down.
10. **Enter goes to the next field.** Before, it signed a measurement that was only half written.

Switch: `ward-ease`. No new table. New tests: `WardEaseTest`, `tests/e2e/night-shift.spec.ts` (a whole night, and 34 pages checked for contrast in the dark).

## Limits, part 2

- The dark page ends where the ward ends: My day, Patients and Safety are white.
- The care app does not have it, and it has no button to the next bed after measuring.
- The order of the beds is the order of their names. A real walk can be another one.
- The next one to measure comes from everybody whose hour is within 60 minutes. Whoever is measured too early has been woken for nothing: the nurse decides.
- Bed names do not know who shares a room, or who is in isolation. **The way does not say who should be visited last because of an infection.**

## Not proven, part 2

- No nurse and no doctor has used it, by day or by night, with gloves or in a hurry.
- Fewer taps are counted. That it saves time is not measured.
- Contrast is calculated. Nobody has read it in a dark room.

## What we read, part 2

- [Duke University Hospital](https://pmc.ncbi.nlm.nih.gov/articles/PMC9300261): it quotes 24 seconds for each click of a nurse, and changed its way of working to need fewer. We do not use this number for ourselves.
- [A study of vital signs](https://pmc.ncbi.nlm.nih.gov/articles/PMC6371263): the way of writing them down differs, and is little studied.
- [Epic Rover](https://ehealth.connect-care.ca/epic-systems/epic-modules/rover): lists, charts and scans on the phone of the nurse, in real use. **Far ahead of us.** On the pages that we read we found nothing about a button to the next bed.
- [Dragon Copilot for nurses](https://support.microsoft.com/en-US/dragon-copilot/nurses/get-oriented-with-the-dragon-copilot-experience-for-nurses): spoken words become a draft of the chart, and it has a dark page. We have no speech for measurements.

# Part 3 (27C): every bill beside the old one

There is no pilot, so no real bill was compared. We built the way in which a hospital does it, before our bills count.

## Plan and decisions, part 3

1. **The old bill first, ours later.** Somebody pastes or types the bill of the old system. Only then ours is shown, so nobody copies.
2. **To the cent, line by line.** The total from the paper has to be the sum of the lines. The differences of all lines are the difference of the totals. Equal totals with different lines are never called the same.
3. **What it is called there.** A person chooses once what a name of the old system is here. The next time the page knows it.
4. **"1,520" is not guessed.** It can be one or one thousand. The person types it again.
5. **The price behind it.** The same other price for one piece, on one bill or on many, stands on top: a price is wrong, and not a bill. **The page does not say who is right.**
6. **Two people repair a price.** One writes the right price and where it stands. The other one does not see the number, and types it from the paper. Both have to be the same.
7. **The old list stays.** A new list takes its place, for the same people and from the same day. Other lists with the same number are named, and nobody changes them by itself.
8. **A draft is written again with one tap,** with the same numbers of nights and things. **A bill that is made never changes.** Whoever wants another one takes the whole bill back first.
9. **A reason counts as long as both say the same as then.** "The price here is wrong" does not make it clear. Only the repair does.
10. **The test with a medical aid** runs only against our own test switch, with three made-up medical aids: only amounts go there, no name and no words. It shows that every line adds up. On a live system it is not there.

Switch: `bill-check`. Abilities: `CheckBills` (owner, practice manager, finance, case manager, billing), and `AgreeStayPrices` for the yes. Tables: `bill_sides`, `bill_side_reasons`, `bill_names`, only added to, and `price_fixes`, where only the answer can be written, once.

**A rule that changed:** "Prices of past days never change" still holds for every new list. The only way around it is a repair by two people, and every bill that is made keeps its price.

**Also repaired:** after a form a message could stay partly outside the phone, because the browser moved the page back a moment later. The checks on GitHub found it.

## Limits, part 3

- One stay at a time. A file with many old bills cannot be read yet.
- Only bills of stays. Bills of the desk are not compared here.
- Amounts are compared as they stand, with VAT. If the old system shows them without VAT, every line differs.
- Only a price can be repaired here. How nights are counted, and what belongs to a package, is repaired on their own pages.
- Whoever wrote our bill can also type the old one, and then knows ours.
- "The same in a row" is a number to read. The program does not decide when our bills may count.
- Somebody who has got an estimate with the wrong price keeps this estimate. The page for the patient says when a bill is more than what was told.

## Not proven, part 3

- No hospital has compared a bill. The formats of old systems are not known to us.
- No finance person and no accountant has read it, also not the repair of a price from a past day.
- The test with made-up medical aids says nothing about a real one.

## What we read, part 3

- [Panacea, USA](https://www.panaceainc.com/his-implementation-charge-data-mistakes-safeguards/): wrong prices often come in while a new system is set up, and nobody at the top knows it.
- [Becker's, USA](https://www.beckershospitalreview.com/finance/tips-to-minimize-cash-flow-issues-when-converting-to-a-new-rcm-system.html): run both systems beside each other for a month or more.
- [A glossary about changing billing systems](https://flexprice.io/glossary/billing-system-migration): whoever compares only totals does not see mistakes that take each other away.
- [Craneware Trisus](https://www.thecranewaregroup.com/media/r53f35q0/ig_trisus-chargemaster_20260204.pdf): a program that looks after price lists of hospitals. **Far ahead for the price list itself:** benchmarks, codes, many hospitals. On the pages that we read we found nothing about a second person who types the price without seeing it.
- [South Africa, 2023](https://www.dailymaverick.co.za/article/2023-08-28-mediclinic-whistle-blower-claims-spark-flurry-of-industry-investigations/): a hospital group was accused of wrong bills, and medical aids began to look. We do not judge it. It shows why every change of a price needs two names.

# Part 4 (27D): practising a failure

Most pieces were there already: a list for paper, the practice of each ward, a second site, people on call. They stood on different pages. Now one page joins them for the whole hospital.

## Plan and decisions, part 4

1. **Three plans:** the power is gone, the network is gone, the program does not answer.
2. **We ask, the hospital answers.** Who looks at the generator? Where are the lamps? The page has questions, but no steps and no minutes of ours.
3. **Two people for each plan.** Until the yes, the plan before it counts. The database keeps this too.
4. **The plan hangs on the wall.** When the program is gone, so is this page. The paper has boxes, room for the time, and the phone numbers.
5. **One practice at a time, with a clock.** Everybody who stands beside a step taps "It worked" or "It did not work", on the own phone. The first tap gives the minute.
6. **Nothing is switched off by us.** Before the clock starts, somebody ticks that no machine of a patient is switched off.
7. **"Stop, something real has happened"** is always there. Such a practice does not count as practised.
8. **What nobody got to counts as not done.** Each point gets a person and a day, as a task under Quality. Somebody else looks if it is better.
9. **A button calls the support, day and night,** for real or as a practice. It uses the way of our own alarms: first person, after 10 minutes the second, after 20 everybody. The hospital sees who has it, and after how many minutes.
10. **The support sees** the number to call back, what is gone, and the steps. A chart shows how long hospitals waited, at night and in the daytime.
11. **No names in the charts.** The page says what did not work, not who.

Switch: `failures`. Abilities: `SeeFailures` (wards, reception, bed manager, leaders) and `LeadFailures` (owner, practice manager, ward manager, quality lead). Tables: `fail_plans`, `fail_practices`, `fail_marks`, `night_calls`, and one column in `quality_tasks`.

**Found on the way:** an urgent question to HQ under Help woke nobody at night. It still does not. The new button is the way for the night, and it is only there for hospitals with this switch.

## Limits, part 4

- **The button needs our program and a line.** When both are gone, only the phone number on the wall helps. There is no such number yet, so the paper has an empty line for it.
- Only three kinds of failure. No water, no oxygen, no fire: the hospital has its own plans for these.
- A practice runs on the website, and not in the care app.
- The leader needs a device with network during the practice. The others use paper.
- Tasks need Quality to be turned on.
- The practice of each ward is still written down on its own page.
- Nobody is reminded by message when a practice is due. The page shows it.

## Not proven, part 4

- No hospital has practised. The questions were not read by a nurse, a technical service or a safety officer.
- Nobody was woken at night by this call. No real SMS was sent.
- Whether three, ten or twenty steps fit on a night shift.

## What we read, part 4

- [Medical journal of South Africa, 2019](https://doi.org/10.7196%2FSAMJ.2019.v109i12.14322): an editorial about power cuts in health care, and what is lost without a plan.
- [Gauteng, for parliament, 2023](https://www.parliament.gov.za/storage/app/media/Pages/2023/14-02-2023_NCOP_Ministerial_Briefing_Session_on_the_Impact_of_Loadshedding/session2/Gauteng.pdf): cable theft and generators that fail stand on the list beside planned power cuts.
- [Children's Hospital Los Angeles, 2025](https://calhospital.org/wp-content/uploads/2025/09/Ready-When-the-Lights-Go-Out-Presentation.pdf): practises with wards and with its leaders, and changed its plan after real failures.
- [Boston Children's Hospital](https://nenic.memberclicks.net/assets/documents/2019_Symposium/2019%20Nenic%20BCH%20Lessons%20Learned.pdf): every point after a failure gets a person, and somebody follows it to the end.
- [SAFER guide of the United States](https://www.healthit.gov/wp-content/uploads/2025/06/SAFER-Guide-2.-Contingency-Planning-Final.pdf): a list for hospitals to check themselves. We copied nothing from it.
- **Still far ahead of us:** Epic has a copy to read during a failure (part 4 of sprint 21). We have paper.

# Part 5 (27E): one ward beside its old system

There is no hospital yet, so no ward has worked in two systems. We built what it needs for the first two weeks.

## Plan and decisions, part 5

1. **The old system leads.** This stands on every page, until the hospital decides something else in writing.
2. **The hospital writes the rules:** what has to be ready, how many charts, how many minutes may lie between the two, and who the two leads are. We have no numbers.
3. **What the program knows stands beside it:** plans for a failure, practice with paper, phone numbers, warning score. It shows this, and holds nobody back.
4. **A talk each day, standing, a few minutes.** On top stands what is open since the last one. Then four questions. Empty means that nobody said something. What was said is kept, never by whom.
5. **The talk ends with a decision: it goes on, or we pause.** A pause stops the comparing until the next talk.
6. **The old chart is typed first.** Ours is not shown, and the page does not even say how many lines we have.
7. **The program chooses the patient:** whoever was compared least. Whoever chooses another one can do so, and it stands beside the chart.
8. **Line by line:** measurements, medicines, allergies. "5 mg" and "5mg" are the same, "5 mg" and "50 mg" never.
9. **Somebody else says why something is different.** The database refuses whoever typed it.
10. **"Could it have harmed?" is asked at each difference.** After a yes only a lead can close it. Nobody takes a yes back in silence.
11. **Two leads sign, with own words.** Not before the days are over, enough charts are compared, and nothing is open. One more chart, and the page says that something is new since.
12. **The program never says that a ward is safe.** Two names open nothing.
13. **14 more days** with one tap, at most eight weeks. Writing everything twice makes people tired.

Switch: `ward-pilot`. Abilities: `RunPilot`, `ComparePilot`, `LeadPilotAsDoctor`, `LeadPilotAsNurse`. Tables: `ward_pilots`, `pilot_ticks`, `pilot_talks`, `pilot_charts`, `pilot_answers`, `pilot_signs`, all only added to, and one column in `quality_tasks`.

**Also changed:** the page with visits in the patient app looks for news by itself, every 20 seconds. Before, somebody who had arrived could look at an old page.

## Limits, part 5

- Not compared: notes, orders, how awake somebody is, extra oxygen, results of the laboratory.
- The old chart is typed by hand. No file and no picture of it can be read.
- Whoever typed it can have looked at our chart before, on another page.
- The name of a medicine has to be written in the same way, otherwise it shows as two lines and a person explains it.
- The four questions of the talk are ours. A hospital cannot change them yet.
- Not in the care app.
- Reports under Safety are not counted here.
- The two leads cannot be changed while a pilot runs. If one leaves, the pilot is stopped and planned again.

## Not proven, part 5

- No nurse, no doctor and no hospital has used it.
- How long it takes to type an old chart on a real night.
- Whether two weeks and a few minutes of talk are enough to find what matters.

## What we read, part 5

- [Baylor Scott & White in Texas](https://www.ama-assn.org/delivering-care/patient-support-advocacy/ehr-safety-concerns-uncovered-addressed-daily-huddle): a new hospital with a new system, and a meeting each day for safety. It found more problems than reports did.
- [Vanderbilt University Medical Center](https://pmc.ncbi.nlm.nih.gov/articles/PMC6920050): what helped in the first three weeks after the start.
- [Hospitals in Ontario](https://pmc.ncbi.nlm.nih.gov/articles/PMC10291486): looking for dangers before the start, and not only after it.

# End of sprint 27

All five parts are built. **The aim of the sprint is not reached:** it says that the clinical and the nursing lead sign that it is safe. This needs a real ward. Our program is ready for it.
