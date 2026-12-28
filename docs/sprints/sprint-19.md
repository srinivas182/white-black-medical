# Sprint 19: Launch of wave 2

Started 28 December 2026. Five parts, each its own pull request. Demo: claims from 10 centres are paid.

| Part | What | State |
|---|---|---|
| 1 | Results for everyone: all centres, watch questions, improve words | **Done on our side. No real centre has it, and no number on the page comes from a real patient** |
| 2 | Teach centres: training for orders and results, help articles, champions | Next |
| 3 | Claims live: first 10 centres, daily watch, better checks (role 15) | |
| 4 | More cells: third cell, automatic cell setup, cost alarms (role 1) | |
| 5 | Hospital base: wards, beds and stays, hospital roles and shifts, visit becomes a stay | |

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
