# Sprint 2: Patients and approval of centres

Started 24 December 2026. Four parts, each its own pull request.

**Aim.** A centre joins, and its first patients are registered.

| Part | What | State |
|---|---|---|
| 1 | Family and consent per purpose with history, correct a person, phones signed in, download my data | **Done** |
| 2 | Register a patient at the centre, warning for doubles, check of ID and birth date | Next |
| 3 | Bill from a visit, cash and card recorded, receipt, discount with approval | |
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

## Risks
- The wording is a draft until a health lawyer has checked it.
- From what age a child decides alone about own health data is a legal question for the lawyer.
