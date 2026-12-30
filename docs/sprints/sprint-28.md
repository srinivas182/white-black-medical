# Sprint 28: More wards, and the hospital live

Started 30 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Hospital in the app: all patient features, watch questions, improve | **Done on our side. No patient has used it** |
| 2 | Ward by ward: two more wards, champions, dates for the other wards | **Done on our side. No real ward has a day** |
| 3 | Hospital money live (role 16) | To build |
| 4 | Watch and support (roles 1, 5) | To build |
| 5 | Theatre and emergency live (roles 42, 43) | To build |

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
