# Sprint 24: Theatre

Started 30 December 2026. Five parts, each its own pull request. Demo: a full operation with a missing swab in the count.

| Part | What | State |
|---|---|---|
| 1 | Before the operation: questions at home, no-food reminder, consent in the own language (role 51) | **Done on our side. No patient has used it** |
| 2 | Surgeon: consent and marking, safety check, operation note (role 44) | **Done on our side. No surgeon has used it** |
| 3 | Theatre charges and implants (role 54) | **Done on our side. No theatre and no vendor has used it** |
| 4 | Numbers from monitors: read only, gap warning, list of monitors | **Done on our side. No real monitor was connected** |
| 5 | Theatre plan, count and samples (roles 43, 45) | **Done on our side. No theatre has used it** |

**Finished when** the case cannot close when the count is wrong. **True in the program and tested, not yet tried by a hospital.** **From others:** the safety checklist of the hospital.

# Part 1 (24A): before the operation

Goal: whoever has an operation knows until when to eat and drink, has answered the questions of the hospital, and has read in a language that this person understands what will be done.

## Plan and decisions, part 1

1. **The hospital writes, we give the empty page.** What is done, what can go wrong, what else is possible, what happens without it, medicines, afterwards. Every question and every hour too. The program holds none of them, and a new hospital starts with an empty list.
2. **One writes, a doctor signs.** Never the same person. What is signed never changes: a new version is written and signed again.
3. **A new version asks everybody again.** Whoever still comes gets the new words, a message, and the old answers filled in. A page that is still open with the old words is refused.
4. **Clock times, not hours.** Nobody should have to count back from 10:30 at night. The page says "food until 01:30, Saturday". One line for food, milk, water, as the hospital writes it, so nobody goes without water longer than asked.
5. **No time known, no hours shown.** A guess would be worse. The page says that the hospital still says it, and when to call.
6. **A new time takes back "I know it".** The patient gets a message and reads the new times.
7. **"I do not know" is an answer, and it goes to a person.** So do the answers that the hospital has marked. The patient counts as ready on the board only when somebody has looked.
8. **Reading is never a yes.** The page says so before and after the tap. The yes comes in part 2, after a doctor has talked.
9. **"I do not want it" is one tap.** No reason is needed. The hospital sees it on top at once, and somebody talks with the patient.
10. **Another language needs two people who speak it.** One writes, another compares every line. Before that nobody sees it. Half a translation cannot be saved.
11. **Messages do not say that it is an operation.** Somebody else may see the phone. One at the beginning, one before the first hour without food, one if something changes. Only by day. A hospital can reword the first one. The other two stay as they are, because a softer word could leave somebody with the old times.
12. **Without the app nothing is lost.** Staff read the questions by phone and write down who said the answers.
13. **Children.** A parent prepares for a young child. Who has to say yes is a question for the lawyer of the hospital. The page says that it does not decide it.

## Limits, part 1

- No question, no hour, no risk and no consent text comes from us. The examples in the demo are invented and say so.
- The program does not say that somebody is fit for an operation, and does not rate answers. It only shows what the hospital has marked.
- Consent itself, marking and the checklist are part 2.
- It needs a planned stay. Somebody who comes at once has no days at home, so nothing here holds up an emergency.
- The pages for staff are on the website, not in the care app.

## Not proven

- Whether people here keep the hours better with it. Studies disagree, see below.
- Whether fewer operations are put off on the day. Measure it from the first day.
- Whether the words are easy enough. People with little schooling have to try them before the first hospital.
- No translation has been checked by a native speaker. The second language in the demo is not a language.

## The law, for a lawyer to check

- National Health Act: a patient has to be told what is done, the risks, the choices, and that a no is possible, in a language that this person understands, as far as possible.
- Children's Act, section 129: for an operation a child over 12 who is mature enough says yes with a parent beside them, below that a parent does. We decide nothing from the age.

## Studies, part 1

- A text message about hours without food did not change how long people went without food, but fewer went without drinking for much too long (Australia, 2020). So we give a clock time for each kind, water too.
- In a French study with children the rules were kept in only a third of cases. A message the day before is one of the things they tried.
- Hospitals that did several things together, messages too, had fewer operations put off on the day.
- An English hospital group needed about half the time for each talk before an operation, after patients had answered questions at home.

