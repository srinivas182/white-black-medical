# Sprint 14: Results and first claims

Started 27 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Results in plain words: a doctor shows a result, with an own voice, and the patient can ask (role 51) | **Done on our side. No doctor and no patient has used it** |
| 2 | Order tests from the note, result in the story, follow-up task (roles 20, 22) | **Done on our side. No doctor has used it** |
| 3 | Prepare claims: benefit check, codes, check before sending (role 15) | **Done on our side. Nobody who works with claims has used it, and nothing is sent yet** |
| 4 | Link to the claims switch, test side (role 1) | **Done on our side, with our own test switch. No real service is connected** |
| 5 | Radiologist: licensed viewer, compare, speak the report (role 34) | **Done on our side. No radiologist has used it, and no real viewer is connected** |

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

---

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Who gets a result that cannot wait | **One person, by name.** First who ordered it, then the stand-in, then the list of the centre, then the doctors from A to Z | A message to everybody: then nobody feels responsible |
| How long has this person | 15 minutes, at most 8 times. Our own choice | A doctor decides, in one file |
| Does the laboratory still call | **Yes.** The program does not replace the call | Only messages |
| Ordering in the note | Three buttons under the text: tests, a picture, do not forget. Counts at once, and becomes a line in "What we do" | Only when the note is signed: then a sample waits for a signature |
| Which tests come first | The ones that this doctor ordered most in the last 180 days, 6 at most | Ready sets. Later |
| Where results stand | In the story, by day, with values in words, and "not read yet", "cannot wait", "patient not told" | A page of its own only |
| What is a follow-up | One sentence, one day, one person. Done, another day with a reason, or give it away | A big system for tasks |
| Where do they come from | By hand from the note. By itself from "test again", "come and see us" and "we call you", and from orders to an outside laboratory | Everything by hand |
| When do they end | By a tap, or by itself when the test was ordered again | |
| Who sees late ones | The person. After 3 days every doctor | |
| Messages | One in the morning, only for what is due that day | One for each |
| Switch | `follow-ups` | |

## Part 2 in short
**Story:** results and pictures stand in it, with what is new and what waits next to it. **Note:** order without leaving it, on the website and in the care app.
**Follow-up, new page and new screen in the care app:** results that cannot wait with the name of who has them, late, today, later, given to others, tests without a result, what was done in 8 weeks.
**When a result cannot wait:** the centre chooses who is asked, and in which order. Each hand stands in the history of the result.
**Hand over:** who goes on holiday gives the follow-ups away in one step, as with visits.

**Database, only added:** `follow_ups`, `follow_lines` and `result_hands` (nobody can change a line), `result_duties`, `lab_works.holder_id` and `holder_at`. **API v1, added:** `/centres/{centre}/follow-ups`, orders for tests and pictures, `tests/results/{work}/seen`, `orders` in the story, `follow` on the first page. **Commands:** `results:watch` passes results on, `follow:morning` at 07:10. **Demo:** `demo:centre <phone> <name> --follow=<phone of a patient>`

**Limits:** only results of the own laboratory. Outside laboratories: a follow-up looks for the paper. No ready sets of tests. The words of an X-ray come with part 5. The care app does not show who had an urgent result, and careful tests are read on the website.

**Found and repaired:** with imaging switched on, the file of a patient stayed white, since sprint 13. A picture for one card was missing. Now a browser test opens this page with everything switched on.

**Not proven:** no doctor has used it. No real phone has received a message for an urgent result. Nobody has measured the time from release to "I have read it".

