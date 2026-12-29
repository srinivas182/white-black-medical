# Sprint 22: Safe medicine

Started 29 December 2026. Five parts, each its own pull request. Demo: the wrong medicine is scanned, and the app stops it.

| Part | What | State |
|---|---|---|
| 1 | My hospital day: what happens next, meals and needs, questions for the round (role 51) | **Done on our side. No patient, ward or kitchen has used it, and nobody who knows food and allergies has checked the list of the kitchen** |
| 2 | Hospital pharmacist: check by risk, suggest a dose, compare lists (role 47) | Next |
| 3 | Ward stock and charges: items to the patient, ward cupboards, daily charges (roles 18, 47) | |
| 4 | Scanners and bands: band and medicine scan, label printers, test devices | |
| 5 | Medicine round: two scans, refused or missed, second person (role 39) | |

**Finished when** 200 test scans went through without one wrong match. Not begun.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| What does the patient see about the day? | **Only what a person of the ward has released, in words for the patient.** Tasks of the ward never appear by themselves | Show all tasks: then somebody reads "bowel chart", or a test that nobody has explained |
| Bad news and results | Never here. The nurse ticks before each line that the patient knows about it already | A filter by the program: it cannot know |
| Times | "About". Half an hour over it the phone says: it takes a little longer | Exact times: broken every day |
| Is it a bell? | **No. Every page says so.** For pain and "I feel worse" the first words are: press the bell now. Then it goes to the ward too, on top of the list | Replace the bell: a phone can be empty or without network |
| Who answers? | "I come" with a name, then "done". The patient sees both. If nobody looks after this patient, it stands in the menu of the whole team | |
| Tapped twice | One open wish of each kind | |
| Where does the menu come from? | **The hospital writes meals, dishes, kinds of food and the hour when the choice ends. None from us** | A list of diets from us: a decision about health |
| Allergies | In the words of whoever wrote them, with the source. **Never "no allergies": it says "nobody wrote anything down"** | |
| The same word in dish and allergy | On the phone the dish cannot be chosen. The ward has to tick that it asked patient and kitchen. The kitchen sees a red line | No check. Or a check that says "safe": it compares words and not food, so it never says that |
| Nothing by mouth | The ward sets it. It wins over everything: phone, kitchen, water. It ends only when a person changes it | It ends by the clock: dangerous when the operation is late |
| The kind of food changes | What was chosen before and does not fit is not cooked. The list says: call the ward | |
| After the end of the choice | Only the ward can change it. The tray is marked as changed late | |
| What does the kitchen see? | Bed, name, birth date, dish, kind of food, words of the ward, allergies. Not why somebody is here | Only a number: then a tray goes to the next bed |
| Who answers questions? | A doctor who goes on rounds: in few words, or "we talked about it" | |
| Questions of the family | Through the patient. The family page of sprint 21 only tells | |
| Switch | `hospital-day`, for hospitals. Needs `ward-nurse` | |

## Part 1 in short
**Patient, website and app, "My day in hospital":** what comes next, six wishes, questions and answers, meals of today and tomorrow, who looks after me, which doctor wrote about me today, and visiting times. A parent sees it for a young child.
**Hospital, "Beds", "Wishes and questions":** pain first, then the oldest; who has no nurse, who has not chosen; the usual time until somebody comes; a chart with a table. **Day of one patient:** release a line, food, choose for somebody without a phone, answer.
**"Meals":** one list for each meal, by ward, with numbers of each dish, to print. **"Menu":** meals, kinds of food, dishes.
**Care app:** wishes, "I come", "done"; the doctor answers questions on the round.

**Database, only added:** `day_lines`, `patient_needs`, `round_questions`, `food_kinds`, `food_meals`, `food_dishes`, `food_rules`, `food_choices`. What somebody may eat and has chosen cannot be changed or deleted, only followed by a new line. **API v1, added:** `/me/stay/day`, `/patient-day`, `/stays/{stay}/day`. All of it stands in "my data".

**Found while testing:** two quick taps on day and meal in the kitchen lost the first one on a slow line. Repaired.

**Limits:**
- Words are compared, not food. "Dairy" is not found in "milk", and a wrong word finds nothing. **A person has to look at each allergy.**
- No sound and no message to the nurse when a wish comes. The list looks for news every 15 seconds while it is open.
- A patient without a phone asks at the bed. The ward can choose meals for this person.
- The patient needs the code from the desk once, as for all pages of the hospital.
- Speaking a question uses the microphone of the phone keyboard, not our own speech service.
- The program does not know if a tray has arrived, or how much somebody ate or drank.
- That somebody printed the list of the kitchen is not written down yet.
- New words for patients are English until native speakers have checked them.

**Not proven:** no patient, ward or kitchen has used it. All names, dishes, wishes and answers in the pictures are invented.

## The law and the rules, for part 1
Read on 29 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| [Lawyers about the law on personal information](https://werksmans.com/the-legal-and-ethical-processing-of-healthcare-information/): a hospital may use facts about health for care and for running the hospital | The kitchen gets only what a tray needs. **To ask: may the kitchen, or an outside caterer, read names together with allergies?** |
| [New rules of March 2026](https://www.eversheds-sutherland.com/en/austria/insights/new-popia-regulations-processing-of-health-information) about facts on health | **To ask: do they reach the pages of this sprint?** We have read only a summary |

## What studies say, for part 1
- [Reports of hospitals in Pennsylvania](https://collections.nlm.nih.gov/catalog/nlm:nlmuid-101661143-pdf): of 285 mistakes with food, [181 were about allergies](https://www.foodservicedirector.com/operations/study-shows-challenge-getting-right-meal-right-acute-care-patient). Others were a wrong diet, a tray for somebody else, and food for people who may not eat. The list of our kitchen has an answer to each of the four.
- [A page of questions before the round](https://www.imrpress.com/journal/BJHM/80/8/10.12968/hmed.2019.80.8.472): more than 8 of 10 patients said that it helped. That was paper on one ward for surgery.
- [Patients with a tablet in Ohio](https://www.thieme-connect.de/products/ejournals/html/10.1055/s-0039-1677722?lang=de) used it most for meals, for looking things up and for seeing who cares for them. The team worried about messages. So we have six fixed wishes and no chat.

## Leaders, part 1
| Who | What they do | What we saw as a gap |
|---|---|---|
| Epic, [MyChart Bedside](https://pmc.ncbi.nlm.nih.gov/articles/PMC7647162) | Schedule, wishes, meals, values, results and teaching, on a tablet or the own phone | **Far ahead: used for years, medicines and results too.** Many hospitals [hand out tablets](https://pmc.ncbi.nlm.nih.gov/articles/PMC9008224), and that is work for nurses. Ours runs on the own phone |
| South Africa: [MediCater](https://medicater.co.za) | Meals at the bed for hospital groups and caterers | **Ahead: real kitchens and real wards.** Its public pages are about food. We found no questions for the round there |
| [Netcare app](https://www.netcare.co.za/Netcare-Apps) | Papers before the stay, a guide, and a summary afterwards | We found nothing about the day itself on that page |

**Better in our design:** the day, wishes, food and questions stand on one page of the own phone; no line without a person; "nothing by mouth" stops phone and kitchen at once; every wish gets an answer with a name. **Not better:** no real use, no medicines, no results, no link to a kitchen program.
