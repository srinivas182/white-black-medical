# Sprint 28: More wards, and the hospital live

Started 30 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Hospital in the app: all patient features, watch questions, improve | **Done on our side. No patient has used it** |
| 2 | Ward by ward: two more wards, champions, dates for the other wards | **Done on our side. No real ward has a day** |
| 3 | Hospital money live (role 16) | **Done on our side. No real bill was made** |
| 4 | Watch and support (roles 1, 5) | **Done on our side. No real hospital was called, and there is no support phone number** |
| 5 | Theatre and emergency live (roles 42, 43) | **Done on our side. No real theatre and no real emergency department has begun** |

# Part 1 (28A): my hospital, on one page

Since sprint 20 the patient had up to nine buttons about a hospital on the first page, and questions in four places. All features were there. Nobody could see the way.

## Plan and decisions, part 1

1. **One page: before, in, and after the hospital.** In the app and on the website, with the same rules.
2. **One thing to do now stands on top.** In hospital that is always the day. A bill never stands in front of care.
3. **The page keeps nothing of its own.** Every part asks the service that owns it. So it can never say something else.
4. **All questions in one list, with the answers:** before the operation, for the round, at home, and what somebody told the centre.
5. **An answer comes to the phone.** Until now nobody at home heard of an answer before the operation. Eight more messages can now come as a notification of the app.
6. **Without a name no message goes out.** Messages stand in the file of the patient, so a message would show who wrote it. The staff read this when they answer.
7. **Where do patients stop?** Eight steps are counted, for each week, only from patients who have the app. The lowest one is marked.
8. **What do they ask?** Counted by the kind of wish and by the place. The program does not read the words.
9. **HQ gets sums only,** once a night, without the name of a hospital. Fewer than 5 hospitals or 10 patients stay hidden.
10. **Improve:** HQ writes down what was made better. Everybody sees the four weeks before and the weeks since, and that this alone proves nothing.
11. **No limits and no marks.** Nobody has said which share is good.

Switch: `hospital-app`. Ability: `SeePatientApp` (owner, practice manager, ward manager, quality lead). At HQ: whoever handles updates or languages reads it, whoever handles updates writes. Tables: `hospital_app_weeks` (sums), `hospital_app_changes` (only added to). Each night: `hospital-app:measure`.

## Limits, part 1

- Questions for the round of an older stay are not in the list any more. They stay in the download "my data".
- The program does not know what a question is about. It would have to read the words.
- What a patient did on paper or with a nurse counts as "not done in the app".
- We see that somebody did not do a step, and not why. The page "Tell us how it was" asks for that.
- Shown to patients in English until a native speaker has checked the new words.
- No alarm when the nightly count is missing. The page says it.
- The button on the first page shows a new answer for 48 hours, also after somebody has read it.

## Not proven, part 1

- No patient has used this page. Whether one page is easier than nine buttons is what we believe, not what we measured.
- No notification has reached a real phone.
- All numbers on the pictures are made up.

## What we read, part 1