## The law and the rules, for part 2
| Rule | Where | What we did |
|---|---|---|
| The file says which investigations were ordered, their results, dates and times, and coming appointments | [HPCSA, Booklet 9](https://www.hpcsa-blogs.co.za/?p=5329) | Order in the note, result in the story, follow-up with a day. A lawyer has to check our reading |

## Leaders, part 2
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [GoodX](https://learning.goodx.co.za/mod/page/view.php?id=3302), South Africa | Orders and results with Ampath, Lancet, Pathcare and Vermaak | **Far ahead: real laboratories.** |
| [Altron HealthONE](https://healthtech.altron.com/healthone), South Africa | Results of the large laboratories in the file | **Ahead for the same reason** |
| Epic, USA | A flag on a result with a day, and a message for a critical result that somebody confirms | Same idea, much older, used by thousands of hospitals |

**What studies say:** in one, [about 7% of results that were not as usual](https://www.rmf.harvard.edu/-/media/Files/CRICO/PDFs/PSST/Issue-15_PSA_FINAL.pdf) had no sign that the patient was told. [A tool that reminds doctors](https://pmc.ncbi.nlm.nih.gov/articles/PMC10357715) led to more finished follow-ups. When [several people get the same alarm](https://psnet.ahrq.gov/node/61120/psn-pdf), each can think that another one acts.

**Our score, own judgement, minimum 9:** an urgent result has one name 9, ordering inside the note 9, results in the story 9, follow-up that comes and ends by itself 9, look 9. **Below our minimum:** link to outside laboratories **0**, ready sets of tests **0**, tried by doctors **0**.

## What we need from others, for part 2
**One doctor for one hour:** are 15 minutes right, who comes next, may an order stay when the note is thrown away? **Ampath, Lancet or Pathcare:** who gives test access for orders and results, and what does it cost? Two phones for a real message.

---

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Where do the codes come from | **The centre loads its own list** and writes why it may use it. We deliver none | Put the ICD-10 table into the program: needs a licence of WHO |
| Codes of services | The centre types them once for each service, from its own book | Deliver a tariff book: each has an owner |
| Who confirms the illness | **Only the person who treated.** When this person has left: another one who treats | The clerk |
| Does the program suggest a code | No. It finds what is typed, and shows what was used before | From the note, with sprint 16 |
| Does the patient agree | Asked once, with words to say, and can be changed at any time. Without a yes: no claim | Trust a paper from years ago |
| Asking the medical aid | By phone or on their website now, written down in five taps. **By itself with the link to the switch, part 4** | Wait for the link |
| What stops a claim | 17 things, each with who repairs it and the way there | One long error |
| What is only odd | 11 things. A person ticks that it was looked at | Block everything |
| How is it sent | **By hand:** print it or type it into the website of the medical aid, and write down the reference | Nothing until the link is there |
| Until when | 4 months from the day of the treatment, the careful reading. 60 days when it was sent back | The end of the fourth month |
| Older bills | Brought in with one tap, when they are not too late and the medical aid has paid nothing | By hand |
| Switch | `claims` | |

## Part 3 in short
**Claims:** what waits for a code, what to repair, what is ready, what is soon too late. What is missing most, new and finished for 8 weeks, and whom to ask before they come.
**One claim:** the doctor finds and confirms codes beside the own note. The clerk sees what is missing, asks the doctor, finishes, prints, sends by hand, opens it again when it comes back.
**Medical aid of a patient:** the answer of the medical aid, the yes of the patient, the main member.
**Settings:** practice numbers, codes of services, the own list of codes.

**Database, only added:** `claim_setups`, `claim_services`, `code_lists`, `claim_people`, `benefit_checks` and `claim_lines` (nobody can change a line), `claims`. The list of codes lies packed on the storage for papers, about 0.2 MB for each centre. **Demo:** `demo:centre <phone> <name> --claims=<phone of a clerk>`, with invented codes.

**Limits:** nothing is sent from the program. All codes count for all services of a bill. No medicines with their codes, no laboratory bills, no injuries at work or on the road, no plan for braces, no theatre. The doctor confirms on the website, not yet in the care app. The package "Medical aid claims" cannot be sold yet. No list of real codes was tried: the table of the Department of Health should fit, but our computer cannot reach it.

**Not proven:** no doctor and no clerk has used it. No medical aid has seen a claim of ours.

## The law and the rules, for part 3
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| What stands on an account: member, patient, scheme, member number, practice and registration numbers, codes, day, each service with its price | [Regulation 5 of the Medical Schemes Act](https://www.acts.co.za/medical-/r1262_5__accounts_by_suppliers_of_services.php) | All of it on the paper of the claim. Not yet: medicines, theatre, braces |
| Until when, 30 days for the medical aid to say what is wrong, 60 days to repair | [Regulation 6](https://www.acts.co.za/medical-/r1262_6__manner_of_payment_of_benefits.php) | The days stand on the claim |
| An injury needs a second code for its cause | [Government notice of 2019](https://www.gov.za/sites/default/files/gcis_document/201907/42561gen354.pdf) (for injuries at work) | Shown as "look at this" |
| The patient agrees before the illness goes to a medical aid | [An article that finds the rule unclear and advises to ask](https://www.mondaq.com/Article/823744) | Asked, written down, can be taken back |
| The South African list | [SAMA](https://samedical.org/cms_uploader/viewArticle/954): the Master Industry Table is the one that counts, and the Department of Health gives it on its website | The centre loads it itself. **We ask WHO before we deliver it** |

## Leaders, part 3
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Healthbridge](https://healthbridge.co.za/?p=14808), South Africa | Asks the medical aid while booking, shows missing referrals and wrong codes before sending, sends at once | **Far ahead: real links** |
| [GoodX](https://learning.goodx.co.za/mod/page/view.php?id=2103), South Africa | When a visit is booked, asks by itself if there is money left | **Far ahead for the same reason** |
| [CGM MEDEDI](https://cgm.com/zaf_en/data/downloads/benefit-check-and-quotation.html), South Africa | Answer in seconds from Discovery, Medscheme and MHG | **Ahead** |
| [athenahealth](https://www.athenahealth.com/resources/blog/9-proof-points-ai-in-healthcare), USA | Says that it has over 30,000 rules and that 99.3% of claims go through at the first try | **Far ahead: we have 28 checks** |

**Our score, own judgement, minimum 9:** what is missing, who repairs it and the way there 9, the doctor confirms beside the own note 9, the yes of the patient 9, nobody misses the last day 9, look 9. **Below our minimum:** asking the medical aid by itself **0**, sending **0**, rules of each medical aid **0**, tried by a clerk **0**.

## What we need from others, for part 3
**A person who works with claims, for two hours:** are the 28 checks right, what is missing? **The owner or a lawyer:** write to WHO about ICD-10 in a program that is sold. **A lawyer:** the words for the patient, children from 12, how the 4 months count. **The pilot centre:** its three main medical aids, and its own list of codes.

---

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Which service | **None yet.** One place in the program where any of them fits, with four steps: ask about a member, send, ask what became of it, test the keys | Build for one and hope for the contract |
| Whose contract | Each centre its own, under Settings. The money goes straight to the centre | One contract of HQ. **The owner has to ask the service what it wants** |
| How we test | A switch in our own program with invented answers. The last number of the membership decides which one | Wait for a test access |
| When does it ask by itself | When somebody books for the next 3 days or walks in, and each morning for the next 3 days. An answer counts for 7 days | At each visit: more costs, maybe |
| No answer | After 1, 5, 15, 60 and 240 minutes once more. Then a person decides | Try for ever |
| After a broken line | **First ask what became of it, then send.** Always the same key | Send again: the medical aid may count it twice |
| While it is on its way | Nobody can change it | Allow it |
| Refused | Opens again by itself, with the reason and 60 days | A list of errors |
| What HQ sees | Which links work, since when not, how many wait | Claims |
| Switch | `claims-link`, needs `claims` | |

## Part 4 in short
**Settings:** a card "Link to the medical aids" with a test of the keys. On the live system it is hidden until a service is chosen.
**Medical aid of a patient:** "Ask now", and the answer comes by itself. **Claim:** "Send it to the medical aid", then on its way, has it, refused or no answer. **Link:** what waits, answers per day, how long they take, the last ones.
**HQ, Claims links:** which centres are connected and which line gives no answer.

**Database, only added:** `link_jobs`, `link_calls` (nobody can change a line), `claim_links` (for HQ, nothing about people). **Commands:** `claims:carry` every 5 minutes, and with `--morning` at 06:20. **Demo:** `demo:centre <phone> <name> --claims=<phone of a clerk> --link`

**Limits:** one claim at a time. Groups, answers in plain words and last days: sprint 15. No cancelling of a claim at the medical aid. No list of the family from the medical aid. The care app has nothing of it.

**Not proven:** everything ran only against our own switch. A real one will ask for other data, in another form, and has rules that we do not know.

## Services for claims in South Africa
From public pages, 27 December 2026. We have spoken to nobody.

| Service | What the page says | What we would need |
|---|---|---|
| [MediKredit, HealthNet ST](https://www.medikredit.co.za/clients/practice-management-software-vendors/) | One XML description for questions about members, family lists, claims, cancelling and sending again. **A test system for makers of programs, day and night** | Pass [their test of our program](https://www.medikredit.co.za/products-and-services/healthcare-claims-switching/) |
| [Altron, SwitchOn](https://healthtech.altron.com/switchon) (was MediSwitch) | Checks a claim with the rules of the medical aid and answers in seconds | Ask them. They sell an own program for practices too |
| [Healthbridge](https://healthbridge.co.za/?p=31) | Moves more than R2 billion of claims a month | Ask them. Their page speaks to practices, not to makers of programs |

**Our advice:** write to MediKredit first. It is the only page that offers makers of programs a test system.

**The owner decides:** who writes to them, who signs, who pays for each claim or question, and if each centre or HQ has the contract.

## The law and the rules, for part 4
| Rule | Where | What we did |
|---|---|---|
| Who works with data for a centre needs an agreement and has to protect them | [An article about sections 20 and 21 of POPIA](https://werksmans.com/the-legal-and-ethical-processing-of-healthcare-information/page/78) | Written down as a step before going live. **No agreement exists** |
| New rules of March 2026 for medical aids and who works for them with health data | [An article about them](https://www.eversheds-sutherland.com/en/asia/insights/new-popia-regulations-processing-of-health-information) | **A lawyer has to say if they reach us** |

## Leaders, part 4
| Leader | What they do | Compared with us |
|---|---|---|
| Healthbridge, GoodX, CGM MEDEDI | Real links, for years. See part 3 | **Far ahead** |
| [Stedi](https://www.stedi.com/test-mode), USA | A free test side with invented answers of well-known medical aids | Same idea as our test switch, but theirs behaves like the real ones |

**Our score, own judgement, minimum 9:** nothing goes out twice 9, nobody waits without knowing 9, what we give away is little and shown 9, HQ sees the line and no people 9, look 9. **Below our minimum:** a real medical aid reached **0**, family list **0**, tried by a clerk **0**.

## What we need from others, for part 4
**The owner:** a letter to MediKredit, and to Altron and Healthbridge for their prices. **A lawyer:** the agreement with the service, and if the new rules of 2026 reach us. **The pilot centre:** which service does it use today?

---

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| A viewer of our own | **None, and none pretended.** Our pages show pictures only to look at. This stands on each picture, and there is no tool to measure and none for the light | Build one: that is a medical device of its own |
| Where are pictures read then | In a licensed viewer, at the screen of the archive or the machine, or on film. **The person says which, and it stands in the report** | Trust that people know it |
| A viewer of somebody else | A card in Settings. It opens in a window of its own, with its own sign-in, and gets the number of the order, never a name | Show it inside our page |
| Who writes a report | A radiologist. A doctor or midwife only about an ultrasound that this person made | A radiographer: the law is not ready, see below |
| Order of the list | Urgent first, then who waits longest. Too long: 24 hours, urgent 1 hour. **Our own numbers** | A computer that looks for illness and sorts: not ours to do |
| Two people at the same picture | One takes it. After 90 minutes without a step somebody else can | Both write |
| What a report has | What was seen, conclusion, what limits it, compared with what, can it wait, where it was read | Free text only |
| What the computer looks at | Only at the words: left or right as in the order, the same side above and below, and an older picture that nobody compared. **Never at the picture** | |
| Speaking | The drafts of sprint 9, with the test service only. Each line is ticked by a person. The report says that a computer wrote the first draft | A real service: the owner decides first where health data may go |
| A mistake | A new version with a reason. The old one stays readable under it. The doctor has to read it again, and the patient no longer sees the old words | Change it |
| Cannot wait | One doctor by name, then the next one after 15 minutes, the same order as for the laboratory. The radiologist sees who has it, and can call instead | A message to everybody |
| A letter from a doctor outside | A receptionist typed the order and cannot act on it. It goes to a doctor here, and the radiologist sees whom to call | |
| The patient | Sees nothing until a doctor shows it, in own words. The report itself only when the doctor ticks it. **The picture not at all** | At once |
| Pictures from before | Not on the list by themselves. One tap brings those of the last 30 days | All: a hospital would start with thousands |
| Read outside | Taken off the list, with the name of who reads it | |
| Switched off again | Lists and writing are closed. **Signed reports can be read, and what cannot wait still goes to a doctor** | |
| Switch | `image-reports`, needs `imaging` | |

## Part 5 in short
**Read pictures** (radiologist): what waits, what nobody has confirmed, hours until the report for each week.
**One picture:** now and before side by side, the old conclusion, the report to write or speak.
**The page of the picture** (doctor): the report, "I have read it", who had it, and what the patient sees.
**Follow-up**, on the website and in the care app: new reports, on top what cannot wait. **Story:** the conclusion stands with the picture.
**Patient**, website and app: X-rays and scans under My results. **Register of radiation:** it has the short word about what a picture showed now. That was missing since sprint 13.

**Database, only added:** `image_reports` and `image_hands` (the program can change and delete nothing), `image_letters`, some columns in `image_orders` and `note_helps`. **API v1, only added:** `GET me/pictures/{link}/{id}`, `POST imaging/orders/{id}/seen`, and `pictures` and `reports` in two answers. **Demo:** `demo:centre <phone> <name> --reading=<phone of a radiologist>`.

**Repaired on the way:**
- An urgent result of the laboratory that came out before follow-ups were switched on never got a name. Now it gets one within 5 minutes.
- In the story, "Open the picture" led to a page that does not exist, since part 2.
- A picture that loads just after a tap could swallow the answer to that tap ("Written down"). The step itself was always saved. Now pictures and sounds leave the answer alone, on all pages.

**Limits:** no real viewer and no archive. A test viewer opens a page that says so. No reports on the phone of the radiologist: the website works there. No questions of the patient about a picture, only a call. No voice of the doctor beside a picture. No list of all reports of a centre for its manager.

**Not proven:** no radiologist has read a page. Speech was only tried with the test service.

## Viewers and archives, for part 5
From public pages, 27 December 2026. We have spoken to nobody, and compared no prices.

| Product | What the page says | For us |
|---|---|---|
| [Sectra](https://www.auntminnieeurope.com/industry-news/article/15650498/sectra-signs-south-africa-pacs-deal) | Archive and viewer. Sold here through a distributor, used by groups in Pretoria | For large hospitals |
| [Intelerad](https://www.intelerad.com/en/press-releases/cape-town-practice-scp-radiology-adopts-intelerad-imaging-platform/) | Archive, viewer and lists. Chosen by a Cape Town group | For groups of radiologists |
| [medavis](https://www.medavis.com/wp-content/uploads/Success_Story_ZA_Polokwane_web.pdf) | Program for X-ray departments, in use in Polokwane | For departments |
| [BCX](https://www.bcx.co.za/solutions/cloud/teleradiology/) | Reading from far away as a service, South African company | **Ask first: a clinic without a radiologist needs this most** |
| [FlexView Diagnostic](https://www.silicon.co.uk/press-release/radical-imaging-announces-fda-clearance-for-flexview-diagnostic-its-saas-image-viewer-for-diagnostic-use) | A viewer in the browser, cleared in the USA for a diagnosis | Fits our link. **Not known if it may be sold here** |
| [OHIF](https://cdn.jsdelivr.net/npm/testohif@1.0.2/docs/v1/faq/general.md) | Free and open. Its own page says that it is not cleared, and that whoever uses it has to see to the rules | Not for a diagnosis without a licence of our own |

**The owner decides:** which one, whose contract (each centre or HQ), and where the pictures lie. Our advice: ask BCX and one maker of a browser viewer for a test access, and let the first hospital keep the archive that it has.

## The law and the rules, for part 5
| Rule | Where | What we did |
|---|---|---|
| Software can be a medical device. Something that only records or shows pictures for a diagnosis is class A, low risk, if no other rule puts it higher | [SAHPRA, how devices are sorted, rule 12](https://sahpra.org.za/wp-content/uploads/2022/01/SAHPGL-MD-04_v5-Guideline-for-Classification-of-MD-and-IVDs.pdf) | We show pictures only to look at, and say so. **A lawyer has to say if even that makes us the maker of a device** |
| Class A without measuring needs no licence for the company. **Measuring changes that** | [SAHPRA, medical devices](https://sahpra.org.za/medical-devices) | No tool to measure |
| Software that analyses pictures, or helps to decide with AI, needs a yes of SAHPRA before it is used | [SAHPRA, letter of 26 September 2025](https://www.sahpra.org.za/wp-content/uploads/2025/09/MD08-20252026_-SAHPRA-Communication-to-Industry-AI-Medical-devices_Acknowledgements.pdf) | Nothing of ours looks at a picture. **A lawyer has to look at the drafts from speech too** |
| Radiographers may one day interpret plain pictures and report on an ultrasound. We found only the draft of 2020 | [Draft of the rules for radiography](https://www.gov.za/sites/default/files/gcis_document/202008/43632gon907.pdf) | They cannot sign a report here. **To check with the HPCSA** |
| What a report should have: name, profession and number, a conclusion that answers the question, what limits it, versions after somebody has read it, AI words marked and checked by a person | [Royal College of Radiologists, 2025](https://www.rcr.ac.uk/media/wlsf4ufl/ppqi_reporting-standards-guidance.pdf), England | All built in. **It is not law here** |

## Leaders, part 5
From public pages. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Sectra, Intelerad | Archive, licensed viewer, old pictures found and laid out by themselves, speech, lists that sort themselves | **Far ahead at reading.** Ours joins the report to the file, the doctor and the patient |
| [Yale](https://medicine.yale.edu/radiology-biomedical-imaging/quality-safety/critical-result-guidelines/), a hospital in the USA | A centre of people, day and night, that brings a finding to a doctor within an hour | People are better than a program. Ours has no people, but a name at each moment |
| Speech | [A teaching hospital in South Africa](https://pmc.ncbi.nlm.nih.gov/articles/PMC4464850) found mistakes in one of four spoken reports, some of them serious | **We have no real speech service.** Ours marks a lost "no", a number and a wrong side |

**What goes wrong elsewhere:** [an inquiry in England](https://www.hssib.org.uk/patient-safety-investigations/failures-in-communication-or-follow-up-of-unexpected-significant-radiological-findings/investigation-report/) found large differences in how findings are passed on, and that often nobody confirms them. So we built that part first.

**Our score, own judgement, minimum 9:** a finding always has a name 9, corrections without a trick 9, wrong side and forgotten older picture 9, the way from the report to the patient 9, look 9. **Below our minimum:** a licensed viewer **0**, archive **1**, older pictures laid out by themselves **2** (one beside one), speech with a real service **0**, tried by a radiologist **0**.

## What we need from others, for part 5
**A radiologist for two hours.** **The owner:** a viewer and archive, see above. **A lawyer:** are we the maker of a device, and who may report on an ultrasound. **The pilot hospital:** which archive does it have, and who reads its pictures at night?

---

## Sprint 14 as a whole
All five parts are built.

**"An urgent result always reaches a named person": met in our program, for the laboratory and for pictures.** Tested: who asked, the stand-in, the people on duty, every other doctor, and at last who leads the centre. It works with days off, with an order that the desk typed, and with the switch turned off again. After 8 steps it stays with the last one, and stays red on the lists.
**Not proven outside:** no SMS or WhatsApp service is connected, so no real phone has rung. A centre where nobody has a phone number, or a server that stands still, is not covered by the program. The outside watch from sprint 13 has to be set up for that.

**The demo of the plan** (a blood test goes from order to patient in one flow) works, with invented people.
**Missing from outside:** test access to a claims service, a licensed viewer, and doctors, a radiologist and patients who try it.