## Leaders, part 1

| Who | Good at | Gap | We |
|---|---|---|---|
| Large hospital systems (Epic, Oracle) | Questions and papers in the portal of the patient | Costly. Languages of South Africa have to be built by each hospital | Eleven languages have their place, with two people for each |
| Synopsis, MyPreOp | Long, proven questions at home, a rating for the anaesthetist | A separate product. Their questions are theirs | One place with the stay, the papers and the bill. No rating: that needs a doctor and maybe a licence |
| Message services | Cheap reminders | Say "8 hours before". The patient has to count | The time on the clock, new after every change |

# Part 2 (24B): the surgeon

Goal: nobody is operated on without a yes that counts, on the wrong side, or without a note that the ward can read.

## Plan and decisions, part 2

1. **One page for one operation, six steps:** yes, mark, three checks, note. What comes next stands first.
2. **A yes belongs to one operation and one side.** Change one of them, and the yes and the mark do not count any more. A new time or another surgeon leaves the yes as it is.
3. **Only after a talk.** A doctor ticks that they have talked, in which language, and who helped with it. Reading at home shows up beside it and is never the yes.
4. **A no counts at once,** at the bed or at home, from anybody, without a reason. "Nobody can be asked" is refused after a no.
5. **On the screen or on paper.** On the screen the words of the hospital stand above the signature, with operation and side. On paper: where it lies.
6. **The mark is compared.** The surgeon looks at the body and says which side is marked. Another side than planned: stop.
7. **The check has the lines of the hospital.** One line at a time, large, to be read aloud. No button answers all of them. Two people at least.
8. **A "no" keeps the check open** until it is read again, or somebody writes why it goes on. This is never shown in green.
9. **Typed in later is allowed and is shown.** It does not count as in time in the chart.
10. **An emergency is never held up.** Each step has a way on, with a reason, a name and the time. It works for somebody without a name, and before the hospital has signed anything.
11. **Only whoever operated signs the note.** The side is chosen by hand, also when somebody else has written a draft. Another side than planned needs words. Afterwards nothing changes, something can only be added.
12. **"None" and "nothing" have to be written** for problems and for what stays in the body. An empty field could mean both.
13. **The patient has a copy of the yes** at home, in the app and in "download my data".

## Limits, part 2

- No line of the check of the World Health Organization or of anybody else is in the program. The three moments are only headings.
- The program does not know medicine. It does not say that somebody may be operated on, and it does not judge if somebody can decide.
- A signature on a screen is a drawing, not an accredited electronic signature.
- The words that are signed are in the language that the hospital has written and signed. Otherwise it is the paper.
- A tick proves that somebody tapped, not that somebody read aloud.
- Implants and charges come in part 3, the count of swabs and tools in part 5. Until then the note is signed without a count in the program.
- Without network the paper check on the wall counts. It can be typed in later.
- The pages for staff are on the website, not in the care app. No draft from AI.

## Not proven

- No surgeon, anaesthetist or theatre nurse has used it. We do not know if one line at a time is too slow in a real theatre.
- Not tried with gloves, or on a screen on the wall of a theatre.
- Whether fewer operations go wrong. Studies on checks disagree.

## The law, for a lawyer to check

- National Health Act: informed consent, in a language that this person understands as far as possible. When nobody can be asked: who may decide, and in which order.
- Children's Act, section 129: under 12 a parent. From 12, if mature enough, with a parent beside them for an operation. Under 12 the program does not take the signature of the child. Everything else is a hint.
- The guidance of the HPCSA (booklet 4): who may ask for consent, and who answers for it.
- If a drawing on a screen is enough as written proof, and how long it is kept.

## Studies, part 2

- In five British hospitals, observers saw the check before the cut tried in 87 of 100 operations, and the last one in 9 of 100, while the own numbers of hospitals are high. So a late one and one that was left out are counted by themselves here.
- In a South African study the check was used in about 64 of 100 operations. In another one it was poorly used in 6 of 9 hospitals.
- Notes with fixed fields were more complete than dictated ones (89 against 60 of 100 points in one study), and were there sooner.

## Leaders, part 2

