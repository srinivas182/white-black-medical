# Sprint 9: Doctors together, stock and reports

Started 25 December 2026. Four parts, each its own pull request.

**Aim.** Doctors help each other without WhatsApp, nothing runs out or gets too old, and an owner sees what goes on without seeing who.

| Part | What | State |
|---|---|---|
| 1 | Ask another doctor: own team, elsewhere, or without the name. Advice in the record. An interpreter joins an online visit (roles 20, 64) | **Done, not yet used by real doctors** |
| 2 | Stock and dispensary: batches and end dates, controlled medicines, pull back a batch (role 18) | Next |
| 3 | Returns and loan machines, service dates, quotes and vendor staff (roles 56, 60, 62) | Open |
| 4 | Reports: ready ones, build your own, no names in grouped data (roles 1, 10) | Open |

**Finished when** reports never show a group smaller than the safe number. **From others:** the rules for dispensing, confirmed by a pharmacist.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Ask somebody in the own team | No extra yes. The colleague opens the file as always, and that is logged. Private notes stay closed | A yes each time: slows down normal care, and the law does not ask for it as we read it |
| Ask a doctor elsewhere, with the name | A yes each time, for this doctor and these facts. Signed on the screen, or said and written down. One more doctor needs one more yes | One yes for all doctors: the patient would not know who reads |
| Who says yes | The patient. Under 12 a parent or guardian | |
| Without the name | No yes needed, because nobody can know who it is. The server refuses names, numbers, e-mail, birth date and the centre in the text. Dates, places, jobs and rare things have to be read again, with a tick. No photos. Age in years, from 90 in one group | Only a rule on paper: people forget it |
| How we know it is a doctor | Who asks looks up the number at the council, or knows the doctor, and says which. The other one needs the link, the own registration number and a code on the phone | A list of checked doctors by HQ: possible later, when there is a way to ask the council by machine |
| What the other doctor sees | A copy of what was ticked, as it was then. Never the file | The live file: then nobody knows later on what the advice was based |
| How long | 7 days, half an hour each time it is opened. Closed at once by "stop" or "finish" | Until somebody thinks of it |
| Who is responsible | Who asks. The screen says so to both. It cannot be finished without saying what is done | |
| The advice | Signed with name, number and time. Lines can only be added, the database refuses changes | A chat where people delete lines |
| Urgent | A message to the other one, red after 1 hour (48 hours if not urgent). On each page: not for an emergency, call | An alarm that promises an answer: we cannot promise it |
| Money between doctors | Not through us | A fee per answer: a contract and a tax question |
| Best doctors, stars, lists of who answers most | None | It would change whom people ask |
| Interpreter | Asked by the care team, comes only after the yes of the patient and an own promise. Only the voice. Either side sends out at once | A link that anybody can pass on |
| A child as interpreter | Never | |

## Part 1
**Doctor, nurse and clinical associate (website), Ask others:** what waits for me, what I asked, how long an answer takes, how often advice is used, who is asked. From the story of a patient: "Ask a doctor".

**Doctor elsewhere (website, no account):** link, own number, code. Reads the question and what was ticked, asks back, signs the advice, prints it for the own records.

**Patient:** the passport shows that a doctor was asked, who, and when. In an online visit: "May Lindiwe translate for you?", yes, no, and send out.

**Care app:** what waits, answer, and ask the own team. **Patient app:** the question about the interpreter.

**Switches `talks` and `interpreter`.** HQ can turn them on only after ticking that a health lawyer has answered in writing. Off: no page and no link opens. What was advised before still stands in the file.

**Database, only added:** talks, talk_guests, talk_lines (nobody can change a line), talk_links, interpreters, interpreter_links. **API v1, added:** `/talks...`, `/patients/{patient}/ask`, `/visits/{visit}/online/interpreter`. **Scheduler:** `talks:forget`, each night: phone numbers of outsiders after 90 days, and old links. Names, numbers of the council and the advice stay with the record.

