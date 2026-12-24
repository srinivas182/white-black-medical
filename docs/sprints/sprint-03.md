# Sprint 3: Messages, diary and online payment

Started 24 December 2026. Five parts, each its own pull request.

**Aim.** Book, remind and pay.

| Part | What | State |
|---|---|---|
| 1 | Messages by WhatsApp, SMS and email; connections in Settings for HQ and centres; list before going live | **Done** |
| 2 | Diary: doctors, rooms, move and cancel, waiting list, reminders | **Done** |
| 3 | Cash-up per person at the end of a shift | **Done** |
| 4 | Online payment straight to the centre, refund with approval | **Done**, with a test service |
| 5 | Packages and add-ons sold by HQ, invoice to the centre | **Done** |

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

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Whose drawer | One per person and shift | One per desk: nobody knows who made the mistake |
| Taking cash without a started drawer | The first cash opens one with R0 | Refuse it: a patient has to wait |
| What the person sees before counting | Not what should be there | Show it: people type the amount they see |
| Count | By note and coin. Each count is kept | Only a total: faster, more mistakes |
| A drawer that is right | Finished at once | Always a yes: more work for the owner |
| Who says yes to a difference | Owner or practice manager, never to the own drawer or own count. Only when nobody else can | Everybody for themselves: no protection |
| A payment that is undone | Goes out of the drawer it came into, until that one is finished. Then out of the drawer of who gives it back | Always today: old drawers never explain themselves |

## Part 3
**Website and care app:** start with cash for change, take cash as before, write down cash without a bill (milk, change from the bank), count, see the difference, count again or say why, yes or "count again" by the owner or practice manager. Then the amount for the safe, and the card total to compare with the slip of the card machine. History, cash per day, and drawers that were right per person. An owner can count for somebody who left. Finance sees all drawers and changes none.

**Database:** drawers, drawer_moves, drawer_counts, payments.drawer_id. A finished drawer, a count and a move cannot be changed, the database refuses it.

**API v1, added:** drawers, start, one drawer, move, count, reason, answer. Notes and coins per country stand in `packages/domain/countries.json`.

**Limits:** the page Bills still shows how much cash came in today for the whole centre, so a receptionist who works alone can work out the amount before counting. No list of what was brought to the bank. No limit for small differences: each one needs a yes. No report to print.

