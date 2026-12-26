# Sprint 11: Stores, more professions, people of the centre

Started 26 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Apps to the stores: notifications, delete the account, open pages, version check, papers for the stores (roles 51 and 52) | **Done on our side. The accounts and a lawyer are needed** |
| 2 | Counsellor, midwife and health worker: notes with an extra lock, birth and baby, home visits without signal (roles 23, 28, 29) | **Done. Closed until a counsellor, a midwife, a nurse and a lawyer have read it** |
| 3 | HR and call centre (roles 14, 17) | Next |
| 4 | Easy start and practice mode (role 4) | |
| 5 | Laboratory work list and results (role 31) | |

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