- [MyChart Bedside](https://play.google.com/store/apps/details?id=com.epic.bedside): care team, medicines, results, chat and wishes in one app, during the stay.
- [Johns Hopkins](https://www.hopkinsmedicine.org/patient-care/mychart/using-mychart-in-our-emergency-departments-and-hospitals): the list of questions is on the tablet of the hospital.
- [Interviews with 120 patients and 331 members of care teams](https://pmc.ncbi.nlm.nih.gov/articles/PMC6374145) about such a portal.
- [How patients of six hospitals used it](https://pmc.ncbi.nlm.nih.gov/articles/PMC7647162): people use it in different ways.
- [Netcare app](https://apps.apple.com/lb/app/netcare/id1300499459): papers before the stay, and news for up to five people about the way through theatre.
- **Still far ahead of us:** both have real patients. Netcare tells the family when somebody goes into theatre and comes out.

# Part 2 (28B): ward by ward

The plan says "two more wards". There is no real ward yet. We built the page with which a hospital goes from one ward to the next.

## Plan and decisions, part 2

1. **All wards on one page:** works with it, tries it (the pilot of 27E), has a day, has no day.
2. **One list for every ward,** written by the hospital. We propose nothing. New words in the list have to be ticked again.
3. **A day moves only with a reason.** Every day that was planned stays readable.
4. **Two leads are named together with the day,** one for the doctors, one for the nurses. Each one signs with own words. When something changes, the name does not count any more.
5. **A person says that the ward begins,** not before the day, the list and both names are there. Nothing is switched on by it.
6. **Back is possible at any time,** with a reason. Then the day and both names are over.
7. **Champions in every shift.** The hospital names them, and they have to say yes themselves. The page shows who is here now, and which shift has nobody. This holds nobody back.
8. **A question is answered once, and every ward reads it.** A champion of another ward can answer too.
9. **Two wards on one day:** the page asks if there are enough people. It does not forbid it.
10. **HQ sees how many wards are how far.** No name of a ward, no person, no words. Who needs a call stands on top, never who is fast.

Switch: `ward-plan`. No new ability: whoever works with beds reads and asks, whoever plans a pilot plans here (`RunPilot`). Tables: `ward_ready_lists`, `ward_ready_ticks`, `ward_dates`, `ward_champions`, `ward_questions`, `ward_plan_signs`, `ward_lives`, and `ward_plan_sums` for HQ. Each night: `wards:count`.

## Limits, part 2

- No message goes to somebody who was asked to be a champion, and none to a champion when a question comes. Both stand on the page.
- Not in the care app.
- The program does not know if champions have free time. The hospital can put it on its list.
- A finished pilot is not needed before a day. The hospital decides, and can put it on its list.
- "Here now" needs a plan of who works.
- HQ cannot see why a day has moved. It has to call.

## Not proven, part 2

- No hospital has used it, and no ward has begun.
- How many champions a ward needs. We say no number.
- Whether going ward by ward is better than all at once. Hospitals do both, and both have a price.

## What we read, part 2

- [Hospital in Sydney, BMJ Health & Care Informatics](https://informatics.bmj.com/node/298): ward by ward is usual for medicine charts in Australia. It takes long, and people get tired of change. Super users helped most when they had few or no patients of their own.
- [Study of two units in the United States](https://pmc.ncbi.nlm.nih.gov/articles/PMC4407776): how super users were chosen changed how much they helped.
- [Queen Victoria Hospital in England, 2025](https://www.digitalhealth.net/2025/11/queen-victoria-hospitals-first-epr-goes-live): 120 people of the staff became champions.
- [Vanderbilt University Medical Center](https://pmc.ncbi.nlm.nih.gov/articles/PMC6920050): what helped in the first three weeks.
- **Still far ahead of us:** these hospitals have really done it, with teams walking through the wards day and night.

# Part 3 (28C): hospital money live

One bill for the stay, claims, prices, deposits and the comparison with the old system were there. Missing were the morning of whoever works with them, and the first days with real money.

## Plan and decisions, part 3

1. **One list for the morning.** Stays without a bill, drafts to look at or to close, claims that came back, a yes of the medical aid that ends. Each line opens the page where the work is done. Nothing is done twice.
2. **Why does it wait?** A person writes it, names who can help, and can put it off until a day. On that day it comes back by itself.
3. **Before the first real bill:** the hospital writes what has to be ready, two people sign, and a person begins. Until then no bill of a stay can be closed.
4. **The first bills need a second person.** How many, the hospital decides. It counts for exactly this draft.
5. **A hospital that makes bills of stays already goes on.** The new function never stops it.
6. **A day of money is closed when drawers, card machine and bank agree.** First somebody types what stands there. Only then our number is shown.
7. **When it does not agree,** one person writes why, and another one agrees. No amount is changed.
8. **Medical aids and online payments come later.** They do not hold the day. The Money check of the month looks for them.
9. **No limit from us.** The groups of days are for the eye. Leaders speak of three to five days. We do not write it on the page.

Switch: `money-day`. Abilities: `CheckBills` works here, `SeeFinance` writes the list and begins. Tables: `money_plans`, `money_ticks`, `money_signs`, `money_begins`, `bill_waits`, `bill_looks`, `money_reads`, `money_days`, all only added to.

## Limits, part 3

- Days without a bill are counted, not the money that waits: before a bill is written nobody knows the amount.
- The number of the card machine is typed by hand. No machine and no bank is connected.
- A transfer counts on the day that a person wrote. The bank can show it one day later.
- No message goes to whoever can help. It stands on the page.
- A difference in a drawer keeps its own way with its own yes. It is shown, and not asked again.
- Not in the care app.

## Not proven, part 3

- No real bill of a stay was made, and no accountant has seen how a day is closed.
- No real medical aid was asked.
- How long this work takes on a busy morning.

## What we read, part 3

- [HFMA, list of measures](https://www.hfma.org/wp-content/uploads/2023/10/2023-Edition-MAP-Keys.pdf): days until the bill after a stay is one of the numbers that hospitals in the United States follow.
- [HealthLeaders](https://www.healthleadersmedia.com/finance/dont-let-dnfb-cripple-hospital-cash-flow): most of them begin to look after three days.
- [Hospital in Texas after a new system](https://www.beckershospitalreview.com/finance/texas-hospital-encounters-billing-cash-flow-issues-after-cerner-go-live): stays without a bill piled up, and money came later.
- [Hospital in Maine](https://www.healthcareitnews.com/news/go-live-gone-wrong): work was done and written down, and nothing was charged.
- **Still far ahead of us:** these systems send claims by themselves and learn from millions of answers.

# Part 4 (28D): watch and support

On call, night calls, Help, Fixes, Training and Ward by ward were there. Nobody could see one hospital as a whole, and nowhere stood who of us calls it, what we promised, and in which hours nobody answers.

## Plan and decisions, part 4

1. **One page per hospital**, for the support: wards live, questions that wait, calls for help, functions that are still new there. All of it comes from what is counted already.
2. **A hospital comes on the list by itself** when its first ward works with the program. HQ can put it there earlier, and says when the first weeks are over. No number of weeks is invented by us.
3. **One named person** cares for a hospital. Who leaves HQ cares for nobody, and the page says so.
4. **A talk is written down** with what was agreed, who does it, and until when. It cannot be changed later, only ticked.
5. **Only our own promise is called late as something we have to do.** The hospital is not pushed.
6. **Who stands on top:** a call for help, an urgent question, then who needs us. Then by name. No hospital is compared.
7. **Who answers when:** a week with the empty hours shown. In the empty hours an urgent call goes to who is on call, as before. No person is counted.
8. **A count of the night that is missing** (wards, hospital app) is now an alarm of the day, in the same line as results and claims.

No switch: only HQ sees it. Abilities: `HandleHelp` reads and writes, `HandleUpdates` changes the hours. Tables: `hospital_cares`, `hospital_talks`, `hospital_promises`, `support_times`, `night_counts`. Test system: `demo:hospitals`.

## Limits, part 4

- **There is no support phone number.** The owner has to give one before going live. We did not invent any.
- The hours say who answers questions. They wake nobody: that is done by On call.
- No message goes to our own person when a talk is due. It stands on the page.
- The hospital does not see on its own pages what was agreed. Our person tells it.
- Words that HQ writes are not read by the program. The page asks for no patient and no name.
- A count that has never run gives no alarm, so that a new system is quiet.

## Not proven, part 4

- No real hospital was called, and no real week of support was planned.
- How many people it takes to answer day and night.

## What we read, part 4

- [Vanderbilt University Medical Center](https://news.vumc.org/?p=270465): the maker of its system came back for visits after the start, as a fixed part of the plan.
- [Hospitals with an easy start](https://www.beckershospitalreview.com/healthcare-information-technology/ehrs/preparing-for-epic-inside-the-hospitals-making-go-live-look-easy): two rooms for support, one in the hospital and one at the head office.
- [Small hospitals, asked by KLAS](https://www.healthcareitnews.com/news/small-hospitals-changing-ehrs-faster-large-hospitals-says-klas-report): many want more help and better training.
- **Still far ahead of us:** these makers have people in the hospital in the first weeks.

# Part 5 (28E): first days of theatre and emergency

The plan of the rooms, the three checks, the count, sleep and recovery, the board and the first hour were there. Missing was the way from "it is built" to "today we begin", and the days after it.

## Plan and decisions, part 5

1. **Each of the two begins for itself**, on a day that the hospital writes. We recommend theatre first, because there most work is planned and a day can be made easier. The page says so, and holds nobody back.
2. **The list of what has to be ready is written by the hospital.** Each of the two has its own.
3. **Two leads sign with own words**, one for the doctors and one for the nurses. A new day, a new line or a new tick makes both names old.
4. **A person says that it begins.** Nothing is switched on or off. **An operation, the board and the first hour never ask this page.** A test reads the code for it.
5. **Who stands beside the team:** names and hours for the next 7 days. The emergency department never closes, so its empty hours are named, the nights too.
6. **The talk of each day:** how does it go, and what has to change? For each point somebody says if a person could be harmed.
7. **A serious point stays on top** until somebody writes what was done. While one is open, the first days cannot be ended. Going back to the old way is always possible.
8. **Two numbers for each:** finished operations and the minutes between two of them in one room. People who came, and how long half of them stayed. They tell how the work goes, never how good a person is.
9. **Days since a serious point.** The sprint plan asks for two weeks without a serious fault. The page counts them, and the hospital decides when it is enough.
10. **HQ sees** how far both are, and how many points are open. No words, no person.

Switch: `first-days`. Abilities: `SeeStart`, `LeadStart`, `LeadStartAsDoctor`, `LeadStartAsNurse`. Tables: `start_lists`, `start_ticks`, `start_dates`, `start_signs`, `start_lives`, `start_helps`, `start_talks`, `start_points`, and `start_sums` for HQ.

Also repaired here: the week of the staff on the wards had lost its page to Ward by ward (28B). The browser tests of GitHub found it. A label on a phone breaks into two lines now, so a page is never wider than the screen while its letters still load.

## Limits, part 5

- Only talks that somebody writes are counted. A day without a talk is shown, and nobody is called.
- A serious point wakes nobody. For that there is Help now.
- The minutes between two operations need both times and a room in the plan.
- We do not compare with the time before, because that was not in our program.
- Who helps is typed as a name. This person gets no message.
- Not in the care app.

## Not proven, part 5

- No real theatre and no real emergency department has begun with it.
- How long a talk takes, and if teams write it on a hard day.
- **Finished when** (sprint plan): two weeks without a serious fault, and exact bills. This needs a real hospital.

## What we read, part 5

- [Brigham and Women's Hospital](https://www.ama-assn.org/practice-management/digital/ehr-switch-poses-learning-curve-surgical-suite): a fifth fewer operations were planned for two weeks, and the time between two operations still grew in the first month.
- [Study of an emergency department](https://pmc.ncbi.nlm.nih.gov/articles/PMC3961764): people stayed longer at first, and after 4 to 8 weeks it was as before.
- [Lions Gate Hospital in Canada](https://www.cambridge.org/core/journals/canadian-journal-of-emergency-medicine/issue/C0AA70BDDEFADBCE74E7FF99FC1FEBC4?pageNum=6): extra doctors were on duty, and still fewer patients were seen in each hour.
- **Still far ahead of us:** these hospitals have done it with real patients.
