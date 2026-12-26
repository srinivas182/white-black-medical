# Sprint 11: Stores, more professions, people of the centre

Started 26 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Apps to the stores: notifications, delete the account, open pages, version check, papers for the stores (roles 51 and 52) | **Done on our side. The accounts and a lawyer are needed** |
| 2 | Counsellor, midwife and health worker: notes with an extra lock, birth and baby, home visits without signal (roles 23, 28, 29) | **Done. Closed until a counsellor, a midwife, a nurse and a lawyer have read it** |
| 3 | HR and call centre: days off with somebody who takes over, papers, training, last day, calls and call-backs (roles 14, 17) | **Done. A labour lawyer and a lawyer have to read it before real use** |
| 4 | Easy start: bring in the old list, setup guide, practice, new centres at HQ, a look around for the stores (role 4) | **Done on our side. A real old list, a contract for keeping data, and hosting of the system for looking around are needed** |
| 5 | Laboratory work list, results, calls, checks of machines (role 31) | **Done. Closed until a laboratory, a doctor and a lawyer have read it** |

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| What stands on a locked phone | One of six fixed sentences. No name, centre, day or kind of thing, not even "prescription" | "Your visit is tomorrow at 9": handy, and read by everybody in the room |
| What Apple, Google and Expo see | The same sentence, that our app sent it, and a random number. Where a tap goes, only our server knows | The page in the notification: then they see "prescriptions" |
| In place of an SMS, or next to it | Next to it when a missed one does harm: reminders, a cancelled visit, somebody opened the passport, a batch is pulled back. Else in place of it, and the SMS follows if no phone took it | Always in place of it: cheaper, and people miss visits |
| No news from the service | After 15 minutes we ask. After 2 hours without news the SMS goes | Wait for a day |
| When we ask for permission | Only after a tap on "Turn on" | At the first start: many say no for ever |
| What a person can turn off | Each group, except what is needed at once and who opens the passport | All: then a stranger with the code is not noticed |
| Night | From 20:00 to 07:00 without sound, unless it is needed at once | |
| One phone, two people | It belongs to whoever signed in last | Both: the daughter reads about the mother |
| Delete the account | Closed at once, erased after 7 days. The birth date is asked again, an SMS goes out | At once: a thief with the phone in the hand could erase a health story |
| What stays | The file at the centre, bills, work of staff with the name. The app says so before the last tap | |
| The only owner of a centre | Has to name another owner first | Patients without a centre |
| How it is erased | One function of the database, only for an account that asked and only after the time | The program deletes: then a mistake could erase anybody |
| Old app | HQ sets the oldest version. The page says how many phones that stops, and asks if the new one is in both stores | Without a check |
| Way in for the people of the stores | **None yet** | A fixed code on the live system: a back door |

## Part 1 in short
**Patient app, Privacy. Care app, My day, Notifications and my account:** turn on, choose, test, turn off; delete; privacy, support, version. Also for staff without a workplace.
**Website:** `/privacy`, `/support`, `/delete-account` without a sign-in. `/me/leave`. **HQ, Settings, Phone apps:** phones per version, too old, with notifications, accounts erased, store links, how people reach us. **Card "Messages on phones"** in the connections of HQ, with a test service.
**All three apps:** icon, start picture, version check, fewer permissions. **Papers for the stores:** [docs/stores](../stores/README.md).

**Switch:** `phone-notices`. Off: every message goes by WhatsApp or SMS as before. Deleting an account has no switch: people have a right to it.
**Database, only added:** push_phones, push_notes, push_tickets, app_rules, app_contact, account_erasures, `accounts.leave_on`, version on a sign-in, the function `erase_account`.
**API v1, added:** `/me/account`, `/me/push...`, `/me/leave`, answer 426 for an old app. **Messages, added:** `account_leaves`, `account_gone`. **Scheduler:** `push:receipts` every 5 minutes, `accounts:erase` each hour (also clears the list of messages of HQ after 90 days).

**Limits:** no notifications in the delivery app. No number on the icon. A notification that arrived and was swiped away counts as arrived. A backup that is put back could bring an erased account back. People who share one number are erased together. Vendors, crews and HQ have to stop their own access first.