| Who | Good at | Gap | We |
|---|---|---|---|
| Epic OpTime, Oracle Health | The whole theatre in one large system | Costly, long to set up. A check can be ticked in one go | One line at a time, late ones counted by themselves |
| Concentric Health | Used across more than 35 NHS trusts, with 3,000 texts written by clinicians, and consent from home | A product for consent. Mark, check and note are somewhere else | One yes that is gone when the side changes. **Behind: we have no ready texts, each hospital writes its own** |
| Paper on the wall | Works without power, everybody knows it | Ticked afterwards, and nobody sees it | The same words, printed from here, and typed in later with the real time |

# Part 3 (24C): implants, things and time

Goal: whoever carries a batch is found in seconds, and what an operation used does not get lost for the costs.

## Plan and decisions, part 3

1. **One book.** Whatever an operation uses is a line in the book of the shelf, as everything else. So the page that calls a batch back finds implants without a second list.
2. **Scan before it is opened.** Name, batch, end date and serial number come from the label. Typing is possible, and the page shows how much was typed.
3. **An implant without batch and serial number is refused.** Nobody could be found later.
4. **Called back or ended: a loud stop.** If it was used all the same, a reason is written. What is in a body has to be findable, so the record is never refused.
5. **What a company brings for one operation** never lay on our shelf. It goes in and out in the same moment, with the name of the company. It stays on a list until somebody writes the number of the order or the bill.
6. **Operated without a name.** When the person gets a file later, the batch finds this person too.
7. **Opened, not used** is counted by itself. It is not in the costs of the patient, and nobody is called for it.
8. **The patient has a list** with name, batch, serial number and place, as soon as the note is signed. It stays when the hospital goes back to paper. That a batch was called back is said there only after a person of the hospital has told the patient.
9. **Taken out again:** the page shows what this person carries from before. One tap, and it leaves the list of the patient. The hospital still finds it.
10. **The vendor hears** which goods were used: what, batch, how many, the day, which hospital. Never the patient, the operation or the surgeon. It answers with an order or a bill number. Money goes directly between both.
11. **Four times,** one tap each. The hospital writes from when until when time counts, how it is rounded, and which of its own prices is used. Without that no minute is offered.
12. **Nothing is billed by itself.** Pieces and minutes are offered when somebody counts the costs of the stay.

## Limits, part 3

- Operations from before this page are only on paper. The search says so.
- Only things that a vendor sells in our store reach the page of a vendor. Others hear it by phone, as today.
- No message goes to the vendor. The page has no number on the menu yet.
- Something that was put in elsewhere, or before this page, cannot be written as taken out here. It goes into the note.
- No sets of tools, no cleaning of tools, (left and right of an implant came in part 5).
- Costs need the price lists of a stay. A day without a stay has none.
- Controlled medicines stay on the page of the cupboards, with two names.
- Our program does not send anything to a register of implants.

## Not proven

- No real label of an implant was scanned, and no scanner was used in a theatre. Codes in the demo are made up.
- No vendor has used the page.
- Whether an accountant agrees with how things are charged that were opened and not used.

## The law, for a lawyer to check

- The Regulations Relating to Medical Devices of 9 December 2016 have a part "Record of implantable medical devices". We have not read our duties out of it: what has to be written, by whom, how long it is kept, and what the patient gets.
- If a hospital may tell a vendor batch and serial number of something that is in a body. We send no name. A serial number can still lead to a person for whoever has a second list.

## Studies, part 3

- Six English hospital groups that scanned goods, places and patients say that calling back a product went from days or weeks to hours. One of them has written that before, people looked through papers for many hours.
- These are reports of the programme itself, not a trial.

## Leaders, part 3

| Who | Good at | Gap | We |
|---|---|---|---|
| NHS Scan4Safety | Scans patient, thing, place and staff. Warns also for left and right | A national programme with money of the state | The same idea in one page. **Behind: no warning for left and right** |
| Epic with bars | Implants in the record, traced in seconds | Costly, for large hospitals | Also what a vendor brings, and a list for the patient |
| Paper stickers in the file | Everybody knows it, works without power | To find one batch, somebody opens each file | The number is found at once, also for people without a name |

# Part 4 (24D): numbers from monitors

Goal: what the monitor shows during an operation stands in the record by itself, and where nothing came, everybody sees that.

