# Sprint 12: Pilot of wave 1

Started 26 December 2026. Five parts, each its own pull request. **There is no pilot centre and no native speaker yet.** We build our side and write down what is missing.

| Part | What | State |
|---|---|---|
| 1 | Languages for patients, checked by native speakers. Screen reader and keyboard | **Done on our side. isiZulu is a first try that nobody has checked** |
| 2 | Fixes for the clinic, what went wrong and what we learned, infection watch (role 19) | **Done. Closed until a quality lead has read the words** |
| 3 | Money tests: bank and cash match, refunds, returns, vendors (role 8) | Next |
| 4 | Security and load test, putting a backup back (role 9) | |
| 5 | Pathologist: sign with words, urgent result confirmed, normal ones in groups (role 32) | |

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Who writes the isiZulu | We made a first try of 189 short texts. **A native speaker reads each one before a patient sees it** | A translation service while the page loads: nobody has read it |
| Words about health, consent, sharing, online visits | **Two different** native speakers | One |
| A text that is missing | Stays English, word by word | Hide the page |
| When patients can choose a language | When every text of sign-in, home and visits is checked (362 texts) | From the first text on |
| Which pages | Patients only: website, app, messages. Staff stay English | All at once: 5 to 10 times as many texts |
| Where the choice is kept | With the account, so it goes along to another phone | On the phone only |
| Test systems | Show the first try, and say so on the page | |
| Own texts of a centre | Win over our translation | |
| WhatsApp | **Stays English.** Meta approves every text in every language | |
| Approve | One text at a time, no "approve all" | Faster, and nobody has read them |
| A translator works in Excel | A table goes out and comes back. All that comes back is a draft | Work on the page only |
| Place where patients report a wrong word | Help, with the topic "A word is wrong or not in my language" | A new page |

## Part 1 in short
**Patient, website and app:** choice on the sign-in page and at home, each language in its own word. SMS and the sign-in code too. The app keeps the texts and opens in the language without internet.
**HQ, Languages** (super admin, onboarding and training): texts per place, missing, not checked, one of two, checked. Write, "was read" with the name of the native speaker, take back, table for a translator, per week, who read them.
**For everybody:** "Skip the menu" as the first stop of the keyboard. After a change of page the keyboard and the voice start at the new heading.
**Checked by machine:** 13 pages of a patient on four sizes of screen, with normal and large text, no movement, every button with a name, WCAG 2.2 AA rules of axe.

**How it works for developers:** a text of a page for patients stands in t`...`, a text of a list goes through `say()`. Then run `pnpm --filter @bwm/domain words`. A test fails when the list is old.
**Switch:** `languages`. It belongs to a person, so it works for all patients as soon as the first centres have it. Off: all is English, nothing is lost.
**Database, only added:** word_texts, word_events, `accounts.language`. **API v1, added:** `/words`, `/words/{lang}`, `/me/language`, `language` at sign-in. **Demo:** `demo:languages`.

**Limits:** staff pages, bills, prescriptions and other papers are English. What a doctor writes is never translated. Some sentences are put together from two texts, and that can be clumsy in isiZulu. No plural forms. Dates have the order of English. isiXhosa and Afrikaans are empty. The page `/start` and the public pages are English.

**Not proven:** **no native speaker has read one word. No person with a screen reader has used it**, and a machine finds only a part of the problems. No real SMS in isiZulu.