**Found by our own checks, and put right:** a doctor who finished a visit early was shown as "free now", but the diary was still taken and the patient got a no. The doctor is shown again when that time is over. The speed check measures a slow page twice, because the shared computer at GitHub has hiccups.

**Not proven:** **no real phone has ever got a notification from us**, only a made-up service and an address of a browser. No app was built for a store, none was sent, no store has looked at it. The colours of the icons were not seen on a phone. No patient has used it.

## The law, for part 1
**A lawyer has to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| Records of patients stay at least 6 years, longer for children | [HPCSA](https://www.hpcsa-blogs.co.za/?p=5123), [Medical Protection](https://www.medicalprotection.org/uk/articles/medicolegal-matters-in-healthcare-practice-rsa) | The file at the centre is not touched |
| A store wants the whole account deleted, not only closed. What a law keeps may stay, if people are told | [Apple](https://developer.apple.com/support/offering-account-deletion-in-your-app), [Google](https://support.google.com/googleplay/android-developer/answer/13327111) | Erased after 7 days, with words before |
| POPIA: health is a special kind of information, and people may ask to have it deleted | Read for sprints 1 and 10 | As above. **Is 7 days fine? May Expo, Apple and Google, outside South Africa, carry our six sentences?** |

## Leaders, part 1
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| MyChart, USA | [Notifications without health details](https://mychart.conemaugh.org/MyChart-2017-PRD/en-US/docs/MyChart_Push_Notifications.pdf). [Choice per kind and way](https://www.premierhealth.com/patient-and-visitor-guide/patient-guide/medical-records/mychart/mychart-features/manage-your-mychart-communication-preferences/default-communication-preferences), some locked on | Ahead: millions of phones, finer choice. The same idea |
| MyChart, deleting | [The account is deactivated in the app](https://www.mychart.org/l/en-gb/help/delete-account/), [and the record stays at the hospital](https://www.mychart.org/l/en-us/help/delete-account/) | We erase what is ours, and say what stays |
| Signal | [Sends only a ping, the app gets the rest itself](https://www.eff.org/deeplinks/2026/04/how-push-notifications-can-betray-your-privacy-and-what-do-about-it) | Ahead. We send a neutral sentence |
| Apple's own advice | [Nothing personal in a notification](https://developer.apple.com/design/human-interface-guidelines/notifications.md) | Done |

What we did not find on these pages: an SMS that follows by itself when no phone took the notification.

**Our score, own judgement, minimum 9:** nothing private on a locked phone 9, nothing lost when a phone is off 9, deleting 9, open pages 9, easy to use 9. **Below our minimum:** real notifications on real phones **2**, ready in a store **3**, text read by a lawyer **0**, way in for the people of the stores **0**.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| What is the extra lock | A new code of the authenticator, for 10 quiet minutes, **and a rule in the database itself**: without the name of the counsellor it gives nothing back, whatever a page asks | Only a hidden page: one mistake in the program opens it |
| What do colleagues see | That there are talks, and with whom. No word, no subject | Hide it all: then a nurse asks nobody |
| The owner of the centre | Cannot open it. Sees in the log that something was written, not what | |
| Who else reads | A colleague of the care team, after a yes of the patient, for at most 90 days, also behind the lock. The counsellor sees each look | A role that reads all |
| A counsellor leaves | Hands over **before** leaving, with a yes of the patient | HQ or the owner opens it: a lawyer has to say who may |
| Safety plan | Own simple questions. **Not the form of Stanley and Brown: they want to be asked in writing before it stands in a program** | Ask them. It is known and tested |
| Shared without a yes | Possible, only the plan, with a written reason. It stands in the log | Not possible: somebody could die of it |
| A plan and no next day | Not possible | |
| Is somebody in danger | The counsellor says it. The computer never reads a note, and there is no AI here | |
| In the app of the patient | Not. It can be printed | Yes: but who else holds that phone? |
| Birth | From the file of the mother. A baby that lives gets an own file at once, and both files show each other | The desk registers it later, and the link is lost |
| Checks | Three times: first day, day 3 to 6, week 6. Each line needs an answer, "not looked at" too | Free text: then nobody knows what was forgotten |
| A sign of danger | A person ticks it. It stays on top until somebody writes what was done | The computer judges values |
| A baby has died | Other words, no numbers on top, what can help, no check and no message for the baby. **All its programmes end by themselves** | The same page with a tick |
| List of home visits on a phone | Only the own visits of today: name, age, phone, address, why, tasks. No diagnosis, no notes | The whole file |
| How it is kept | Locked with AES. The key lies in the safe of the phone. Gone at midnight, after 14 hours, or at sign-out | |
| Opened without internet | The app shows a button for the kept list, only when the server cannot be reached | A new sign-in: not possible there |
| Two answers | Counted once by a key. A later answer never makes a cry for help silent | |
| Help is needed now | The phone shows the numbers **at once**, also without internet. The nurse who planned gets a message as soon as it arrives | Only the message: nobody would know that it did not go out |

## Part 2 in short
**Private talks:** who to call, talks, corrections as a new version, calls, safety plan, who may read, who looked, hand over, close. **Mothers:** who to see, signs of danger, births per month; one page for mother and baby. **Home visits:** what needs the clinic, planned, late, last two weeks; plan, change, cancel, answer. **Care app:** the list of the day, also without internet.
**In the file of a patient:** one card each. **Who:** counsellor alone; midwife, nurse, doctor and clinical associate write births and plan visits; health workers see only their own visits.

**Switches:** `counsel`, `births`, `rounds`. Off: pages closed. What still waits on a phone is taken all the same.
**Database, only added:** counsel_rooms, counsel_doors, counsel_notes, counsel_safety, counsel_looks, births, birth_babies, birth_checks, rounds, round_lines. Nobody can change a note, a plan, a look, a check or an answer from a home. **API v1, added:** `/centres/{centre}/round`. **Messages, added:** `round_now`.
**Demo:** `demo:centre ... --people=PHONE` (the phone of a health worker).

**Limits:** the notes of a counsellor are on the website only. A counsellor who has gone without handing over leaves a file that nobody can open. **The lock protects against colleagues and mistakes, not against somebody who runs the database itself:** the key of the centre still opens it there. No growth chart, no birth in progress (partogram), no link to Home Affairs. The health worker writes no measurements. No map. A visit that was cancelled still stands on a phone without internet. A baby gets no medical aid by itself.

**Not proven:** no counsellor, midwife or health worker has used it. The lock on the phone was tested in a browser, **never on a real phone**. No real road without signal. The signs of danger were shortened by us. The numbers in the previews are invented.

## Where the words come from, part 2
Read on 26 December 2026. **A professional has to compare every line.**

| What | Paper |
|---|---|
| Times and signs after a birth | [National Department of Health, 20 March 2024](https://knowledgehub.health.gov.za/system/files/2024-04/NORMAL%20POSTPARTUM%20CARE%20PPT%20J%20MAHUNTSI%2020%20MARCH.pdf). The whole guideline is the [fifth edition of 2024](https://knowledgehub.health.gov.za/system/files/elibdownloads/2024-10/Integrated%20Maternal%20and%20Perinatal%20Care%20Guideline_23_10_2024_0.pdf). **We did not read all of it** |
| What we added ourselves | "Very sad, afraid, or thinks of hurting herself or the baby". It does not stand in that list |
| When a baby has died | [Bettercare, South Africa](https://bettercare.co.za/perinatal-palliative-care/05-key-considerations-perinatal-palliative-care.html), and parents' offers in [one hospital of Australia](https://www.seslhd.health.nsw.gov.au/sites/default/files/documents/stillbirthsfetalneonataldeathsmemorabilia2021.pdf) |
| Help numbers | [SADAG](https://www.sadag.org/), [UNICEF South Africa](https://www.unicef.org/southafrica/your-mental-health-matters). **Somebody has to call each number before we go live, and again each year** |
| What a health worker does | [Policy framework for outreach teams 2018/19 to 2023/24](https://www.policyvault.africa/wp-content/uploads/policy/ZAF93.pdf). The annex with the exact tasks was not in what we could read |

## The law, for part 2
**A lawyer has to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| A birth is reported to Home Affairs within 30 days | [SAHRC](https://sahrc.org.za/childrensrights/index.php/en/resources) | The page shows the day. It sends nothing |
| The form for a safety plan is protected | [Stanley and Brown](https://pcl.psychiatry.uw.edu/wp-content/uploads/2024/01/Stanley_Brown_Safety_Plan.pdf) | Own questions |
| Limited access to records of a client | [Guidelines of the psychologists, PsySSA, 3.7](https://www.psyssa.com/wp-content/uploads/2016/12/SOUTH-AFRICAN-PROFESSIONAL-CONDUCT-GUIDELINES-IN-PSYCHOLOGY-2007-PsySSA_updated_01-12-2016pdf.pdf). We saw the title, not the whole text | The lock |

**To ask:** when may a plan be shared without a yes? Who opens a file when the counsellor has died or gone? From which age does a child have an own private file, and what do parents hear? How is a baby reported that has died? What may stay on a phone for a day?

## Leaders, part 2
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [SimplePractice](https://simplepractice.com/blog/psychotherapy-notes), USA | Notes of a therapist stand apart from the medical record | Ahead: used every day, forms, claims. We found nothing there about a second code or a rule in the database |
| [CommCare](https://github.com/dimagi/commcare-hq/blob/vellum-staging/docs/index.rst), [national programmes in Africa](https://commcare.dimagi.com/sectors/community-health/) | Works offline, data on the phone locked with a key of the user | **Far ahead: whole countries, many languages, own forms** |
| [Community Health Toolkit](https://docs.communityhealthtoolkit.org/why-the-cht/) | Open program for health workers, a million home visits a month | **Far ahead in use** |
| [Google, rules for offline health apps](https://developers.google.com/open-health-stack/design/offline-sync-guideline) | Say if something was sent, let people go on | Done |

**Our score, own judgement, minimum 9:** extra lock 9, nobody forgotten 9, quiet words after a death 9, home visits without internet 9 by test, look 9. **Below our minimum:** read by a professional **0**, real phone and real road **0**, own forms for health workers **2**, languages **1** (only English), a birth in progress **0**, a counsellor who is gone **2**.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| What colleagues see of days off | "Away", with days. Why, only the person and whoever looks after people | The kind in the diary: then everybody knows who is ill |
| Illness | Never asked. Health words in the text are refused. A sick note is seen, and only "seen" is kept | Keep a photo of the note: a health file about staff |
| Who answers | Never the person who asks, unless nobody else can | |
| Work of somebody away | Shown at once, line by line: visits, home visits, calls, private talks | One button that moves all: patients land with the wrong person |
| Who can take a visit | Somebody with the same role in the care team, who works then and is free. The time stays | Another time: the patient has to be asked first, that is moving a visit |
| What does not fit | Stays with its reason, the others go | All or nothing |
| What the patient hears | Same day, same time, another person | "Your visit was moved": wrong and confusing |
| A private talk | The other counsellor gets a call with a day. HR and owner see a line without a name. The notes stay locked | Open the notes: against the promise to the patient |
| "Not reached" for such a call | Not possible. There is always a next day | |
| Names for HR | None. Only day and time | |
| Last day of work | Access stops by itself the morning after, also when the pages are off. What is planned later is shown | Somebody has to remember it |
| Days left | A help to count, from the first day of work. The contract counts | A fixed rule in the program |
| Who is calling | First and last name, birth date and one more fact, typed as the caller says it. The program says fits or not | A list of patients to pick from: the agent sees all, and helps with the answer |
| When it does not fit | Always the same words. After 3 times the call is closed for checks, after 15 a day the agent too | Say what was wrong: then a stranger learns it |
| How long the check counts | Half an hour, for this call and this agent | The whole day |
| What an agent sees | Day, time and with whom. **Never what for**, also when moving a visit | The service: "HIV test" says enough |
| Health questions | To the care team, without a reason. Only they can finish it | A note about it: everybody at the desk reads the list |
| Voicemail | Own first name and a number. Not the centre, not why | |
| Recording | None | |
| Phone service | One simple signed web call for missed calls. Each centre makes its own contract | One fixed company |

## Part 3 in short
**People** (owner, practice manager, HR): days off, people, training, papers. **Who takes over?** for days off and after a last day. **My work** (everybody): ask for days off, what is left, own papers and trainings. **Calls** (reception, call-centre agent, owner, practice manager; the care team only what is theirs): list, a call, check, book, move, cancel, call later, to the care team, finish.

**Switches:** `staff`, `phone-desk`. Off: pages closed, visits and days away stay, access still ends on the last day.
**Database, only added:** staff_works, staff_leaves, staff_trainings, staff_learned, phone_calls, phone_tries. Nobody can change what happened with a call. Papers use the list of Safety.
**Messages, added:** visit_person, cover_asked, leave_asked, leave_answer, training_ends, call_waits. **Settings:** card "Phone service" (centre only). **Address for it:** `/api/hooks/calls/{centre}/{hook}`, body `{"id","kind":"missed","from"}`, header `X-Signature: sha256=` with HMAC of the body.
**Demo:** `demo:centre ... --work=PHONE` (phone of an agent).

**Limits:** no pay, no payroll, no shifts, no clock for hours. Public holidays are not known: a person corrects the number. Parental leave is only a kind, without the new sharing between parents. No picture of a certificate. The registers of HPCSA and SANC are not asked. Not in the care app, only on the website, which fits a phone. The other counsellor's answer does not stand in the private file. A person who calls for a child or parent has to know the facts of the patient; we do not write down who spoke. One agent works for one centre at a time. No number of the caller by itself, only missed calls. Care team without a chosen name: nobody gets a message.

**Not proven:** no HR person and no agent has used it. **No real phone service was connected.** No labour lawyer has read it. The numbers in the previews are invented.

## The law, for part 3
Read on 26 December 2026. **A lawyer has to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| 21 days in a row of yearly leave, or 1 day for 17 worked | [BCEA, chapter 3](https://worklaw.co.za/basic-conditions-of-employment-act-chapter-three/) | 15 working days to begin with, the centre changes it |
| Sick days: six weeks in three years | [Labour Guide](https://labourguide.co.za/general/sick-leave-and-medical-certificates) | Counted, 30 for a week of five days. The slower start in the first six months is **not** counted |
| A sick note for more than two days in a row | [Labour Guide](https://labourguide.co.za/employment-condition/other-employment-conditions/faq-2) | The page says it can be asked for. "More than twice in eight weeks" is not counted |
| Parents share leave since 3 October 2025, until Parliament changes the law | [Cliffe Dekker Hofmeyr](https://www.cliffedekkerhofmeyr.com/en/practice-areas/guides/downloads/Parental-Leave-Guideline-uncached.pdf) | Not worked out. A person decides the days |
| Registration of health professions runs from 1 April to 31 March | [HPCSA](https://www.hpcsa-blogs.co.za/?p=6638) | Reminders 60, 30 and 7 days before |
| Health of staff is special information (POPIA) | | Never asked, never kept |

**To ask:** how long do we keep days off and calls? May "sick" itself be kept like this? What must an agent ask when somebody calls for a child or a parent? Is the check strong enough?

## Leaders, part 3
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Deputy](https://www.deputy.com/au/features/leave-management) | Leave and shifts together, finds somebody for a shift | **Ahead: shifts, hours, pay links, an app.** We found nothing there about the patients of that day |
| [Sage HR](https://www.sage.com/en-za/human-resources/attendance-tracking/), South Africa | Leave, with payroll next to it | **Far ahead in pay** |
| [Employment Hero](https://employmenthero.com/nz/industry/healthcare/) | Reminds before a practising certificate ends, keeps papers | Ahead: files, contracts |
| [Weave](https://www.getweave.com/weave-phones), USA | Shows name and next visit when the phone rings, texts after a missed call | **Far ahead: a real phone, used every day.** It shows them before anybody has asked who it is |
| [HealthPartners](https://www.healthpartners.com/institute/wp-content/uploads/2018/10/verifying-patient-member-identity-over-the-phone.pdf), USA, rules for calls | Name and two more facts, never read them out, no word on what was wrong | Same rules, built in |

**Our score, own judgement, minimum 9:** who takes over 9, privacy of staff 9, check of the caller 9, no call back forgotten 9, look 9. **Below our minimum:** real phone service **1**, shifts and hours **0**, pay **0** (on purpose), languages **1**, read by a lawyer **0**, used by an HR person or an agent **0**.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Which file | CSV, up to 5,000 lines. Excel files are refused with the way to save them | Read Excel itself: one more program that opens files of strangers |
| Which columns | We guess by the names, a person decides. Notes and illnesses have no place here | Take all: health words would land in the wrong field |
| 03/04/1980 | If no day in the list says how it is written, a person has to say it | Guess: half of the birth dates wrong, and nobody sees it |
| 01/02/27 | A mistake. It can be a baby or a great-grandmother | Guess the century |
| Mistakes | The line stays out and says why. Correct it at home, bring the same list again, who is here already is left out | Correct on the screen, 200 times |
| A wrong phone number | The patient is saved without it, and the line says so | Refuse the patient |
| Doubles | Same ID number: left out. Same birth date and almost the same name: a person decides, line by line or all | Join them by itself: two people in one file is the worst mistake |
| Messages to them | None before somebody has asked the patient | Take a yes from the old system: we cannot prove it |
| The file | Never kept. Lines are locked with the key of the centre. A column that was left out is gone at the next step. All lines are gone at the end, or after 72 hours | Keep it for later |
| Take back | 14 days. Files with a visit, a bill or a correction stay | Delete all of them: a visit would lose its patient |
| Practice | A second centre with its own key. Commands, HQ, apps, store and invoices only know real centres | A mark "test" on a patient: one forgotten filter, and a made-up person stands in a bill |
| What is open there | A list of what is allowed. Something new is closed until somebody has looked at it | A list of what is forbidden |
| Begin anew | A new centre. The key of the old one is thrown away | Delete line by line |
| Who tells HQ how far a centre is | The program looks what is there. HQ sees steps and one number | The centre fills in a list |
| The stores want to look inside | **A system of its own, with made-up people.** The live one has no such door | A number with a fixed code on the live system: a back door |

## Part 4 in short
**Bring in your patients** (owner, practice manager): read, columns, look, save, take back. **Setup guide** (the same people): nine steps from the first sign-in to the first patient, two can be left out. **Practice** (everybody, website): eight exercises that tick themselves, begin anew, a yellow bar on each page and a sign on each paper. **First steps** (HQ: super admin, onboarding): who stands still for 5 days, at which step, a note, a day for the next call. **Look around** (patient and care app): a button on the first screen, made-up people, gone after a restart.

**Switches:** `start-guide`, `import`, `practice`. Off: pages closed, patients who were brought in stay. HQ page is always there.
**Database, only added:** centre_starts, patient_imports, patient_import_rows; `centres.practice_of`, `patients.old_number`. **Command:** `starts:watch`, each hour.
**Settings on the server:** `PLATFORM_LOOK_AROUND`, only together with `PLATFORM_DEMO` and never in production. Apps: `EXPO_PUBLIC_LOOK_URL`; without it there is no button.
**Demo:** `demo:centre ... --start`, with `--empty` for a new one.

**Limits:** patients only, no visits, no bills, no notes of the old system. No address, no next of kin. One list at a time. 2,000 lines are tested, 5,000 are allowed. Practice is not in the apps. Closed there: prescriptions, store, tests, online visits, talks with others, passport, connections, team, reports. A role that changes counts in practice after going in again. The guide does not know a branch of a group from a single centre.

**Not proven:** no real old list was read, only made-up ones. **"First patient in one day" is an aim, nobody has done it.** The system for looking around has no server yet, so no store has used it.

## The law, for part 4
Read on 26 December 2026. **A lawyer has to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| The centre is responsible for its files. Whoever keeps them for the centre needs a written contract (POPIA, sections 20 and 21) | [MJ Kotze](https://mjkinc.co.za/software-technology-law/healthtech-contracts), [Altron HealthTech](https://www.itweb.co.za/article/popia-deadline-looms-large-for-healthcare-practitioners/Gb3BwMW8jVbq2k6V) | A person says that these are patients of this centre. **The contract itself is not written** |
| New rules for health information, published on 6 March 2026: secret, safe, and thrown away in a proper way | [Eversheds Sutherland](https://www.eversheds-sutherland.com/en/asia/insights/new-popia-regulations-processing-of-health-information), [Fasken](https://www.fasken.com/en/knowledge/2026/04/health-data-under-the-microscope-new-popia-regulations) | Lines are locked, and gone at the end. Backups keep them until the backup itself ends |
| Apple: a demo account that works, or a full demo in the app | [Guideline 2.1](https://developer.apple.com/app-store/review/guidelines/) | A full demo, by one button |
| Google: a way in that always works and needs no code by SMS | [Play Console help](https://support.google.com/googleplay/android-developer/answer/15748846) | The same button |

**To ask:** is the tick enough, or must patients be told that their data moves? Who signs the contract for the centre?

## Leaders, part 4
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Cliniko](https://help.cliniko.com/en/articles/1023897-import-patients-into-cliniko) | CSV, columns are matched, and [a service that moves data](https://help.cliniko.com/en/articles/1023899-import-data-from-another-practice-management-system) from other programs | **Ahead: people who do it for you, for many programs** |
| [Jane](https://jane.app/guide/basics-of-importing-to-jane) | Its team brings in patients, visits and notes. Doubles are looked for [afterwards](https://jane.app/guide/post-import-faqs) | **Far ahead: visits and notes too.** We show doubles before anything is saved |
| [ACUBLISS](https://help.acubliss.app/en/articles/11089678-how-to-import-your-patient-information) | Shows lines with mistakes, doubles after the import | We show both before |
| [Practice Better](https://help.practicebetter.io/hc/en-us/articles/12078215897755) | Matching with a table, list of earlier imports | About the same. We found nothing there about taking an import back |
| [Fullscript](https://support.fullscript.com/articles/practice-patient/) | One marked practice patient in each new account | We have a whole practice centre with bills and visits |

**Our score, own judgement, minimum 9:** bringing in patients 9, doubles 9, taking back 9, practice 9, privacy of the list 9, look 9. **Below our minimum:** visits, bills and notes of the old system **0**, somebody who does it for you **0**, a real old list **0**, a new centre that has done it in a day **0**, languages **1**.

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| Ranges and limits | Each laboratory copies its own and ticks that it compared. **We deliver none** | A list of ours: a range of another machine can be wrong here |
| No range for this age or sex | The page says "No range for this person" | Show nothing: everybody thinks that all is well |
| Who releases | Never the person who typed | A tick by the same person |
| Somebody works alone | Types it a second time without seeing the first. The line says so for ever | Not possible: a doctor with an own small laboratory could not work |
| A slip of the finger | "Hardly possible" limits of the laboratory. Then a second look and a tick | Refuse it: rare values are real |
| Corrections | A new version with a reason, also checked by a second person. The database lets nobody change or delete a version | Change the number |
| What cannot wait | On top of the list until a person has **said patient and value back**, or the doctor has opened it. "Not reached" does not close it. After 30 minutes (our choice) other colleagues who order tests see it | A message alone: nobody knows if somebody read it |
| The message to the doctor | "A result needs you now". No name, no test, no value | |
| Nobody reads a result | After 3 days (our choice) the colleagues see it too, and at once when the doctor has left | It stays in one inbox |
| When the patient sees it | After a doctor has written what it means. What could not wait, and tests such as HIV, only after the patient heard it in person | At once: numbers without words frighten |
| A result that was shown is corrected or in doubt | The value goes away and the app says "looked at again". The doctor has to show the new one | Swap the number silently |
| Checks of a machine | Values of the control against the limits on its paper. No good check, no result | A tick "checked" |
| A check fails | Everything typed since the last good check goes back or needs a second look | Only from now on |
| New limits | The machine needs a new check | |
| HIV test and others with rules of their own (366) | A mark that the laboratory sets. Before the order: a talk alone and a yes. Never in the app list | A list of ours of which tests these are |
| Did somebody really ask for the birth date (356) | We cannot know. We write down how the person was known, and if the file was open here in the ten minutes before | Hide birth dates in files: they are needed for care |
| A sample has to be taken again (367) | A message "please call us", if somebody ticks it. It does not say why | Automatic: a frightened patient at midnight |

## Part 5 in short
**Laboratory** (technologist, pathologist, quality lead; doctor, clinical associate and nurse in a small centre): work, calls, second looks, machines, tests per day, middle time from tube to result. **One test:** type, compare and release, send back, correct, call, every version. **Machines and checks:** controls, last 30 checks as a line, close it. **What a result looks like:** values, words, ranges by sex and age, limits for a call. **Tests, for whoever ordered:** "Results for you", one result, read, show to the patient. **Patient (website and app):** words of the doctor first, then the numbers.

**Switch:** `lab-results`. Off: the laboratory pages are closed. What is out can still be read, also by the patient.
**Database, only added:** lab_machines, lab_machine_checks, lab_works, lab_results, lab_result_lines; columns on lab_tests and lab_samples. Values, names of tests and all words are locked. **API v1, added:** `results` in `/me/treatment`, `way` when a person is checked. **Messages, added:** result_now, come_again.
**Demo:** `demo:centre ... --results=PHONE` (phone of a technologist). All ranges and values are invented.

**Limits:** **only the own laboratory. Results of an outside laboratory do not come in by themselves and cannot be typed here.** No machine is connected: a person types. No formulas, no pictures, no microbiology with several stages, no pathology report. A check looks at limits only, not at a slow drift (Westgard rules). No printed report. Not in the care app. A tube that came in before the switch was on makes no work. Results do not stand in the passport that is shared with others. No price, no bill.

**Not proven:** no technologist, pathologist or doctor has used it. No real tube, machine, scanner or printer. **Nobody has looked at it for SANAS or ISO 15189, and we do not say that it fits.**

## The law and the rules, for part 5
Read on 26 December 2026. **A laboratory and a lawyer have to check our reading.** We did not buy ISO 15189 and have read only about it.

| Rule | Where | What we did |
|---|---|---|
| Somebody has to hear about a critical result as soon as it matters | [Survey in Cape Town, on ISO 15189](https://www.scielo.org.za/pdf/sajcc/v41n3/07.pdf) | Call, read back, time |
| Results are reviewed by an authorised person before they go out | [Spanish society, on ISO 15189:2012](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC10197272/) | A second person |
| A check that the result was copied right | [WHO, checklist for laboratories](https://extranet.who.int/lqsi/checklist/14) | Compare and tick, or type twice |
| HIV test: a talk before and after. A child can say yes alone from 12 years (Children's Act, 130 and 132) | [SA Journal of HIV Medicine](https://sajhivmed.org.za/index.php/hivmed/article/view/49/68) | A talk before is asked, told in person after. **The page does not check the age or who says yes for a child** |

**To ask:** is a tick for the talk enough? Who may read an HIV result in the centre? How long are versions and checks kept? May a nurse release in a small centre? (Now she may not.)

## Leaders, part 5
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| InterSystems TrakCare Lab at the [NHLS](https://www.scielo.org.za/pdf/sajcc/v41n3/07.pdf), South Africa | The public laboratories of the country. Critical results mostly by phone | **Far ahead: machines, volume, every kind of test** |
| [Study at Tygerberg hospital](https://scielo.org.za/pdf/ajlm/v13n1/20.pdf) | About a third of critical results were not used within 24 hours | Why ours stays open until somebody says it back |
| [SENAITE](https://pypi.org/project/senaite-core), open program | Verification, ranges, instruments. A failed control [takes back results that wait for release](https://scrutinizer-ci.com/g/senaite/senaite.core/inspections/dba5e640-c083-4850-8c77-f5a34a570069/code-structure/py-module/bika.lims.browser.workflow.analysis) | **Ahead: instruments, worksheets, years of use.** In that piece of code we saw nothing about results that are out already |

**Our score, own judgement, minimum 9:** two people 9, nothing overwritten 9, calls 9, looking back after a failed check 9, patient after the doctor 9, look 9. **Below our minimum:** connected machines **0**, results from outside laboratories **0**, printed report **0**, special kinds of tests **1**, drift of a machine **2**, read by a laboratory **0**, languages **1**.

# Sprint 11 as a whole
**Finished:** all five parts are built, tested and merged. A list of 2,000 made-up patients comes in with an error list.
**Not finished:** the apps are not in the stores (accounts, lawyer and the system for looking around are missing), and no professional has read parts 2, 3 and 5. Nobody has gone from sign-up to a first patient in one day.