## Leaders, part 3
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| GoodX (SA) | [Cash register per user with a float, cash-up, and a report per session](https://learning.goodx.co.za/mod/page/view.php?id=4312) | Same basics. They have a report to print, we do not |
| Toast (restaurants) | [Count by note, hide the expected amount, a manager agrees above a limit](https://support.toasttab.com/en/article/Shift-Review-Overview?lang=en_US) | Same. Their limit for small differences is **better than ours** |
| Shopify | [Float carried over from the last shift](https://help.shopify.com/manual/sell-in-person/setup/register-shifts//), cash added and taken out | Same: we suggest the last float |

**Our score, own judgement, minimum 9:** protection against cheating 9, count on a phone 9, look 9, numbers and charts 9, bank and printing **7, below our minimum**: list of deposits and a report to print with the owner view in sprint 4. Easy to use is **not proven**, no receptionist has tried it.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Whose account | The own account of the centre. HQ has no card for it and cannot share one | HQ collects: not allowed by decision 0002 |
| Which service first | Paystack: open documents for start, check, refund and signed calls, and rand | Yoco, Ozow, Peach, PayFast: each is one more class and one entry in `connections.json` |
| Card number | Typed on the page of the service only | Own form: strict card rules for us, more risk |
| When is a bill paid | Only after we asked the service ourselves. A call or a browser is a reason to ask | Believe the signed call: one step less, but a stolen key is enough to fake a payment |
| A call that never comes | Every five minutes we ask about payments of the last day | Wait: the patient paid and the bill says open |
| Money for a bill that is paid already | Written down, and the bill says "Give back" | Refuse it: the money is there and nobody sees it |
| What the link shows | Centre, number of the bill, amount. No name, no service | More: the link can be read by somebody else |
| Refund | Reception asks, owner or practice manager says yes, back to the same card | By hand on the site of the service: not on the bill |

## Part 4
**Centre:** connect Paystack in Settings with a test that moves no money. On a bill: a code to scan, a link to copy, and the link in the message. The bill changes by itself when it is paid. Give back all or a part. **Patient:** a page with the name of the centre, one button, the page of the service, and "Paid. Thank you". No sign-in. **Care app:** code to scan, message with link, yes or no to a refund.

**Run it:** `payments:watch` runs every five minutes with the scheduler. The centre copies the webhook address from the card in Settings into its Paystack account.

**Database:** online_payments and refunds per centre. pay_links finds the centre of a link and holds only a fingerprint. `payments.received_by` can be empty now.

**API v1, added:** link to pay, answer to a refund, `online` on a bill, `refunds` in the overview. `/api/hooks/payments/...` is called by the service.

**Not proven:** no real service has been called. The calls follow the public documents of Paystack and are tested against answers we made up. No contract, no real money.

**Limits:** one service. The whole open amount only, no part payments online. Money that is given back opens the bill again: for a wrong bill, cancel it first. The fee of the service is not shown. No instalments. A payment that is disputed at the bank is not read.

**Closed in part 5:** a change of the payment account or the bank details needs two people and a waiting time. The logo on the payment page comes with the own look in sprint 4.

## Leaders, part 4
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| GoodX (SA) | [Link by SMS or email, paid through its patient portal](https://learning.goodx.co.za/mod/page/view.php?id=4023), [with Ozow and Peach](https://learning.goodx.co.za/mod/glossary/showentry.php?eid=4016) | They have two services that run today, **better than ours**. Our link needs no portal |
| CGM MEDEDI (SA) | [Link by SMS, and link and code on the statement](https://www.cgm.com/zaf_en/data/downloads/mededi/cgm-mededi-easy-payments.html) | Same. Our code is on the screen, **not on the printed bill yet** |

We found no public page of them about a refund with a yes inside the program.

**Our score, own judgement, minimum 9:** easy for the patient 9, privacy of the link 9, a payment is written once 9 in tests, refund with a yes 9 in tests, look 9, choice of services **6, below our minimum**: a second service when the owner has decided which one. All of it is **not proven** with a real service.

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| What is charged | Per doctor for Solo GP and Medical centre, per site, per bed. Other staff free. Add-ons per centre | Per user: a centre then shares sign-ins to save money |
| Prices | Set by HQ from a day on. Until then an example from `packages.json`, marked on every screen. No real invoice with an example | A price in the code |
| New price | 30 days of notice | At once: unfair |
| Add-on in the middle of a month | Opens at once, the rest of the month is free | Part-month sums: hard to explain |
| Stopping | Open until the month ends, nothing is deleted | At once |
| Who buys | The owner. The practice manager can ask | Everybody |
| First invoice | Only after HQ has chosen a first month with the centre | From the day of opening: the pilot would be billed |
| What HQ learns | The number of doctors | Names: not needed |
| A module that is not built | Shown as "Coming later", cannot be sold | Sell it early |
| Centre that pays late | Shown as late, nothing is closed | Close add-ons: **a decision of the owner is still open** |
| New account for patients' money | Yes by a second person, then 24 hours. Nobody else there: 72 hours. Everybody who can stop it gets a message. New keys are tested first | Only a password: not enough against a stolen sign-in |

## Part 5
**HQ:** prices and contents of packages, add-ons, first month and beds per centre, change of a package, invoices each morning or by a button, payments by bank transfer written down, undo, credit note, print, numbers and a chart. Super admin sets prices, finance handles invoices. **Centre:** the page Package with what is open, what can be added and for how much, the sum of the next month, invoices to print. A closed module disappears from the menu and is refused by the server, in the care app too.
**Protection of the account:** old account goes on until the change starts, each owner or practice manager can stop it until the last moment.

**Run it:** the scheduler makes invoices at 06:00 and starts agreed changes every five minutes.

**Database:** hq_prices, hq_package_modules, hq_company, centre_accounts, centre_addons, hq_invoices, hq_invoice_payments (HQ side, nothing about patients); money_changes and addon_wishes per centre. Invoices, payments and prices cannot be changed, the database refuses it.

**API v1:** nothing changed. `can` follows the package by itself.

**Limits:** centres pay HQ by bank transfer only, written down by hand. No reminder for a late invoice. No yearly price, no discount, no trial with an end day. HQ creates no new kind of package yet, it changes the four that exist. The bank details of HQ itself can be changed by one super admin. The very first payment account of a centre starts at once.

## Leaders, part 5
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Cliniko | [Price by number of practitioners, all functions in each step](https://pabau.com/blog/cliniko-pricing/) | Simpler to understand than packages with add-ons. We show the sum before anything is bought |
| Healthbridge (SA) | [No public prices, extras such as online booking and telehealth cost more](https://pabau.com/blog/healthbridge-pricing/), as a competitor writes | We show each price inside the app |
| GoodX (SA) | [Price by diary and user](https://www.capterra.co.za/software/1039417/goodx), as Capterra writes | Our staff who are not doctors are free |

**Our score, own judgement, minimum 9:** clear price before buying 9, fair rules 9, protection of the account 9, look 9, numbers and charts 9, collecting the money for HQ **7, below our minimum**: reminders and payment online to HQ come when the owner has a payment service. Real prices, VAT words and the agreement are **not proven**: owner, accountant and lawyer.

## Sprint 3 as a whole
**Finished when** a failed WhatsApp goes out by SMS within 2 minutes: true in tests, **not proven** with real services.

Below our minimum of 9 at the end of the sprint: own texts of a centre (5), choice of payment services (6), bank deposits and printing of the cash-up (7), collecting the money for HQ (7), filling a freed time by itself (8).
