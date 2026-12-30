# Sprint 26: Home safely

Started 30 December 2026. Five parts, each its own pull request. Demo: a patient goes home with medicine, transport and a plan.

| Part | What | State |
|---|---|---|
| 1 | After two days: call or message, home equipment, the next doctor gets the report (role 51) | **Done on our side. No patient and no doctor outside has used it** |
| 2 | Intensive care and end of life: hourly chart, respectful process, required papers (roles 39, 41) | |
| 3 | Hospital claims: stay, theatre and implants, proof pack, answers (roles 15, 48) | |
| 4 | Safety review fixes: outside review, fix list, second security test (role 9) | |
| 5 | Discharge and support staff: what holds people back, porters, meals and cleaning (roles 49, 50) | |

**Finished when** the outside safety review has no open serious point. **From others:** an independent safety reviewer.

# Part 1 (26A): after two days

Goal: nobody is alone after going home. Somebody asks, somebody looks, and the next doctor knows what was done.

## Plan and decisions, part 1

1. **The hospital writes when and what it asks.** Days, number of calls and every question. A doctor who did not write it signs. "Two days" is only the name in our plan, not a rule of ours.
2. **In the app, or by phone.** Whoever has the app and a page for home gets one message in the daytime. From the next morning, or without the app, a person calls.
3. **An answer that worries does not wait for us.** The patient reads "Please call now" at once, with the numbers of the page for home. "I do not know" worries too, where the hospital said that an answer matters.
4. **A doctor has to look at it.** A call does not make a worry go away. It stays on top until a doctor has written what happens.
5. **Never "all is well".** The page says that somebody was asked, never how somebody is.
6. **Things for the home:** what, from whom, until when, is it there, was it shown, when does it go back. Nothing is ordered by itself, and nobody is held back by the list.
7. **The report for the next doctor is another paper than the page for the patient.** A doctor writes and signs it. The medicines of the moment of the signature go in by themselves.
8. **One yes counts for one report and one named doctor.** The patient reads exactly what goes out. In the app, or at the bed and by phone with the name of whoever said it. A no is fine. A yes can be stopped at any time. A new report needs a new yes.
9. **Link and code go two ways.** 30 days, five wrong codes close it. The database refuses an open door without a yes.
10. **The hospital sees if it was read.** When not, it calls the practice. The other doctor says "I go on with the care", or asks.
11. **Very private words** (HIV, the mind, abuse, birth, addiction) are pointed out before the patient decides.
12. **Somebody has died: one place knows it.** From then on no message goes to that phone, also no bill and nothing that was waiting. Booked visits leave the diary, care programmes end, open links close, no list asks anybody to call. A mistake is taken back with a reason. No flower on that page.

Switches: `after-home` and `has-died`. Abilities as for the page for home; `RegisterPatients` for a death. Tables: `after_rules`, `after_lines`, `next_reports`, `next_doors`, `next_looks`, `next_door_links`, `patient_deaths`. Each hour from 9 to 18: `home:ask`.

## Limits, part 1

- **The page has no alarm.** An answer that worries at night waits until somebody opens the page. That is why the patient is told to call. No message goes to a doctor yet.
- The questions are in the language in which the hospital writes them. Other languages come when two people can compare them.
- Whoever has no signed page for home cannot answer in the app, and is called.
- We send no e-mail: a person copies the link.
- A doctor who also works with our program opens the same link. The report does not go into the own files there by itself.
- From 12 to 17 years nothing goes out by a link until a health lawyer has answered.
- For somebody who cannot decide: only paper, by hand.
- A death is known only in the hospital or centre where it was written down.
- When a death was a mistake, visits and programmes do not come back by themselves.
- The staff pages are on the website, not in the care app.

## Not proven, part 1

- No patient, no nurse and no doctor outside has used it. All words in the pictures are invented.
- Whether fewer people come back to hospital. Studies do not agree, see below.
- Whether practices open a link with a code, or prefer paper.

## Studies, part 1

- [Automatic call after 48 hours](https://psnet.ahrq.gov/node/37067/psn-pdf): a quarter of the people reached had something new, and half of these needed a nurse.
- [Trial with calls by nurses, 2026](https://www.jmir.org/2026//e80529): fewer visits to the emergency department soon after, but no change in how many came back to stay.
- [Tshwane, South Africa](https://repository.up.ac.za/handle/2263/52143): clinics need written feedback of hospitals. The study is called "A blank page".
- [Victoria Hospital Wynberg](https://open.uct.ac.za/handle/11427/31798): letters after a stay met 67% of the standards.

## Leaders, part 1

Public pages, 30 December 2026. We have not used these products.

| Leader | What they do | Compared with us |
|---|---|---|
| [CipherHealth](https://cipherhealth.com/products/outreach/post-discharge-follow-up) | Calls and messages by itself within hours, questions, risks go to the team | **Far ahead: many hospitals, own numbers about fewer returns.** Ours sends one message and leaves calls to people |
| [Penn Medicine Connects](https://pennmedicine.org/news/internal-newsletters/system-news/2022/march/when-inpatients-go-home-the-penn-medicine-connects-post-discharge-program-ensures-theyre-not-alone) | Every patient of six hospitals gets a call within a day, a nurse follows up | Ahead: real, with a team behind it |
| [EpicCare Link](https://www.mountsinai.org/ms-connect/epic-care) | Doctors outside read the files of their patients | Ahead: the whole file. A practice has to sign up first. Ours needs no account, and shows one report only |

## To ask, part 1

1. Which hospital gives us its questions, and who signs them?
2. Who looks at worrying answers in the evening and at the weekend? Should a message go to that person?
3. Health lawyer: is the yes to the next doctor right like this, also for children, and for somebody who cannot decide?
4. Three practices: link with a code, or paper?
5. Who may write down that somebody has died: only reception, or nurses too?