## Plan and decisions, part 4

1. **We only listen.** There is one door, and it takes numbers. No command goes to a device, and the answer of the door says only "got it".
2. **No alarm, and none pretended.** Each open page says so on top. No number is called good or bad, and we have no limits. The monitor beside the patient counts.
3. **A person says whose numbers they are.** Before that, numbers are thrown away, not kept for later.
4. **Then a person compares both screens.** "No, not the same" ends it, and nothing of it is shown. After a pause of 10 minutes the page asks again: somebody else can lie there now.
5. **It ends by itself** when the patient leaves the room, when the note is signed, when the operation does not happen, or when the monitor goes to another operation. For that, somebody has to say that the other one is over.
6. **A gap is a gap.** More than 3 minutes without a number: grey in the picture, on a list, and in large words while it happens. No line goes from dot to dot. Three minutes is a technical choice of ours, it says nothing about health.
7. **One sign can stop while others come.** The page names it: "Not coming now: Oxygen in the blood".
8. **An old number is never shown as if it was now.** After 3 minutes there is a dash. Blood pressure and temperature: 15 minutes, because they are measured now and then.
9. **By hand.** Typed numbers have another shape and a name. They never hide what the monitor wrote in the same minute.
10. **Wrong numbers are crossed out,** with a reason, for one sign and for some minutes. Nothing is deleted, and it can be taken back.
11. **Nothing is smoothed, worked out or converted.** A code that nobody has explained, or another unit, is not kept. The list of monitors says so.
12. **Wrong clocks.** The device tells its own clock with each message. We put the times right and say how wrong it is. What waited while the network was gone comes in at its real time, up to 24 hours.
13. **Each monitor has a key of its own,** shown once, kept only as a print.

## For the technician

`POST /api/monitors/{number of the hospital}/say` with the key as bearer token, once a minute:

```json
{ "now": "2027-09-09T10:00:05Z", "said": [{ "at": "2027-09-09T10:00:00Z", "rows": [{ "code": "HR", "value": "72", "unit": "/min" }] }] }
```

`now` is the clock of the device at the moment of sending. An empty `said` means "I am still here". To try it without a device: `php artisan monitor:try {hospital} {key}`. It refuses on the live system.

## Limits, part 4

- **There is no program beside the monitor yet.** Monitors speak other languages (HL7 and those of their makers). Somebody has to turn them into our list: the maker, a company for this, or we in a later step, with a real device on the table.
- One minute behind, and only single numbers. No heart lines.
- Only in the theatre. Not for wards, recovery or intensive care.
- No signature of an anaesthetist under the numbers, no medicines and no events beside them. That comes in part 25E.
- No message on a phone when a gap begins. The page has to be open.
- Which number is an error of measuring, only a person can say.

## Not proven

- No real monitor, no real network of a hospital, no anaesthetist. All numbers in the pictures are made up.
- Whether people compare both screens in a hurry, or only tap yes.

## The law, for a lawyer and SAHPRA

- The guideline of SAHPRA for classes of devices (SAHPGL-MD-04, version 5) puts devices that watch signs of life into class B, and into class C where a change could mean danger at once, for example in intensive care. Software can be a device by itself. We read it on 30 December 2026.
- **To ask in writing: does a page that shows a copy of these numbers, without an alarm, count as a device, and in which class?** Until there is an answer it stays off for real patients. HQ has to tick this before it can be switched on.

## Studies, part 4

- In one American hospital, 14,860 operations had 22,046 gaps of more than 5 minutes in the blood pressure. The authors found the number of gaps, and changing numbers by hand, more important than small differences around a gap. So we count gaps, and nobody can change a number.
- A Dutch study kept the middle value of each minute. Pulse and oxygen were reliable then, blood pressure less so. We keep the newest value and let a person cross out. **Which one is better for the record, an anaesthetist has to say.**

## Leaders, part 4

| Who | Good at | Gap | We |
|---|---|---|---|
| Philips Capsule, for example in Cambridge | Connects monitors, breathing machines and devices for anaesthesia of many makers with the record, for years | A product of its own that is bought and installed beside the record | One page in the record. **Far behind: no real device connected** |
| Epic with Capsule, for example Memorial in Florida | Numbers go into the record of the theatre by themselves, on hundreds of devices | A project for large hospitals. On the pages that we read we found nothing about how gaps are shown | Gaps, wrong clocks and crossed out numbers on one page, with their reason |
| Paper of the anaesthetist | Works without a network, everybody can read it | Written from memory when it is busy | Typed numbers have another shape, and the time of typing stands there |