## The law and the rules, for part 1
Read on 26 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Tell the patient in a language that the patient understands, where possible, and think of how well somebody reads (National Health Act, section 6) | [Section 6](https://www.acts.co.za/national_health/6__user_to_have_full_knowledge.php) | This helps. **It does not replace the talk with the doctor** |
| USA: a person has to review a machine translation of critical text. Not a law here, a good rule | [45 CFR 92.201](https://www.ecfr.gov/current/title-45/subtitle-A/subchapter-A/part-92/subpart-C/section-92.201) | Stricter for health and consent: two people |
| isiZulu is the language spoken most at home, 24.4% | [Statistics South Africa](https://www.statssa.gov.za/?p=18173) | The first one |
| WhatsApp has isiZulu and Afrikaans for templates | [Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/supported-languages/) | Later, with approval |

**To ask:** is a yes to consent good when the person read it in isiZulu and the lawyer wrote it in English? Which text counts?

## Leaders, part 1
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [MomConnect](https://www.itu.int/net4/wsis/stocktaking/Prizes/2026/Details/17720121703313989), South Africa | 11 official languages, more than 5 million mothers | **Far ahead: real languages, real people** |
| [Epic MyChart](https://apps.apple.com/mt/app/mychart/id382952264) | 13 languages in the store, none of South Africa | Ahead in number and use |
| [Kena Health](https://www.itweb.co.za/content/G98Yd7LGlQDvX2PD), South Africa | English only when that article was written, others planned | We did not find newer news |
| [Hospitals in the USA](https://www.healthday.com/healthpro-news/health-technology/three-in-10-hospitals-offer-patient-portal-access-in-english-only) | About three in ten have a sign-in page in English only | Why ours begins at the sign-in |

**Our score, own judgement, minimum 9:** nobody reads an unchecked text on the live system 9, two people for health words 9, way for a translator 9, choice 9, keyboard and page structure 9, look 9. **Below our minimum:** isiZulu that is ready **1**, other languages **0**, WhatsApp in a language **0**, tested by a person with a screen reader **0**.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Where reports of mistakes stand | Stay under Safety, as before. New next to them: the reason, seen before, a task with a person, a lesson | A second place for the same thing |
| Reasons | Eight about the work and one "something else". None about a person | A free text: then nobody can count |
| Closing a report | Not while a task for it is open | A warning only |
| Did it help? | The lead is asked 30 days after a task is done (our choice) | Believe it |
| Lessons | For everybody who works there. The lead sees how many have read it, **not who** | A list of names: then people tick without reading |
| Clean hands | The five moments of the WHO. Moments and cleaned hands are counted, **never who** | Names: people behave for the list, and stop telling |
| Lists for rounds | The centre writes its own. Two short examples to start | A copy of the inspection tool: it changes, and it is not ours |
| Which infections | **We deliver no list.** The centre writes its own, and ticks that it looked at the official one | A list of ours: it would be wrong one day, and it looks like medical advice |
| More than usual | From 2 in 14 days on (the centre can change it), and more than twice the usual of the 12 weeks before | Statistics for hospitals: too few people in a clinic |
| Reporting to the authority | A time and a reminder. **A person does it on the page of the NICD** | Send it: we have no agreement, and a mistake would be ours |
| Who sees names | The care team. The quality lead sees the number of the file | Everybody with the page |
| Colleagues who are ill | Counted without a name | |

## Part 2 in short
**Clinic fixes:** the therapist gets a message when it hurts at home (325). Midwives and doctors get one for a sign of danger that cannot wait (398). No message says about whom.
**Quality, for everybody:** tasks for me, lessons to read. **Lead** (owner, practice manager, quality lead): all tasks, lists, reasons, what is most often not fine, percent per month. **Rounds:** yes, no, not here; or counting hands with the thumb.
**Infections:** who, since when, sure or not, from here or outside, keep apart (stands in the file for the care team), to report, over. A warning when there are more than usual, with a task and an end.
**A report under Safety:** why it could happen, the same reason before, who changes something, tell the team.

**Switch:** `quality`. Off: the pages are closed, Safety goes on as before.
**Database, only added:** quality_lists, quality_rounds, quality_tasks, lessons, lesson_reads, infection_kinds, infections, infection_alarms, `incidents.causes`. **Messages, added:** care_now, task_given. **Demo:** `demo:centre ... --quality=PHONE` (phone of a quality lead).

**Limits:** website only, not in the care app. No photos on a round. No papers of the steriliser, only a list. Laboratory results do not fill the list of infections. Nobody is told who shared a room. A free word can still name somebody. The number of a task is not on "My day". Still open from before: a health call with nobody chosen sends no message (420), allergies from own steps (240), and the rights of a hygienist (329).

**Not proven:** no quality lead or nurse has used it. No real infection was followed. Our rule for "more than usual" is simple and has not been tested against real numbers.

## The law and the rules, for part 2
Read on 26 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Notifiable conditions: the first group within 24 hours, the second within 7 days. Whoever makes the diagnosis reports it | [Regulation 13](https://source.acts.co.za/national-health-act-2003/n1434_13__notification_and_rep.php) | The centre chooses the time from the official list. Reminder, late, who did it |
| A health establishment keeps the risk of outbreaks and infection low, with places to wash hands | [Norms and standards, 8](https://www.acts.co.za/national_health/n67_8__infection_prevention_an) | Rounds and the list |
| Health information is special personal information (POPIA, sections 26 to 32) | Known to us, not read again today | Few people see names, notes are locked |

**To ask:** how long may the list of infections be kept? May a quality lead who gives no care see the number of a file? Does the OHSC accept rounds that are kept like this?

## Leaders, part 2
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [RLDatix](https://rldatix.com/en-mea/), also for Africa | Reports, risks, and [outbreaks with contact tracing](https://rldatix.com/en-uke/products/infection) | **Far ahead: laboratory feeds, contacts, thousands of hospitals** |
| [SafetyCulture](https://safetyculture.com/checklists/infection-control-audits/) | Thousands of ready checklists, actions, an app | **Ahead: photos, signature, ready lists.** Not joined to the patient file |
| WHO [observation form](https://depts.washington.edu/edgh/app-ipc/web/project-resources/SSI/hh_observation_form.pdf) | Moments and actions on paper | Same idea, the sum is made by itself |

**Our score, own judgement, minimum 9:** from a report to a change that is checked 9, lessons without names 9, rounds 9, privacy of infections 9, reminder to report 9, look 9. **Below our minimum:** outbreak work (contacts, rooms, laboratory) **2**, care app **0**, photos **0**, used by a quality lead **0**.
