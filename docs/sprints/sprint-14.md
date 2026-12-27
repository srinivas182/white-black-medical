# Sprint 14: Results and first claims

Started 27 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Results in plain words: a doctor shows a result, with an own voice, and the patient can ask (role 51) | **Done on our side. No doctor and no patient has used it** |
| 2 | Order tests from the note, result in the story, follow-up task (roles 20, 22) | Next |
| 3 | Prepare claims: benefit check, codes, check before sending (role 15) | |
| 4 | Link to the claims switch, test side (role 1) | |
| 5 | Radiologist: licensed viewer, compare, speak the report (role 34) | |

**Finished when** an urgent result always reaches a named person. **From others:** test access to a claims switch, and a licensed viewer.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| When does a patient see a result | When a doctor shows it, as since sprint 11. **After 7 days without that, the doctors see it on a list** | At once, as in the USA: most people there like it. Or by itself after 9 days, as Ampath does. **The owner and a doctor can decide this later** |
| What stands on top | One of three heads, chosen by the doctor: as it should be, a little different and that is fine, we want to do something about it | Red and green numbers |
| May the head be wrong | "As it should be" is refused when a value is not as usual | Trust the tap |
| How a number is shown | On a line, with the usual range of this laboratory in the middle. Always with words | A table |
| Who explains | The doctor, in own words. What a test looks at: words of the centre, read by a doctor. **We deliver no medical text** | Texts from us, or from an AI |
| Audio | Two ways. The doctor speaks up to 2 minutes, in any of 11 languages. And the device reads the words aloud | A voice service on the internet: health words would leave the country |
| Reading aloud | Only with a voice that lives in the device, and only in the language of the words | The wrong voice for isiZulu: nobody understands it |
| Written words | Always needed, also with a voice | Voice only: deaf people and old phones get nothing |
| Questions | Under one result, answered by a doctor, or written down after a call | An open chat |
| How fast | The page says 24 hours, and that it is no promise. After that every doctor sees it. Our own choice | |
| Did it arrive | The doctor sees: opened, clear, or not opened. After 2 or 5 days it is on a list to call | |
| The message | "Something new for you from your visit". No test, no name. The link leads to the first page | |
| An old next step | Goes away when the same test was shown again | |
| Pictures (X-ray) | Not yet. They join when the radiologist can write a report, part 5 | |
| Switch | `plain-results`, needs `lab-results` | |

## Part 1 in short
**Doctor, one result:** head, words, ready sentences, language, own voice, next step with a day, and a look at what the patient will see.
**Doctors, Results and patients:** questions, not opened, nobody has told the patient. Four numbers, shown per week, how results looked.
**Words for patients:** what each test and value is. Written by the centre, read by a doctor. Ready sentences.
**Patient, website and app:** My results with what is new, one result with head, words, voice, next step, numbers on a line and over time, questions, "it is clear".

**Database, only added:** `result_letters`, `result_talks` (nobody can change a line), `plain_tests`, `plain_phrases`, `lab_works.told_at`. **API v1, added:** `/me/results` with one result, `ask`, `clear` and `voice`. `results` in `/me/people`. **New parts in the patient app:** expo-audio and expo-speech, without the microphone. **Demo:** `demo:centre <phone> <name> --letters=<phone of a patient>`.

**Limits:** only results of the own laboratory, not of outside ones. The doctor works on the website: not yet in the care app. The heads, steps and buttons can be translated, but that translation is not checked, so they stay English. A voice recorded in some browsers (WebM) does not play on old iPhones: then the page says so, and the words stand there. Old values of another unit are not joined. A patient cannot send a picture with a question. No answer by a nurse. Pages without a sign-in for people without a smartphone: none, they get a call.

**Found by the full browser run and repaired:** on the sign-in page of the apps the button "Send me a code" jumped 33 pixels when the languages came late, and a tap could miss it. Now the languages stand under the button, and a test watches this.

**Not proven:** no doctor and no patient has used it. No real phone has played a voice or read one aloud. Nobody has measured if people understand it better.

## The law and the rules, for part 1
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Tell a person about the own health, in a language that this person understands, and think of how well somebody reads | [National Health Act, section 6](https://www.acts.co.za/national-health/6__user_to_have_full_knowledge) | Words, own voice, 11 languages. **It does not replace the talk** |
| Exception: when there is strong evidence that knowing would harm the person | The same | A doctor decides, and can take a result out again |

**To ask:** how long do we keep questions and voices? Do they belong to the medical file? May a patient demand a result that no doctor has shown?

## Leaders, part 1
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Epic at Memorial Hermann](https://memorialhermann.org/about-us/newsroom/press-releases/epics-ai-tool-helps-patients-understand-test-results), USA | A computer drafts the words, the doctor corrects them. Over 55,000 messages | **Ahead: less typing, real use.** Ours has ready sentences only |
| [Oracle Health](https://www.fiercehealthcare.com/ai-and-machine-learning/oracle-health-debuts-revamped-ai-powered-patient-portal) | Patients ask an AI about their results | We let a doctor answer |
| [Ampath](https://www.ampath.co.za/my-lab-results), South Africa | Results in an app after the doctor agrees, or without that after 9 days. Some never | **Far ahead: a whole country.** The page says nothing about explanations or questions |

**What studies say:** [a line instead of a table](https://iro.uiowa.edu/esploro/outputs/journalArticle/Graphics-help-patients-distinguish-between-urgent/9984094506702771) worried people less about values that are nearly usual, and not less about extreme ones. [Most patients want results at once](https://pmc.ncbi.nlm.nih.gov/articles/PMC10028486/), 7.5% worried more, and more often when a value was not usual. Both from the USA.

**Our score, own judgement, minimum 9:** plain words with a head 9, own voice in the own language 9, questions with a person who answers 9, nobody is forgotten 9, look 9. **Below our minimum:** drafts by a computer **0**, results of outside laboratories **0**, ready translations **1**, in the care app **0**, tried by patients **0**.

## What we need from others, for part 1
**One doctor for two hours:** read the three heads, write the words about 10 tests. **Five patients**, two of them who do not like to read. Two phones, an old Android and an iPhone. An answer from the owner: may a result open by itself after some days when no doctor has shown it?
