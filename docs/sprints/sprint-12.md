# Sprint 12: Pilot of wave 1

Started 26 December 2026. Five parts, each its own pull request. **There is no pilot centre and no native speaker yet.** We build our side and write down what is missing.

| Part | What | State |
|---|---|---|
| 1 | Languages for patients, checked by native speakers. Screen reader and keyboard | **Done on our side. isiZulu is a first try that nobody has checked** |
| 2 | Fixes for the clinic, what went wrong and what we learned, infection watch (role 19) | Next |
| 3 | Money tests: bank and cash match, refunds, returns, vendors (role 8) | |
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
