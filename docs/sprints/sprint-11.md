# Sprint 11: Stores, more professions, people of the centre

Started 26 December 2026. Five parts, each its own pull request.

| Part | What | State |
|---|---|---|
| 1 | Apps to the stores: notifications, delete the account, open pages, version check, papers for the stores (roles 51 and 52) | **Done on our side. The accounts and a lawyer are needed** |
| 2 | Counsellor, midwife and health worker: notes with an extra lock, birth and baby, home visits without signal (roles 23, 28, 29) | Next |
| 3 | HR and call centre (roles 14, 17) | |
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
