# Sprint 16: Proof, employers and inspectors

Started 27 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Employers: group booking, fit for work without the illness, one invoice (role 65) | **Done on our side. No employer and no worker has used it** |
| 2 | Better codes: suggest from the note, the doctor decides, teach by example (role 20) | **Done on our side. No doctor has used it, and no real list was loaded** |
| 3 | Proof pack for one claim, reasons and appeals, a page for the medical aid that closes (roles 15, 66) | **Done on our side. No medical aid has used it** |
| 4 | Inspector access: chosen records for a set time, a log nobody can change, findings (role 68) | **Done on our side. No inspector has used it** |
| 5 | Samples from outside: home collection, courier and cold box, outside laboratories (role 30) | **Done on our side. No collector, courier or laboratory has used it** |

**Finished when** an outside person sees only what was shared. **From others:** one medical aid willing to test the page.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Who lets an employer in | The owner or practice manager, after an agreement on paper, for at most 12 months | HQ: the patients belong to the centre, not to us |
| What does the employer see | Its own list, times, who came, papers with a yes, invoices. **Never that there is a file** | |
| Who decides about fitness | A doctor, with three words: fit, fit with limits, not fit until a day. **The program proposes nothing** | A list of limits for each job: that is medicine, and not ours |
| When does the employer see a paper | After the worker has read it and said yes, for this one paper. Each new paper needs a new yes | With the booking: then nobody has read it |
| What if there is no yes | "No paper", the same words as for somebody whom no doctor has seen yet | Tell the employer: that would press the worker |
| Who looked | Each person of the employer, once for each day, visible to the worker | Only the first time |
| A new paper | The old one is gone for the employer at once, also before the new yes | Show the old one: it may be wrong and dangerous |
| Words about an illness | The program refuses known words in the limits, the job and the name of a check. The doctor sees before signing what the employer will read | Only a reminder |
| Whose file is it | The desk looks at the ID, and types file number and birth date | Match by name: too easy to be wrong |
| Group times | Each person gets the next free time. A message has only day, time and place, no name of the employer | The employer types each time |
| Invoice | One in a month, each day with how many people. **Straight to the account of the centre, we take nothing** | Through us: against the fixed decision |
| A wrong invoice | Taken back with a credit note, from the same row of numbers | Change it: not allowed |
| Numbers for the employer | Only what stands in its papers already, so no small group can tell more | Averages of all workers: a small company could guess |
| Switch | `employers` | |

## Part 1 in short
**Centre:** employers with their agreement and prices, days for a group at the centre or at the company, who came, papers to sign, months to invoice, money still open.
**Employer, own sign-in with two steps:** my company, book, fit for work, invoices.
**Worker, website and app:** read the paper as the employer would, yes, stop, who looked. Also in "all my data". Without a phone: on paper at the desk.
**Papers to print:** fit for work with the registration number of the doctor, invoice, credit note.

**Database, only added:** `employers`, `employer_people`, `employer_doors` (which account may open which employer, no name), `employer_workers`, `employer_days`, `employer_seats`, `employer_invoices`, `fit_papers` and `fit_looks` (nobody can change a line), `fit_yeses`. **API v1, added:** `/me/work`. **Demo:** `demo:centre <phone> <name> --employers=<phone at the employer> --letters=<phone of a patient>`

**Limits:** a day for a group does not stand in the diary: the centre keeps the doctor free there. Invoices to employers do not stand in the sums of Finance, and Finance says so with the amounts. Only whole payments, no part. No plan which worker has to come again, only a list of what ends soon. No forms for health checks. The employer can guess: somebody came, and there is no paper. Not in the care app.

**Found by looking at the pictures, and repaired:** the invoice for September also held visits of August and did not say so. Now each day stands on its own line.

**Not proven:** no employer, no worker and no occupational health doctor has used it. No agreement has been written.

