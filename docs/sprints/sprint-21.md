# Sprint 21: Ward care

Started 29 December 2026. Five parts, each its own pull request. Demo: a day on a ward, from the list of tasks to the round.

| Part | What | State |
|---|---|---|
| 1 | Family updates: only with a yes, short messages, visiting times (role 52) | **Done on our side. No hospital and no family has used it, and no lawyer has read how the yes is given** |
| 2 | Ward doctor: round by voice, order sets, answer warnings (role 42) | Next |
| 3 | Case manager: days given and used, ask for more, explain costs | Open |
| 4 | Without network: ward lists on paper, enter later | Open |
| 5 | Ward nurse: tasks by time, charts, early warning score | Open |

**Finished when** a clinical lead has signed the warning rules. Not met. The rules are never ours.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| What counts as a yes? | **The patient taps it in the own app, or signs a paper.** The ward writes down where the paper lies | A yes said at the bed. We planned that, read the law, and left it out: it asks for a yes in writing |
| And without a yes? | Nothing goes out, not even that somebody is here. The outside page says the same for a wrong link, no yes and a stay that is over | "We cannot say": that already tells it |
| What is it a yes to? | Three things, each with its own tick: is here and when to visit, when I go home, a short word. Nothing is ticked before | One yes for everything |
| Take it back | One button for the patient, or by the ward. **It counts at once: also a page that is open now closes.** A later yes gets a new link and a new code, and old news stays hidden | At the next message |
| Somebody who cannot decide | The hospital writes down who decided and why. We do not say who may | A list of relatives from us: a guess about law |
| A young child | The parent taps it, as for all other things of the child | |
| What does the SMS say? | Only that there is news, and a link. No name of the patient, no ward, no words, no code | The words in the SMS: other people see a screen |
| The code | Six numbers. The patient tells them, or the ward by voice. Never in the message. Five wrong ones close it | A code by SMS: whoever holds the phone reads all |
| What can be told? | Four fixed texts, or up to 240 letters of the ward. For own words a tick is needed: "I have read it once more" | Free text without a second look |
| Bad news | **Never by message.** The page says it above the form. After a death the page of the family closes, and nothing can be sent | A text for it |
| After the stay | The page stays open for two days, then closes | For ever |
| Visiting times | The hospital writes them, for all wards or for one, with own words, how many people, and days that are different. **None from us** | Usual times filled in |
| Switch | `family-news`, for hospitals. Needs `wards` | |

## Part 1 in short
**Hospital, "Beds", "Family news":** how many patients have somebody who may be told, who heard nothing today, who has no yes, the visiting times, days that are different, and 14 days as a chart or a table.
**Hospital, a stay, "Family":** who may be told and what, the ground of the yes, send news, what was told, by whom, and when it was opened. A paper to sign.
**Patient, website and app, "Who may be told":** add somebody, change, take back, a new code, and read everything that was told. Works at home before the day too, and goes along into the stay.
**Family, without an account:** a link and a code, the news, and when to visit today.

**Database, only added:** `family_people`, `family_yeses`, `family_news`, `family_looks`, `visit_times`, `visit_breaks`, `family_links`. Nobody can change or delete a line of the yeses, the news, the looks and the times. The database refuses a yes without a ground. **API v1, added:** `/me/stay/family` and what belongs to it; `/me/people` has `inside`.

**Found by our own tests, and repaired:** two visiting times on the same day were refused without a word on the screen.

**Limits:**
- The program cannot know if own words of the ward name an illness. It asks for a second look.
- Own words of a ward about visiting can hint which ward it is. The name of the ward is never shown to the family.
- Whoever passes on link and code passes on the news. The page asks to keep it private.
- Nobody can answer to a message. The page says: call.
- News goes to phones only, not to e-mail.
- The paper to sign is a draft and says so on it.

**Not proven:** no hospital, patient, family or lawyer has used it. No SMS service is connected. All names, times and words in the pictures are invented.

## The law and the rules, for part 1
Read on 29 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| National Health Act, [section 14](https://www.acts.co.za/national-health/14__confidentiality): the stay itself is confidential too, and the patient has to agree in writing before it is told | No message without a tap or a paper. **To ask: does a tap in the app count as "in writing"?** |
| A [society that protects doctors](https://www.medicalprotection.org/southafrica/casebook/casebook-september-2012/disclosing-patient-records): relatives have no right of their own to know, except parents | We never offer "next of kin" as a ground |
| Adults who cannot decide | **To ask: who may say yes to family news for them, and what has to be written down?** |

## Leaders, part 1
| Who | What they do | What we saw as a gap |
|---|---|---|
| [Vocera Ease](https://www.stryker.com/us/en/acute-care/products/vocera-ease.html), used for example by [Lehigh Valley](https://lvhn.org/ease-app) | Texts, photos and videos to the family during an operation or a stay. The patient signs and chooses who | **Ahead: pictures, and many hospitals.** The family needs an app |
| [Houston Methodist](https://pmc.ncbi.nlm.nih.gov/articles/PMC10037736) | Texts that start by themselves from the hospital program, to people whom the patient named. [Most patients ask for it](https://it.houstonmethodist.org/?p=28420) | **Ahead: measured with real families.** Built for one hospital group |
| [Mediclinic](https://mediclinic.co.za/en/home/visiting-hours.html) | Visiting hours and the number of visitors for each kind of ward, on the internet | We found no news for families, and no page for one patient |

**Better in our design:** one yes for each kind of news, taken back at once also on an open page; the patient reads all that was told; no name in the SMS; no app needed; an automatic stop after a death. **Not better:** no photos, nothing starts by itself, and nobody has used it.
