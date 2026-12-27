# Sprint 16: Proof, employers and inspectors

Started 27 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Employers: group booking, fit for work without the illness, one invoice (role 65) | **Done on our side. No employer and no worker has used it** |
| 2 | Better codes: suggest from the note, the doctor decides, teach by example (role 20) | Next |
| 3 | Proof pack for one claim, reasons and appeals, a page for the medical aid that closes (roles 15, 66) | |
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
