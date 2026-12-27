# Sprint 16: Proof, employers and inspectors

Started 27 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Employers: group booking, fit for work without the illness, one invoice (role 65) | **Done on our side. No employer and no worker has used it** |
| 2 | Better codes: suggest from the note, the doctor decides, teach by example (role 20) | **Done on our side. No doctor has used it, and no real list was loaded** |
| 3 | Proof pack for one claim, reasons and appeals, a page for the medical aid that closes (roles 15, 66) | Next |
| 4 | Inspector access: chosen records for a set time, a log nobody can change, findings (role 68) | |
| 5 | Samples from outside: home collection, courier and cold box, outside laboratories (role 30) | |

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
