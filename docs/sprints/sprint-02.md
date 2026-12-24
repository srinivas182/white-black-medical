# Sprint 2: Patients, bills and approval of centres

Started 24 December 2026. Four parts, each its own pull request.

**Aim.** A centre joins, and its first patients are registered.

| Part | What | State |
|---|---|---|
| 1 | Family and consent per purpose with history, correct a person, phones signed in, download my data | **Done** |
| 2 | Register a patient at the centre, warning for doubles, check of ID and birth date | **Done** |
| 3 | Bill from a visit, cash and card recorded, receipt, discount with approval | **Done** |
| 4 | HQ: requests to join, approval of a centre, set-up checklist; invitations end after 7 days | **Done** |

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

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Payments | Only written down. The money goes straight to the centre | Online payment: sprint 3, also straight to the centre |
| A mistake | Credit note for the whole bill, then a new one | Part of a bill: more buttons and more mistakes, add when centres ask |
| Discount above the limit | Waits as a request, no bill exists yet | Bill first, approval later: then a wrong bill is out already |
| Total | Shown by the screen, worked out again by the server, refused when different | Trust the screen: a price change would go unseen |
| Names on a bill | A locked copy of that day | Look them up later: old bills would change |
| Taking money back | Owner and practice manager | Reception too: quicker, but the easiest way to hide cash |

## Part 3
**For reception:** open a patient, tap Make a bill, tap what was done, choose the doctor, give a discount with a reason, write down one or more payments. Print or save as PDF, with only the name of the centre on it. **For the owner:** yes or no to a discount, money of today per way, open bills, own address, own bank details, discount limit. Care app: all of it except printing, cancelling, undoing and settings.

**Not yet:** the bill starts from the patient, because the diary comes in sprint 3. No codes for medical aid claims (claims sprint). No sending of the bill to the patient (sprint 3). Cash-up per person at the end of a shift is not built.

**Database:** new tables bill_settings, bills, bill_lines, payments, discount_requests, all protected per centre. The app cannot change or delete bills, lines and payments. Names, services, reasons and bank details are locked. Amounts are open, for the sums.

**API v1, added:** bills, form for a bill, make, open, pay, answer a discount; `can.bills` and `can.makeBills` in home.

## Leaders, part 3
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| GoodX (SA) | [Receipts are written back instead of changed](https://learning.goodx.co.za/pluginfile.php/8880/mod_resource/content/2/356117%20Transaction%20Descriptions%2003.pdf) | Same idea; ours has one Undo button that asks why |
| GoodX (SA) | [Cash register per user with a cash-up](https://learning.goodx.co.za/mod/page/view.php?id=5184) | Better than ours: we show cash of today for the whole centre only |
| HotDoc with Best Practice (AU) | [Takes the card payment and writes the receipt by itself](https://support.hotdoc.com.au/hc/en-gb/articles/7811625870617-How-to-collect-a-payment-for-a-patient-s-appointment) | Better than ours until online payment in sprint 3 |

We found no public page of these three about a yes from the owner before a discount.

**Our score, own judgement, minimum 9:** bill and payment 9, protection against cheating 9, look 9, cash-up per person **6, below our minimum** (planned next to the diary, sprint 3), VAT **not proven** (no accountant yet), easy to use **not proven** (no receptionist yet).

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Who may ask | Anybody, on a public page with six answers | Only by phone: slower, and nothing is written down |
| Before a yes | Three checks: practice number, person, agreement. The button stays closed until all are ticked | Open at once with a trial: a false doctor would get in |
| Practice number | HQ looks it up by hand | An automatic check: needs access to the register, ask BHF |
| The answer | The person sees it after sign-in, with a phone number proven by a code | A public page with a request number: others could look |
| Same phone asks twice | One open request, same answer on the screen | Say "you asked already": tells strangers who has asked |
| Invitation | Ends after 7 days, for the owner too. Ending is worked out at the door, no nightly job | No end: a wrong or sold phone number stays open for ever |
| Late owner | HQ can give 7 more days, only until the first person has come in | HQ always: then HQ could open a door into a working centre |

## Part 4
**For a practice:** a public page to ask, the state after sign-in, the reason of a no and a way to ask again. **For HQ:** requests with the oldest first, three checks, yes or no with a reason, the words to tell the person, a log per request, numbers and charts. HQ also sees if somebody has come into a new centre, not who. **For a new centre:** a set-up list with four tasks on My day, which goes away when all is done. **For the team page:** how long an invitation still works, and Invite again.

**Who:** sales, country manager, onboarding and super admin handle requests. Only onboarding and super admin give the answer.

**Not yet:** no message is sent (sprint 3), HQ calls. The agreement is signed outside the platform (signature service, sprint 7). A no is kept until we agree how long: decide with the lawyer.

**Database:** new table join_requests (directory, name and phone locked), new columns staff_members.invited_at, workplaces.invitation_ends_at, centres.first_opened_at.

**API v1, added:** `ended` in places, `hasAddress` in home.

## Leaders, part 4
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Cliniko (AU) | [Sign up alone, 30 days free](https://help.cliniko.com/articles/984724-create-an-account) | Quicker than ours. We check first, because patient data follows. Self sign-up is in sprint 30 |
| Physitrack | [Moves the old records for free, with a trial](https://www.physitrack.com/emr-migration) | Better than ours: import of old data is in sprint 11 |
| Zanda | [A checklist with step by step lessons](https://support.zandahealth.com/ultimate-onboarding-checklist) | Ours is inside the app and ticks itself, but has no lessons yet |

**Our score, own judgement, minimum 9:** approval and safety 9, set-up list 9, look 9, speed from asking to working **7, below our minimum** (a person at HQ must check and call), moving old data **not built**, easy to use **not proven**.

## Sprint 2 as a whole
Finished when no patient can be made twice without a warning: **yes**, shown by tests. Open from the plan: receipt by message (sprint 3), a demo centre is made by a command on the server and has no button in HQ yet.

## Risks
- An accountant must check the tax invoice, the credit note and the VAT before the first real bill.
- The wording is a draft until a health lawyer has checked it.
- From what age a child decides alone about own health data is a legal question for the lawyer.
