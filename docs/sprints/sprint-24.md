# Sprint 24: Theatre

Started 30 December 2026. Five parts, each its own pull request. Demo: a full operation with a missing swab in the count.

| Part | What | State |
|---|---|---|
| 1 | Before the operation: questions at home, no-food reminder, consent in the own language (role 51) | Now |
| 2 | Surgeon: consent and marking, safety check, operation note (role 44) | |
| 3 | Theatre charges and implants (role 54) | |
| 4 | Numbers from monitors: read only, gap warning | |
| 5 | Theatre plan and count (roles 43, 45) | |

**Finished when** the case cannot close when the count is wrong. **From others:** the safety checklist of the hospital.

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
