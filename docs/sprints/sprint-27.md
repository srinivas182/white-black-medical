# Sprint 27: Pilot in one ward

Started 30 December 2026. Five parts, each its own pull request. Demo: report of the first two weeks in the ward.

| Part | What | State |
|---|---|---|
| 1 | Patient and family fixes: what families report, words and languages, calls | **Done on our side. No family has reported anything yet** |
| 2 | Doctor and nurse fixes: fewer taps, faster round, night shift test | Next |
| 3 | Bill check: compare every bill, fix price rules, test with a medical aid | |
| 4 | Failure practice: power, network and server, paper, support at night (role 5) | |
| 5 | Ward pilot: two weeks side by side, daily safety talk, compare charts (roles 39, 40, 41) | |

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
