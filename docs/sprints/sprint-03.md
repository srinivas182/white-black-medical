# Sprint 3: Messages, diary and online payment

Started 24 December 2026. Five parts, each its own pull request.

**Aim.** Book, remind and pay.

| Part | What | State |
|---|---|---|
| 1 | Messages by WhatsApp, SMS and email; connections in Settings for HQ and centres; list before going live | **Done** |
| 2 | Diary: doctors, rooms, move and cancel, waiting list, reminders | **Done** |
| 3 | Cash-up per person at the end of a shift | Next |
| 4 | Online payment straight to the centre, refund with approval | |
| 5 | Packages and add-ons sold by HQ, invoice to the centre | |

**Finished when** a failed WhatsApp goes out by SMS within 2 minutes.

**Owner, 24 December 2026:** everything that needs an outside account is set in Settings, by HQ or by the centre, after deployment. No developer and no file is needed.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Where keys are typed | Settings, Connections. HQ and each centre have the same cards | Files on the server: only a developer can change them |
| Who pays for messages of a centre | The centre, with its own account. HQ can share its service for one kind, then HQ pays | HQ always: easy, but the cost grows with every centre |
| Order | WhatsApp, then SMS. Sign-in codes: SMS first | Both at once: double cost |
| A failure that comes later | Meta calls us, the same message goes by SMS at once | Ask the service every minute: slow and more traffic |
| A service that is down | Three tries: at once, after 30 seconds, after a minute | Many tries: old messages arrive late |
| What the queue carries | Only two IDs | The text: names would stand in Redis |
| Reminders | Only with a yes in the file. STOP by WhatsApp ends everything | Yes for everybody: not allowed without a clear answer |
| Night | Reminders and news wait from 20:00 until 07:00. Codes, invitations and bills do not | All wait: nobody could sign in at night |

## Part 1
**Settings of a centre (owner):** connect SMS (BulkSMS, Clickatell), WhatsApp (Meta) and email (any mailbox), send a test to yourself, turn off and on. A secret is never shown again. **Settings of HQ (super admin):** the same, share with centres, and the list before going live: three points the platform checks, five that a person confirms with a note, a name and a date. **Messages:** an outbox for HQ and for each centre with state, way and reason.

**Sent now:** sign-in code, invitation of staff and of the first owner, a no to a request, and the amount of a bill. Five texts of the 67 in the plan: each new part adds its own.

**Phones:** with more than five menus the last ones go behind More.

**Run it:** messages need a worker, `php artisan queue:work`. A test system without a connected service shows messages in the outbox only.

**Database:** connections and messages (per centre, locked with its key), hq_connections and hq_messages (locked with the key of the installation), launch_checks, patients.messages.

**API v1, added:** send a bill, answer about reminders for a patient. Meta calls `/api/hooks/whatsapp/...`, signed.

**Not proven:** no real service has been called. The calls follow the public documents of BulkSMS, Clickatell and Meta and are tested against answers we made up. The five texts must be approved by Meta under the same names as in `packages/domain/messages.json`.

**Limits:** an SMS reply STOP is not read yet, it differs per service. BulkSMS and Clickatell do not tell us yet if an SMS arrived. If the server stops in the middle of sending, a message can stay on Waiting.

## Leaders, part 1
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| GoodX (SA) | [Automatic messages by SMS, email or WhatsApp with own texts](https://goodx.co.za/blog/dental-practice-management-software-sa/page/3/) | Better than ours today: centres cannot change texts yet, and we send fewer kinds |
| GoodX (SA) | [Reminders by SMS or email](https://goodx.co.za/home) | Ours come with the diary, part 2 |

We found no public page about going on by SMS when WhatsApp fails.

**Our score, own judgement, minimum 9:** connections without a developer 9, privacy of messages 9, look 9, going on by SMS 9 in tests and **not proven** with a real service, own texts of a centre **5, below our minimum**: add with the look of the centre in sprint 4.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Double booking | Never, the database refuses it | Allow it with a warning, as some leaders do. Can be asked for by the pilot centre |
| Times offered | Every 15 minutes inside the working hours, 10 minutes for services of 10 minutes | Any minute: more choice, more holes in the day |
| Who gets a freed time | A person sees who fits, longest waiting first, and offers or books it | The system offers and books alone: faster, planned after the pilot |
| Reminder | One, the day before, between 9 and 18, only with a yes | Several: more cost, more people say STOP |
| A visit that is moved or cancelled | A reason is needed, and it is in the log | No reason: nobody knows later why |

## Part 2
**Website:** diary per day and week with a column per doctor, a list on phones, numbers and two charts; book, move and cancel; the visit from booked to arrived, inside and done with one button; waiting list; hours, breaks, days away and rooms; visits in the file of the patient; the bill starts from the visit. **Care app:** diary, book, move, cancel, steps and the bill. Waiting list, hours and rooms are on the website only.

**Run it:** reminders need the scheduler, `php artisan schedule:work` or cron, next to the worker.

**Database:** rooms, work_hours, days_away, visits, waiting_list, all per centre.

**API v1, added:** diary of a day, form and booking, one visit, move, step, cancel.

**Limits:** no dragging in the diary. Patients cannot book or confirm by themselves yet. Days away do not move visits that are booked, the screen says how many there are. People without an appointment come with the queue in sprint 4. Public holidays are not known: use days away.

## Leaders, part 2
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| GoodX (SA) | Diaries for several doctors, waiting list, warning for double booking, states of a booking, automatic reminders | Same basics. We refuse the double booking instead of a warning |
| Cliniko | Picks people from the waiting list who fit the day and the doctor | Same, we also show who waits longest |
| Jane | After a cancellation it holds the time and writes to the people who fit, by itself | **Better than ours**: we need one tap by a person |

**Our score, own judgement, minimum 9:** no double booking 10, booking on a phone 9, look 9, days with charts 9, filling a freed time **8, below our minimum**: automatic offers after the pilot, when we know what centres want. Reminders 9 in tests and **not proven** with a real service.
