# Sprint 2: Patients and approval of centres

Started 24 December 2026. Four parts, each its own pull request.

**Aim.** A centre joins, and its first patients are registered.

| Part | What | State |
|---|---|---|
| 1 | Family and consent per purpose with history, correct a person, phones signed in, download my data | **Done** |
| 2 | Register a patient at the centre, warning for doubles, check of ID and birth date | **Done** |
| 3 | Bill from a visit, cash and card recorded, receipt, discount with approval | Next |
| 4 | HQ: leads, approval of a centre, set-up checklist; invitations end after 7 days | |

**Finished when** no patient can be made twice without a warning.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Consent | One question per purpose, yes and no equally big, nothing chosen beforehand | One big "I agree": quick, but the law asks for a clear purpose |
| History | Every answer is a new line that nobody can change | A tick that is overwritten: no proof |
| New wording | The question opens again, and the old yes no longer counts | Keep the old yes: unclear what the person agreed to |
| Child turns 18 | Answers of the parent open again | Keep them: the adult never agreed |
| Another adult | The account holder confirms that they asked this person | Own phone sign-in for each adult: comes with sharing in sprint 6 |
| Treatment | Not asked here. Care and records rest on other rules, a lawyer confirms | Ask consent for everything: then a "no" would stop needed care |

## Part 1
**For people:** four questions per person with yes and no; the answers start at "not answered", which counts as no; correct a name or birth date; see what happened; see and end phones; sign out everywhere else; download everything as a page to read or a file for a computer. On the website and in the patient app. The download is on the website only, until we can test files on a real phone.

**Database:** new tables consents and account_events. The app can add lines and never change or delete them. One new column, `accounts.session_round`.

**API v1, added:** correct a person, privacy, answers, end a phone, sign out everywhere else.

**Rule for developers:** ask `ConsentBook::allows($person, 'news')` before data is used for one of these purposes. A new table with data of a person is added to `MyData` in the same sprint.

**Safety:** a download needs a sign-in of the last 15 minutes and works five times a day.

## Leaders, part 1
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Gap we use |
|---|---|---|
| athenahealth (US) | [Family access for a parent or caregiver](https://help.athenahealth.com/Ohelp/Content/Features/aCom_Patient_Portal_A.htm) | Set up by the practice; with us the family does it alone |
| Oracle Health (US) | [The provider's office connects children to a parent](https://docs.oracle.com/en/industries/health/health-patient-portal/hppug/identity-confidentiality.html) | Same: the office is needed |
| GoodX, Healthbridge (SA) | We found no public page about consent per purpose | Yes or no per purpose, with history, in plain words |

**Our score, own judgement, minimum 9:** consent and history 9 (a lawyer has not checked the words), look 9, phone first 9 on the website and 8 for the app (no real phone yet), easy to use **7 until tested**.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Same ID number | Always stopped, the file opens | A warning only: then doubles still get in |
| Looks the same | Shown with the reason. Reception says "same" or "somebody else", and the log keeps it | Block: wrong for twins and for a father and son |
| Finding locked data | Keyed marks per centre, for ID, phone, birth date and the beginnings of names | Open text: quick, but readable in a stolen copy |
| Search text | In the body of the call, never in the address | In the address: names end up in server logs |
| Link to the patient's own account | None yet, and the centre gets no hint. It needs the yes of the patient | Link by phone number: families share phones |
| Who may register | Owner, practice manager, receptionist | Call centre agents or nurses too: easy to add in `Ability` |
| Who may see | The same, care roles and billing | Everybody: not needed for their work |

## Part 2
**For reception:** type the ID number and the birth date and sex are filled in; passport or no ID also works; patient or medical aid pays; search by name, phone, ID or file number; correct a file. On the website and in the care app.

**What counts as a possible double:** the same ID number; the same birth date or phone with almost the same name (typing mistakes, names in the wrong box, a second name left out); the same name with one wrong number in the birth date, or day and month the other way round. Two different ID numbers of the same kind are two people.

**Database:** new table patients, protected per centre, names, birth date, numbers and medical aid locked with the key of the centre. Sex, who pays and kind of ID are open, for the numbers on the screen. New column `activities.patient_id`.

**API v1, added:** find, open, register and correct a patient; `can.patients`, `can.register` and `patients` in home.

**My data:** the download says that centres keep their own file and how to get a copy. We do not list the centres: a phone number alone does not prove who somebody is. This is a deliberate exception to our rule until accounts and files are linked.

**Limits:** the first registration time is measured from opening the form. An ID number has two digits for the year, so somebody over 100 needs a corrected birth date. The marks of name beginnings show which files share letters to somebody who has the database *and* counts patterns; they do not show the names.

## Leaders, part 2
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Gap we use |
|---|---|---|
| GoodX (SA) | [Warns when the ID number exists already](https://learning.goodx.co.za/mod/page/view.php?id=5285) | The page names only the ID number |
| Healthbridge (SA) | [Imports a family by medical aid number](https://healthbridgesupport.zendesk.com/hc/en-us/articles/360002564217) | Stronger than us today: we type each person |
| NetPractice (SA) | [Checks the ID number and fills in birth date and gender](https://netpractice1.freshdesk.com/support/solutions/articles/80001011472-how-to-add-a-new-patient) | A button to press; ours works while typing |
| Best Practice (AU) | [Staff search for doubles themselves](https://kb.bpsoftware.net/docs/BpPremier_QRG_AddNewPatient.pdf) | Ours checks by itself |

**Our score, own judgement, minimum 9:** warning for doubles 9, privacy 9, look 9, speed **not proven** (no receptionist has tried it), family by medical aid number **5, below our minimum**: it needs a contract with a claims service (sprint for claims).

## Risks
- The wording is a draft until a health lawyer has checked it.
- From what age a child decides alone about own health data is a legal question for the lawyer.
