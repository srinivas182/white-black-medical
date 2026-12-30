# Sprint 28: More wards, and the hospital live

Started 30 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Hospital in the app: all patient features, watch questions, improve | **Done on our side. No patient has used it** |
| 2 | Ward by ward: two more wards, champions, dates for the other wards | To build |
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