**Messages say nothing about health:** only that somebody asks, and a link.

**Found and repaired while testing:** with a real LiveKit server the interpreter did not hear the patient when the patient also sent a picture, and the picture went to the interpreter too. Now the service itself keeps pictures back from an interpreter; the television in a waiting room, which asks all the time, could have shut the call links of everybody in the same building, because all pages shared one counter per address; an interpreter who was sent out still saw "Connected"; the hint "tick the box" got lost because the page of a call always loads afresh; two questions about one patient had the same name for a screen reader.

**Limits:** a third doctor cannot join a call, only an interpreter. The app asks only the own team, for a doctor elsewhere use the website. Photos on the website only. The words are checked in English, with a few in Afrikaans. **No rule finds every story that only one person in a town has: a person has to read it.** The number at the council is not checked by us. If two people share the phone, the code reaches both. An interpreter who comes to the centre in person is not written down here. Messages carry the name of the centre.

**Not proven:** no doctor and no interpreter has used it. Three people in one call were tried with three browsers on one computer, also through a real LiveKit server, not on mobile networks. The numbers in the previews are invented.

**Demo:** `demo:centre … --talks`, with `--call=...` also the interpreter.

## The law, for part 1
Read on 25 December 2026. **A health lawyer has to check our reading, above all: no extra yes in the own team, questions without a name, and the promise of the interpreter.**

| Rule | Where | What we did |
|---|---|---|
| Information about a patient is confidential. It goes to others with written consent, or by a law or a court | [National Health Act, section 14](https://www.acts.co.za/national-health/14__confidentiality) | A yes, signed or written down, with name and time. **Is "said and written down" enough? Open** |
| Who works in the centre may use it for a lawful purpose, within the own duties, and in the interest of the patient | [Section 15](https://www.acts.co.za/national-health/15__access_to_health_records) | Own team without an extra yes, every opening logged |
| Online care: who treats stays responsible and keeps the records. Who advises keeps own records of the advice and of what was received | [HPCSA booklet 10, December 2021, 5.3](https://foh.fra1.digitaloceanspaces.com/activity/14666/article/RnMy1UigBepNcPjogLRmHxE8VCYh47hOUueRcZq9.pdf) | Said to both on the screen. The other doctor can print all of it |
| Consent also covers who else is there, and sharing | The same, 5.7 | The patient is asked first, and the interpreter comes after that |
| Doctors abroad need a registration there and here | The same, 5.1 | The number is asked in the form of the HPCSA |

## Leaders, part 1
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Vula Mobile, South Africa | [Chat and referral to specialists, more than 32,000 health workers](https://www.drkfoundation.org/?p=18660) | **Far ahead: specialists on call are already there.** We have the way, not the people |
| Siilo, now Doctolib Connect | [Checks registration numbers, blurs photos, deletes messages after 30 days](https://connect.doctolib.com/fr/actualites/how-siilo-protects-your-data) | Ahead: number checked, photos blurred. We keep the advice in the record of the patient |
| Studies | Vula: [some did not dare to rely on it for quick advice](https://pmc.ncbi.nlm.nih.gov/articles/PMC9082220). Interpreters: [few trained ones, also children translate](https://spilplus.journals.ac.za/pub/article/view/214/549) | Why we say "call" in an emergency, and never take a child |

What we did not find on these pages: a check of the words before a question goes out without a name, a yes that is kept with the question, and the answer to "what did you do with the advice".

**Our score, own judgement, minimum 9:** asking and answering 9, yes of the patient 9, without the name 9 for what a rule can find, advice in the record 9, closing the door 9, look 9. **Below our minimum:** knowing that it is a doctor **7** (the number is not checked by machine), specialists who answer **2** (nobody is there yet), interpreter **7** (never tried on real phones, and no list of interpreters), more than two people in a call **5** (only an interpreter, only the voice).