# Part 5 (24E): plan, count and samples

Goal: what goes in comes out, what was taken out reaches the laboratory, and nobody is planned twice.

## Plan and decisions, part 5

1. **The hospital writes what is counted, and when.** One writes, somebody else signs. The program holds no thing and no moment. No text of the WHO, AORN or another standard was copied.
2. **Two people, aloud, and both names stand there.** The database refuses a count with one person.
3. **The number is not shown while counting.** Whoever knows that it should be 30, finds 30. The page says it afterwards.
4. **A wrong count stops loudly,** on the page of the count, on the page of the operation and on the list. The first words are: say it aloud to the surgeon.
5. **No signed note while the count is wrong.** Two ways out: found and counted again, or written what was done, with the doctor who decided it. The second one never turns green.
6. **The last count is only the last one when nothing went in after it.** One more swab, and it is missing again.
7. **An emergency is never held up.** The patient can leave the room at any time. "Nobody can count" is one tap and a reason.
8. **A right count is no proof.** The page says so in the moment when it is right.
9. **Samples:** what, side, in what it lies, read back aloud by a second person. The other side than the operation stops, and needs a reason. The label has name, birth date, number, side in full words and bars.
10. **"There is no sample" has to be said** before the note is signed. So nobody forgets the question.
11. **A sample stays on a list until somebody says that the laboratory has it.** After 24 hours it stands in red. The 24 hours are our own choice, only for the list.
12. **The plan:** room, time, team, and tools of which there is only one. It says when a room (with the minutes for cleaning that the hospital wrote), a person or a tool is needed twice, and when somebody is on leave. Nothing is moved by the program.
13. **An emergency always gets in,** with a reason. Whatever clashes then stays red until a person moves it.
14. **One time.** The plan and the page of the operation show the same. Whoever waits at home gets a message when the time changes, because the hours without food change too.
15. **Left and right of an implant.** A thing on the shelf can be made for one side only. For the other side the program stops.

## Limits, part 5

- Counting is typed. No scanner, no swabs with a chip, no camera.
- The second person is chosen from a list and does not sign in. A name can be chosen that was not there.
- Samples are not ordered in our laboratory by themselves. The test is ordered on its own page. The bars on the label are read only by a person here.
- No message goes to a phone about a wrong count or a sample that is late. The pages show it.
- A wrong count does not write an incident by itself.
- The plan knows leave, not shifts. It does not suggest a better order and does not know recovery beds.
- Pages of the theatre are on the website, not in the care app.

## Not proven

- No theatre nurse has counted with it. If it is fast enough with gloves and noise is the first thing to look at.
- If counting without seeing the number finds more mistakes. We think so, and have found no trial.
- If one screen in the room is enough for count, checks and samples at the same time.

## The law, for a lawyer to check

- If these lines are enough beside or instead of the paper count, who signs them, and how long they are kept.
- Who has to be told after something was left behind, and when.

## Studies, part 5

- In one large American hospital, 34 things were left behind in four years. In 21 of these 34 the count had been called right. So a count helps, and never proves.
- Another observation found a count that did not fit in one of eight operations.
- In a children's hospital, errors with samples went from 10 to 2.3 of 1,000 after better labels, a pause to read back, and a clear way to hand them over. It was a report of their own work, not a trial.

## Leaders, part 5

| Who | Good at | Gap | We |
|---|---|---|---|
| Epic, for example at Johns Hopkins Bayview | Samples are scanned at each step on the way to the laboratory | Costly, for large hospitals. It was added after a sample was lost | A list of what has not arrived, and a label with the side. **Behind: no scan at each step** |
| Swabs with chips (radio) | Finds a swab in the body. Five organisations reported 93 of 100 fewer left behind | Swabs and a device that cost extra | Works without buying anything. **Behind: we find nothing in a body** |
| White board and paper | Everybody in the room sees it, works without power | Nobody sees it later, and the number stands there while people count | The number stays hidden until both have counted |