## The law and the rules, for part 1
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Medical tests of workers are forbidden, unless a law asks for them or the job justifies them | [Employment Equity Act, section 7](https://api.acts.co.za/employment-equity-act-1998/7__medical_testing.php) | The agreement has to say why. **The program does not check it** |
| An HIV test needs the Labour Court | [The same section](https://shop.acts.co.za/employment-equity-act-1998/7__medical_testing.php) | Such a name for a check is refused |
| An employer may hear of a limit, not of the diagnosis. A diagnosis only sometimes, and with consent | [Notes about findings at work](https://www.acts.co.za/occupational-health-/r280_work-related_findings) | There is no place for a diagnosis at all |
| A worker unfit through some work may return only after an occupational doctor has cleared it | [The same notes](https://www.acts.co.za/occupational-health-/r280_work-related_findings) | **To ask: must the employer be told, also without a yes?** |
| The patient decides if the illness stands on a certificate. Registration number needed | [HPCSA on rule 16](https://www.hpcsa-blogs.co.za/?p=6667) | The number stands there, the illness never |
| Sick note after more than two days, or twice in eight weeks | [Basic Conditions of Employment Act, section 23](https://webiis08.mondaq.com/southafrica/employee-rights-labour-relations/1702092/sick-notes-in-south-african-workplaces-clear-rules-fair-processes), as a law firm explains it | **Our paper is no sick note.** It speaks about work, not about days missed |
| Health information is confidential, consent in writing | [National Health Act, section 14](https://source.acts.co.za/national-health-act-2003/14__confidentiality.php) | One yes for one paper. **To ask: is a tap enough? Is a yes free, when the job hangs on it?** |

## Leaders, part 1
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Bookem](https://bookem.com/professions-occupational-health), South Africa | Groups, forms, certificates of fitness signed by a doctor, billing | **Ahead: forms for checks, real use.** Its page does not say that a worker reads first |
| [Altron HealthTech](https://healthtech.altron.com/occupational-health-and-workforce-wellbeing-solutions), South Africa | Checks, certificates, reports for the law, in many countries | **Far ahead: size, reports for the law** |
| [Cority](https://www.cority.com/ehsq-software/occupational-health/scheduling/), world | Clinic, repeated checks and cases of workers in one platform | **Far ahead: who has to come again, and why** |
| [Occupational health at UCL](https://www.ucl.ac.uk/human-resources/employees/workplace-health/occupational-health-services/services-external-clients/external-employees), United Kingdom | The worker can see the report first, and it needs consent | The same idea, by people. **Ours shows it to every worker, and who looked** |

**Our score, own judgement, minimum 9:** the employer never learns why 9, the worker reads first and can stop 9, a group gets times in one tap 9, one invoice without names 9, look 9. **Below our minimum:** plan of repeated checks **0**, forms for checks **0**, group days in the diary **2**, used by an employer **0**.

## What we need from others, for part 1
**A lawyer for health and labour law:** the agreement, a yes when the job hangs on it, and what to do when somebody unfit says no and others are in danger. **An occupational health doctor, two hours:** the page of the doctor and the paper. **The owner:** is there an employer near the pilot with 20 to 100 workers? **The accountant:** how these invoices come into the books.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Where do codes come from | **Only from the list that the centre loaded itself.** No code stands in our program | Our own list: needs a licence |
| How is a code found | Our own comparing of words, inside our program. Afrikaans words only when the list has them too | An AI service: not before the owner decides where it may read health data |
| What is compared | What the doctor signed as "what I think", of that day | The whole note: more words, more mistakes |
| What does a proposal show | The words of the note that fit, and what the code says **and the note does not** | A score: a number looks surer than it is |
| Several fit the same | "Which one? Your note does not say: left, right" | Show the first: that is guessing |
| "No fever" | A code with fever is not shown | |
| "Maybe", "suspected", "?" | A warning: take only a code for what you know | |
| Age, sex and day | Left out only when the list says so in a form that we can read for sure. How many were left out stands there | Our own rules: that is medicine |
| Order | By how well the words fit, then by the code. **Never by money. The program does not even read the price here** | |
| Who takes it | The doctor who treated, with one tap for each code, and then confirms. **Nothing is taken before** | |
| What came before | What this doctor chose for nearly the same words | What colleagues chose: a mistake would spread |
| Examples | Made up, signed by a doctor, with a reason, seen by all doctors here | A real note: never |
| Who sees numbers | A doctor only the own ones. The owner and the practice manager everything, **names only the owner** | A ranking: it would push doctors |
| Switch | `code-hints` | |

## Part 2 in short
**Doctor, in the claim:** proposals with their words, what is missing in the note, take or no with a reason, own choices of before, examples.
**When it came back:** the desk ticks "it is about the code". The doctor says why the code changes: more exact, another illness, order, cause missing, the medical aid wants it so.
**Help with codes, new page:** taken, changed later, asked, sent back, week by week, by reason, by doctor for the owner, examples.
**The check before sending** now also warns when the list says: other sex, other age, not valid on that day. A person looks, nothing is blocked.

**Database, only added:** `code_choices` and `code_returns` (nobody can change a line), `code_examples`. The words are locked with the key of the centre. Of a closed note, no word is kept. **Demo:** `demo:centre <phone> <name> --claims=<phone of the claims desk> --codes`

**Speed:** 26 to 42 milliseconds in a made-up list with 40 000 lines. The first try needed 35 seconds. That was found by measuring, and repaired.

**Limits:** it knows no other word for the same thing: "heart attack" does not find a line that says it in Latin. It does not repair typing mistakes. It knows only a few words for "no" and "maybe". The column for age in the official list is free text, so we do not read it. A list loaded before this part has to be loaded again, for sex and days. Website only, not in the care app.

**Not proven:** no doctor has used it. **We do not know how often the proposal is right with a real list and real notes.** Needed: 100 made-up notes with codes of a coding person, and one afternoon.

## The law and the rules, for part 2
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| A bill to a medical aid needs the code of the illness | [Medical Schemes Act, regulation 5](https://www.acts.co.za/medical-/r1262_5__accounts_by_suppliers_of_services.php) | Since sprint 14. Now it is easier to find |
| The Department of Health publishes the list and the coding rules for South Africa | [Department of Health](https://www.health.gov.za/?p=7673), [layout of the list](https://ndohwebsite.azurewebsites.net/wp-content/uploads/2021/02/ICD-10_Master_Industry_Table.pdf) | The centre loads it. We read: may be used, may stand first, sex, first and last day. **ICD-10 itself belongs to the WHO. To ask: may we deliver the list ourselves?** |
| Further codes are checked too: valid day, exact enough, right order | [Circular 06 of 2014](https://samedical.org/private-health/ndoh) | The same checks. For the order only: may it stand first |
| The council of doctors has a booklet about ethical billing, with a part about codes | [HPCSA booklet 19, June 2024](https://hpcsa.co.za/Content/upload/professional_practice/ethics/Booklet_19_Guidelines_on_matters_relating_to_ethical_billing_prcatices_June_2024.pdf) | **We could not read its text here. A person has to read it before a pilot** |
| Treating too much is a matter for the council, but the word is not clearly defined | [South African Medical Journal](https://ajol.info/index.php/samj/article/view/120223) | No code is pushed because it pays more |

## Leaders, part 2
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Heidi](https://briefglance.com/articles/ai-lifeline-heidi-tackles-sas-doctor-shortage-with-grassroots-tech), in South Africa | Writes the note from speech and proposes ICD-10 codes | **Far ahead: understands language, thousands of users** |
| [GoodX](https://goodx.co.za/blog/best-medical-manager-billing-software-south-africa-for-2026/page/3/), South Africa | Codes linked to notes go into the bill | **Ahead: real use.** Its page does not say why a code is proposed |
| [Microsoft Dragon Copilot](https://techcommunity.microsoft.com/blog/healthcareandlifesciencesblog/dragon-copilot-brings-ai-into-revenue-cycle-workflows/4499454), world | Codes with their evidence, and what would make them more exact | **Far ahead: understands meaning.** The same idea of showing why |
| Solventum 360 Encompass, world | Finds in hospitals what is missing in the notes | **Far ahead: hospitals** |
| [A trial of a coding tool in Scandinavia](https://arxiv.org/html/2410.23725v1) | A trained model, right in about two of three codes | A warning for all of us: a person has to decide |

**Our score, own judgement, minimum 9:** shows why 9, says what the note is missing 9, never pushes money 9, learns from what came back 9, no outside service 9, look 9. **Below our minimum:** understands other words for the same thing **2**, typing mistakes **0**, proven with real notes **0**.

## What we need from others, for part 2
**A person who works with codes, one afternoon:** 100 made-up notes with the right codes, and the official list in our upload. **A doctor, one hour:** is the help quick enough between two patients? **A lawyer:** the list of the Department of Health inside our program, and booklet 19.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Which papers | Only what the medical aid asked for: the claim, the bill, a short report, one test result, one prescription | The whole file or the note: never |
| What is a paper | A copy of that moment. It does not change when the file changes | A link into the file: then more could be seen later |
| Who releases | The desk: claim and bill. **The person who treated: everything about health, one by one** | |
| Does the patient have to say yes | **Yes, for each question, after reading the paper.** The law may allow it without, see below | Without a yes: possible by the rules, but only after a lawyer says so |
| The patient says no | Health papers stay, and an open page closes at once | |
| Very private words | HIV, the mind, abuse and the like need an extra tick of the doctor | |
| The page for the medical aid | One claim, one named person, 7, 14 or 30 days. **Link by email, code by phone.** Half an hour, then the code again | An account for each medical aid: later, with an agreement |
| Wrong codes | After 5 the page closes for good | |
| Who looked | Every opening, every paper and every wrong code. Desk and patient see it, nobody can change it | |
| Questions back | On the same page, answered by the desk | |
| The letter that asks again | **Only sentences that this claim proves**, with its days and numbers. Everything else is listed with the reason why not | An AI writes it: it can say things that are not true |
| Who signs | A person who works with claims, after reading exactly this text | |
| Money won back | Two numbers: what they said, and what somebody has seen in the account | One number: it would look better than it is |
| Second no | A letter to the council of the country, once | |
| While a letter is on its way | Nobody asks the patient for the rest | |
| Switch | `proof-pack` | |

## Part 3 in short
**Desk:** what is asked, until when, what is missing, give by hand or by the page, letters, results. **Person who treated:** release or say why not. **Patient, website and app:** read, yes, no, stop, who looked. **Medical aid:** the page `/scheme`.
**New page "Papers and letters":** what waits, given in time by week, letters won by medical aid and by reason, more money, questions.

**Database, only added:** `claim_asks`, `claim_papers`, `claim_appeals`, `claim_doors`, `claim_door_links` (no name in it), `claim_looks` (nobody can change a line), `claim_questions`. **API v1, added:** `proof` and `decide` in `/me/money`, and `/me/money/{link}/{bill}/papers`. **Demo:** `demo:centre <phone> <name> --claims=<phone> --link --answers --money=<phone of a patient> --proof`

**Found by our tests and by looking, and repaired:** the message to the patient was sent after the centre was closed in the program, and failed. The letter said "looked at the codes again", and that was not proven. Now it says only on which day they were confirmed.

**Limits:** no photo or scan can be added, for example a letter of another doctor. No picture of an X-ray. Only one question at a time for each claim. The program does not send the email with the link: the desk copies it. Somebody can take a photo of the screen. The words of a paper are not checked by the program beyond a list. Not in the care app.

**Not proven:** no medical aid, no desk and no patient has used it. No letter was sent.

## The law and the rules, for part 3
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| The medical aid has 30 days to say what is wrong and why. Then 60 days to correct it. If it is late, it has to prove its view | [Medical Schemes Act, regulation 6](https://www.acts.co.za/medical-/r1262_6__manner_of_payment_of_benefits.php), [HPCSA](https://www.hpcsa-blogs.co.za/?p=2770) | A sentence in the letter, only when the days fit, and never ticked in advance. **Regulation 6 is about claims that are wrong. The appeal board has not used it when a claim was not called wrong** ([FAnews](https://www.fanews.co.za/article/healthcare/6/medical-schemes/1078/appeal-board-ruling-clarifies-application-of-section-59-2-of-the-medical-schemes-act/21540)). **To ask: when may we write it?** |
| A medical aid may see records about treatment, within other laws. What it sees is confidential | [Regulation 15J](https://www.acts.co.za/medical/r1262_15j__general_provisions.php) | We give the smallest paper |
| The council of doctors said in 2019 that this needs no consent of the patient first | [Mondaq about the HPCSA guide](https://www.mondaq.com/Article/823744) | **We ask all the same.** To ask: what must a doctor do when the patient says no? |
| Only as much as needed, and better with consent | [Medical Protection Society](https://www.medicalprotection.org/southafrica/hub/record-keeping/sa-confidentiality-general-principles) | The same |
| New rules since March 2026 for medical aids about health information: a duty to keep it secret, and safe keeping | [Government Gazette 54268](https://www.gov.za/sites/default/files/gcis_document/202603/54268gon7198.pdf) | The page says so to the reader |
| First ask the medical aid, then the Council for Medical Schemes. The medical aid has 30 days there | [Bonitas about the steps](https://www.bonitas.co.za/?p=1178) | Two steps in this order. **To ask: may the centre complain, or only the member?** |

## Leaders, part 3
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Waystar](https://www.waystar.com/powerful-ai-examining-results-of-waystar-altitudecreate-in-rcm/), United States | AI writes appeal letters, many at once. It says: 100 packs in 2 hours instead of 38 | **Far ahead: many letters at once, sends by itself, real results** |
| [Undeny](https://www.capterra.co.za/software/1110434/Undeny) | AI drafts letters for each payer and follows the money | **Ahead: knows the payers.** No rating by users stands on that page yet |
| Discovery and other medical aids, South Africa | Own forms for a [dispute](https://discovery.co.za/wcm/discoverycoza/assets/medical-aid/application-forms/2025/disputes-investigation-form.pdf) | The way today: each one has its own form |

**Our score, own judgement, minimum 9:** only what was asked for 9, two people say yes before health papers leave 9, the patient sees who looked 9, the letter says only what is proven 9, look 9. **Below our minimum:** scans and pictures **0**, many letters at once **0**, used by a medical aid **0**.

## What we need from others, for part 3
**One medical aid:** a person who tries the page with made-up claims. **A lawyer for health law:** the three questions above. **A person who works with claims, one hour:** five real letters with the names covered. **The owner:** nothing.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Who lets an inspector in | Owner or practice manager, after seeing the card. Written down: who checked, when, and if the office was called | An account for each inspector: later, with an agreement of the office |
| What is shown | **Only chosen lists, for a chosen time.** Never "everything" | |
| Which lists | Licences, book for controlled medicines, machines, incidents, infections, rounds, quality of the laboratory, training | Policies: sprint 17 |
| Patients in the lists | **No names.** The medicine book has file numbers | |
| Files of patients | One by one, chosen parts, one question. Names and long numbers are taken out. **Somebody who may read notes reads exactly this text, then releases it** | |
| Notes with an extra lock | Not shown, and the inspector is told how many are missing | Hide them silently: that would mislead an inspector |
| Very private words | An extra tick that they are needed | |
| The page | One named person, at most 31 days. **Link by email, code by voice.** One hour, then the code again. After 5 wrong codes it closes | |
| Stop | At once. **The page says that this does not end the inspection, and not to refuse without a lawyer** | |
| Findings | Written by the inspector on the page, or typed from a letter. **The words are never changed** | |
| Repair | Last day, one person, what was done, and somebody else looks at it. Only when nobody else is in charge may the same person | |
| A later day | Not when the inspector has set it | |
| What the patient sees | Which office could read which parts, why, and when it was read. Later, only when the office asks so in writing | Never tell: we do not think that this is right |
| HQ | Sees nothing of it | |
| Switch | `inspectors` | |

## Part 4 in short
**Owner and manager:** let in, choose, open and close the page, answer questions, share out repairs, the answer on paper. **Doctor:** reads and releases a file. **Quality lead:** sees all, changes nothing. **Everybody else:** only the own repairs. **Inspector:** the page `/inspector`. **Patient, website and app:** "Inspectors" under Other systems.
**Page "Inspections", under Safety:** visits, to repair, late, repaired in time, found and repaired by month, by subject.

**Database, only added:** `inspections`, `inspection_links` (no name in it), `inspection_files`, `inspection_looks` and `inspection_lines` (nobody can change a line), `inspection_asks`, `inspection_findings`. **API v1, added:** `inspectors` in `/me/systems`. **Demo:** `demo:centre <phone> <name> --letters=<phone of a patient> --shelf --inspectors`

**Found by our tests and by looking, and repaired:** the birth date is stored encrypted, so the search by birth date found nobody. An owner with only a receptionist beside could never close a repair. "What this office mostly asks for" was a claim that we cannot prove; now it says "what can fit".

**Limits:** the program cannot know if a card is real. It takes out names that it knows, but a story can still tell who somebody is. Public holidays are not in the working days. No photos as proof of a repair. No list of policies. The book for X-ray has its own page and is not among the lists. The desk copies the link into an email by hand. A photo of the screen is always possible. The big number "Other systems: 0" does not count inspectors, they stand below it. Not in the care app.

**Not proven:** no inspector, no office and no centre has used it. We do not know if an office may or wants to use such a page.

## The law and the rules, for part 4
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Inspectors of health standards may come at any reasonable time, ask people, and ask for documents and health records | [National Health Act, section 82](https://www.acts.co.za/national_health/82__inspections) | The page helps. It takes nothing away from these rights, and says so |
| Privacy counts there too | [Section 86A](https://www.acts.co.za/national_health/86a__constitutional_right_to_p) | Smallest part, without names |
| The first findings come within 20 working days, and the centre has 20 working days to answer | [Regulation 14](https://www.acts.co.za/national-health/n1365_14__inspection_process) | The last day is counted from the day that the findings came |
| When a centre says no, the office has to ask a court | [Regulation 17](https://www.acts.co.za/national-health/n1365_17__entry__inspection_an) | "Do not refuse without a lawyer" |
| Inspectors for medicines may go in where medicines are handled, and take books with them | [Medicines Act, section 28](https://www.acts.co.za/medicines-/28__powers_of_inspectors) | List: book for controlled medicines |
| Inspectors for safety at work have a certificate, and one may ask to see it | [Lawyers about the OHS Act](https://www.cliffedekkerhofmeyr.com/news/publications/2025/Practice/Employment-Law/employment-law-alert-24-march-2025-how-inspectors-should-conduct-inspections-under-the-ohsa?geo=KE) | Card first, for every office |
| The Information Regulator can check how personal data is kept | [Information Regulator](https://inforegulator.org.za/knowledge-base-archive/page/4) | An office of its own in the list |

**To ask a lawyer:** may a centre take names out when the office asks for health records? Must or may the patient be told, and when? Is our wait "until the end" right?

## Leaders, part 4
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [MediaLab InspectionProof](https://www.getapp.za.com/software/2077022/inspectionproof), laboratories | Lists with proof for each point, tasks, view-only access for inspectors | **Ahead: checklists with proof for each point, and years of real inspections** |
| [RLDatix](https://www.rldatix.com/en-uki/solution/audits-and-standards/), world | Audits, findings and plans for large hospitals | **Far ahead: over 10,000 organisations, own standards inside** |
| [MEG](https://www.capterra.co.za/software/216881/meg), hospitals | Audits on a phone, plans for repair | **Ahead: own checks before the inspector comes** |

**Their gap, as far as their pages show:** they are separate programs beside the patient file. We found nothing about a patient who sees that an inspector has read the file.

**Our score, own judgement, minimum 9:** only chosen records 9, card first 9, a file only after somebody has read it 9, log 9, findings until closed 9, look 9. **Below our minimum:** checklists of the office with proof **0** (sprint 17), photos as proof **0**, used by an inspector **0**.

## What we need from others, for part 4
**A person who has been through a real inspection, two hours:** the last report with names covered. **A lawyer for health law:** the three questions above. **The offices:** may an inspector use such a page? **The owner:** nothing.

## Choices in part 5
Orders, labels at the side of the patient, bags, refused and lost tubes came with sprint 10, results with sprint 11. This part adds the way outside.

| Question | Chosen | Also possible |
|---|---|---|
| Who plans a visit | Also reception. It sees an address and how many tubes, **never which tests** | Only the care team |
| How long is the promised time | At most 5 hours (our choice) | "Some time that day": then a patient waits all day |
| What the patient gets | A message with day and time, and one with the **name of who comes**. No word about samples. Page and app show it, and "Another time, please" | A map with the car: later |
| Who is it, and which tube | As in the centre: name and birth date asked, label read at the side of the patient | |
| When is a visit done | Only at the door, and only when a tube was taken. Something missing needs a reason | One tap |
| Who may take blood | The page says when no registration is written down for the person. **It does not block** | Block: then a missing paper stops care, and we cannot check a register |
| Courier | A second code on the **outside** of the bag, without an account. No patient, no test | The code of the laboratory: it shows names |
| Changing hands | Two names, the time, and how warm it is, or why nobody measured | A signature |
| How warm may it be | **Only what the centre copied from the handbook of its laboratory.** Without it: "no limits written down" | Our own numbers: wrong for some test |
| Too warm or too cold | Stands on top until a person has asked the laboratory. **No tube is refused by the program** | Refuse by itself |
| Results of another laboratory | Typed from the paper with number, day and who signed, then compared and released by a second person. The same way as in the own laboratory | Read the PDF by a computer: later, and a person still compares |
| Only on paper | One tap with words, by somebody who orders tests. Then it does not count as missing | |
| Numbers by person | How many visits and in time, to share the work. **Refused tubes stand by reason, never by person** (as since sprint 10) | By person: then mistakes are hidden |
| Switch | `outside-samples`. A visit that has begun and a bag on the way can still be finished without it | |

## Part 5 in short
**Page "Samples from outside", under Tests:** visits, bags with who has them and how warm, results that are missing, laboratories side by side, visits by month, limits. **Reception:** "Home samples" in the menu. **Bag:** from hand to hand, label for the outside. **`/carry`:** the page for a courier. **`/lab`:** first asks how warm the box is. **Care app:** visits of today, the way on a map, call, at the door, take, how warm, two codes. **Patient, website and app:** who comes and when.

**Database, only added:** `lab_pickups`, and `lab_pickup_lines`, `lab_hands`, `lab_papers` (nobody can change a line in these three), `lab_limits`, `lab_carry_links` (no name in it); columns on `lab_bags` and `lab_works`. **API v1, added:** `/centres/{centre}/collect`, `degrees`, `no_temp` and `carry` for a bag, `visits` in `/me/treatment`. **Messages, added:** pickup_planned, pickup_way. **Demo:** `demo:centre <phone> <name> --tests=<phone of a collector> --outside=<phone of a patient>`

**Found by looking at the pictures, and repaired:** the page of the patient said "All done for today" on the day when somebody comes. The courier was asked again for what he had just said.

**Limits:** a person reads the thermometer, no sensor is connected, so nobody knows how warm it was in between. No plan of the best way between visits. Taking samples needs internet. No connection to a laboratory: **results are typed, not loaded.** No photo of the paper: the second person needs it in the hand. No price for a visit. The patient cannot book a visit, only ask for another time. The UN 3373 mark and the right box are not ours. In its account the patient finds the visit under "My treatment", not on the first page.

**Not proven:** no collector, courier, patient or laboratory has used it. No label was printed and scanned.

## The law and the rules, for part 5
Read on 27 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Blood from a vein: a person registered under the Health Professions Act or the Nursing Act. Consent in writing. It stands in a regulation about blood, tissue and gametes. **To ask: does it count for normal tests too?** | [Regulation R180 of 2012](https://www.gov.za/sites/default/files/gcis_document/201409/35099rg9699gon180.pdf). There is an own one for [blood for testing](https://www.gov.za/documents/national-health-act-regulations-withdrawal-blood-living-persons-testing), **which we could not read here** | A warning when no registration is written down. The yes for an outside laboratory is a tick and a name |
| Most samples of patients travel as UN 3373, in three layers of packing | [Edinburgh, on category B](https://www.ed.ac.uk/files/atoms/files/packaging-labelling-reqs-catb-infectious-substance.pdf), [WOAH for Africa](https://rr-africa.woah.org/app/uploads/2015/09/1-01-02_transport_.pdf) | The label says: ask your laboratory. We print no such mark |
| In South Africa the National Road Traffic Act counts, and no public transport, says one university | [University of Cape Town](https://uct.ac.za/sites/default/files/media/documents/uct_ac_za/39/uct-transport-sop-template-2025.docx) | **To ask: what must a centre do that drives with ten tubes?** |
| A laboratory looks again and again if the transport is good enough, and tells who carries it when it was not | [Accreditation body of Switzerland, on ISO 15189](https://www.sas.admin.ch/dam/sas/de/dokumente/Wie%20wird%20meine%20Stelle%20akkreditiert/Gesetzliche%20Grundlagen/ea15189_kap7.pdf.download.pdf/EA%20LC%20TTT%20ISO%2015189%20-%20Chapter%207.pdf) | Laboratories side by side. **We do not say that this fits ISO 15189 or SANAS** |
| POPIA: health information is a special kind | Read for sprint 10 | No name and no test on the outside, for the courier, or in a message |

## Leaders, part 5
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Lab Logistics](https://apps.apple.com/app/id6746055156), couriers of laboratories | Best way, scans of tubes and bags, temperature, who had it | **Far ahead: routes, many bags in one, airports** |
| [Smart4Diagnostics](https://apps.apple.com/us/app/s4dx-courier/id1583035873), Germany | A sensor travels with the tubes, and an app for who takes them | **Far ahead: measures all the time.** We only know the moments when somebody looked |
| [Onfleet](https://onfleet.com/medical-delivery), world | A map with all drivers, warnings before it is late | **Ahead: live map and arrival times** |
| [Metropolis](https://metropolisindia.com/home-visit-blood-test-at-home), India and Africa | The patient books a visit at home, results on the phone | **Ahead: booking by the patient, thousands of visits** |
| [Ampath](https://www2.ampath.co.za/medical-practitioners/support), South Africa | Results by app and WhatsApp | **Ahead: results come by themselves** |

**Their gap, as far as their pages show:** each covers one part of the way: the courier, or the home visit, or the result. **Ours joins order, home, bag, paper and doctor in one line.**

**Our score, own judgement, minimum 9:** the right person and tube at home 9, courier without names 9, warm bag with a person who decides 9, two people for a result 9, message without a hint 9, look 9. **Below our minimum:** results loaded by themselves **0**, sensor **0**, best way **0**, booked by the patient **2**, used by a laboratory **0**.

## What we need from others, for part 5
**One laboratory of the pilot:** its handbook with temperatures, one hour, and later a test link for results. **A courier and a collector, half a day:** ten made-up bags. **A lawyer:** the three questions above (who, consent, transport). **The owner:** nothing.
