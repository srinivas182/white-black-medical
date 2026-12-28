# Sprint 18: Pilot of wave 2, claims and laboratory beside the current systems

Started 28 December 2026. Five parts, each its own pull request. Demo: a report that puts the laboratory and the claims side by side with the current systems.

| Part | What | State |
|---|---|---|
| 1 | Patient fixes: plain words for 50 common tests, checked by a doctor, languages | **Done on our side. No registered doctor has signed a text, no translation of them exists, no patient has read one** |
| 2 | Clinic fixes: fewer taps in orders, result inbox, training videos | Next |
| 3 | Claims approval: switch certification, three medical aids, money exact (role 15) | Open |
| 4 | Load test: 1,000 centres in one cell, slow queries, cost per centre (role 1) | Open |
| 5 | Laboratory pilot: two weeks side by side, compare every result, sign-off of quality (roles 31, 32, 36) | Open |

**Finished when** there is no different result, and the certificate of the switch is here. **From others:** the pilot laboratory, and the date of the switch. **Both are missing, so this sprint ends with our side only.** We build and test it with made-up data.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Who writes the texts? | **We write a draft, a registered doctor signs it.** Since sprint 14 each centre had to write its own, and nobody has time for that | Buy a library: a contract, and often long texts in the English of doctors |
| From where | MedlinePlus of the library of medicine of the USA, because its own texts are free. We read, and wrote in our own words. The link and the day stand beside each text. **The encyclopedia on the same website belongs to a company, so it is not a source** | Leaflets of laboratories here: they belong to them |
| What is in a text | What the test looks at, and what it is for. **No range, no illness of the reader, no advice.** A test of ours looks for that | More: then it stops being the same for everybody |
| What does a yes cover? | **Exactly these words.** One changed letter, and it is a draft again. Before that, no patient on a live system sees it | The whole list at once: nobody reads fifty at once |
| How does the doctor work? | A link and a code, no account. One text at a time: yes, change, no, later. What changed since the last yes is marked | An account at HQ: slower, and it opens more than texts |
| Who says that the doctor is one? | HQ looks the number up in the public register, and ticks that it did | We ask the register by program: no open way found |
| Which text belongs to which test of a centre? | The same name is only a proposal. **A doctor of the centre says yes** | By itself: "Urea" can be two things |
| And the own words of a centre? | They stay, and win as soon as somebody writes them again | |
| Languages | Only signed texts go to native speakers. **Two different ones have to say yes**, as with everything about health. Then the page speaks that language | Translate by computer: read below what a university found |
| When the English changes | The translation is gone too, until it is checked again | Keep the old one: then it says something else |
| "I did not understand this" | One of three reasons, no own words, once for each person and text. **We store no name, no centre and no result** | A free field: people would write about their illness there |
| A test system | Shows drafts, and says so. **A yes from there never counts on the live system** | |
| Switch | `test-words`. The page of HQ is open before, so that a doctor can begin | |

## Part 1 in short
**HQ, page "Words about tests":** how many are signed, wait or have to be written again, find and change a text, invite a doctor or a native speaker, each language in percent, which texts patients did not understand and why, per week.
**A doctor or a native speaker, `/reader`:** one text at a time, on a phone too.
**Centre, "Words for patients":** ready words for a test and each value, with one tap when the names are the same.
**Patient, website and app:** the words next to the result, that a doctor has read them, and "I did not understand this".

**50 texts are written.** Not written, because we did not have a good page to read: tuberculosis, HDL cholesterol, pregnancy test, stool tests, urine culture. **Tuberculosis is important here, so it should be the first one that the doctor adds.**

**Database, only added:** `word_readers`, `test_text_versions`, `test_text_reads` and `test_text_stucks` (nobody can change or delete a line in the last three), two columns on `plain_tests`. **API v1, added:** `why` and `ready` in a result, `/me/results/{link}/{work}/stuck`.

**Limits:**
- A native speaker starts with an empty field: we wrote no first try in isiZulu, isiXhosa or Afrikaans for medical words.
- A signature does not end after some years. MedlinePlus looks at its own pages at least every three years. **Open.**
- One signature is for all centres. A centre can write its own words instead.
- HQ has to look the number up by hand, and nobody checks that it did.
- No pictures and no voice for these texts.
- "Not understood" is only what people tap. Who says nothing may not have understood either.

**Not proven:** no doctor, native speaker or patient has used it.

## The law and the rules, for part 1
Read on 28 December 2026. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| A patient has to be told in a language that the person understands, where possible ([National Health Act, section 6](https://www.acts.co.za/national-health/6__user_to_have_full_knowledge)) | Short words, and languages. Our text helps, **it does not replace the talk with the doctor** |
| Texts of MedlinePlus itself are free to use, those of the company A.D.A.M. are not ([about using content](https://medlineplus.gov/about/using/usingcontent/)) | Only the free part was read. Nothing was copied |
| Do not use their logo or let it look as if they agree with us ([MedlinePlus Connect](https://medlineplus.gov/medlineplus-connect/web-service/)) | HQ and the doctor see the source, with the words that this library has not checked ours. Patients see no name of it |
| POPIA: health information is a special kind | "I did not understand this" keeps no person. **To ask: is the locked mark that stops a second tap still personal information?** |

## Leaders, part 1
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Lancet Laboratories](https://www.lancet.co.za/patient-information-leaflets/), South Africa | Leaflets for patients, and an app | **Ahead: their own doctors stand behind the texts** |
| [Ampath](https://ampath.co.za/pathology-pamphlets), South Africa | Leaflets about single tests, [an app](https://apps.apple.com/za/app/ampath/id1370756724) with results | **Ahead for the same reason, and used by many people** |
| [MedlinePlus Connect](https://medlineplus.gov/medlineplus-connect/web-service/), world | Portals for patients open the right page for a test | **Far ahead: many more tests, looked at by experts** |

**Why it matters:** in a [study in twelve clinics in Gauteng](https://phcfm.org/index.php/phcfm/article/view/4492/7391) only about one person in five knew the English health words well enough. In their own language it was between 56 and 97 in 100. The [University of the Western Cape](https://uwcscholar.uwc.ac.za/items/a002663d-c160-48b3-b5d2-080efb566128) had computers translate leaflets about medicine, and people check them. We do not start with the computer.

**Their gap, as far as their pages show:** the leaflet stands next to the result, not in it, and we found no button for "I did not understand". **Ours** stands under the value, a doctor signs each word, and HQ sees which words fail.

**Our score, own judgement, minimum 9:** a yes only for these words 9, fast for the doctor 9, no name with "not understood" 9, look 9, honest about drafts 9. **Below our minimum:** texts signed by a real doctor **0 of 50**, languages **0**, read by a patient **0**.

## What we need from others, for part 1
**A registered doctor, about two hours:** read 50 texts, and write the one about tuberculosis. **Two native speakers for each language, half a day each.** **Five patients:** read ten texts and say in their own words what they mean.
