# Sprint 4: A full day at reception

Started 24 December 2026. Four parts, each its own pull request.

**Aim.** The front desk can run a normal day.

| Part | What | State |
|---|---|---|
| 1 | Patient books, moves and cancels on the website and in the patient app; settings for online booking; form before the visit; a safe link between a patient account and a file | **Done** |
| 2 | Check-in and queue: numbers on screen and phone, urgent people first, people without an appointment, rooms live | **Done** |
| 3 | Owner view: income in one look, bank deposits, limit for small differences, cash-up report to print | **Done** |
| 4 | Own look and own texts of a centre: logo, name, colour with contrast check, logo on the payment page, texts checked for words that name an illness | **Done** |

**Finished when** a cash-up takes less than 5 minutes with an exact result, and a practice day of 40 patients runs with real reception staff. The second needs the pilot centre.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| What a phone number opens | Nothing. A booking starts a new file that says "Check who this is" | Find the old file by phone number: whoever has the phone sees the file |
| What a stranger learns | Nothing. The screen never says that a file exists, also with the right name, birth date and ID number | "We know you already": tells who is a patient here |
| Who puts files together | The desk, with the ID in the hand. It cannot be taken back, so the screen asks twice | By itself when the ID number is the same: somebody may type the number of another person |
| Seeing visits that the desk booked | Only with a code of 8 numbers from the desk, 15 minutes, once, and the birth date must fit | After the ID check: somebody else may have booked in that name |
| Visits of another adult in the family | Only what was booked in this account, also with a code | All: a visit can be a secret |
| How many visits | 1 before the ID check, 4 after it | No limit: made-up names fill the diary |
| Changing | Up to a time that the centre sets. After that the page shows the phone number | Always: nobody can take the freed time |
| Who reads the form | Doctor and nurse. The desk sees only that it is there. Each reading is in the log | Everybody |
| An empty answer | "Left empty. Please ask." | "None": dangerous with allergies |
| A bill | Only after the ID check, because a bill stays with its file | At once |

## Part 1
**Patient (website and app):** find a centre by name or town, book for the family, move, cancel with a reason, tell about allergies and medicines, see visits at all centres, connect a file with a code. The emergency numbers stand above the form.

**Centre:** Diary, Online booking: who, what, how long before, how far ahead, desk phone, numbers and chart. On the file: "Who is this?", code for the app, take out of the app.

**Database:** online_booking and visit_forms (per centre, protected), booking_places, care_links and connect_codes (directory, no names), patients.unchecked, typed_id, merged_into, visits.link_id, services.online.

**API v1, added:** `/me/visits`, `/me/book`, `/me/connect`. A visit in the care app also has `online`, `unchecked` and `form`.

**Limits:** patients cannot join the waiting list themselves. Paying when booking is not built. Reviews and a map of centres are not built.

**Not proven:** real patients, real phones, how often people come when they booked online.

## Leaders, part 1
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| GoodX myGC (SA) | [Online booking types, days ahead and hours before cancelling per practice](https://learning.goodx.co.za/mod/page/view.php?id=4080) | The same settings. Theirs also has telemedicine and theatre bookings |
| GoodX myGC (SA) | [Forms that the patient signs in the app](https://learning.goodx.co.za/mod/glossary/view.php?g=20) | Better than ours: we have no signed forms yet |
| Cliniko | [Minimum notice for cancelling, from none to nine days](https://help.cliniko.com/en/articles/1023945-let-patients-cancel-their-appointments) | Ours goes to 48 hours |
| NHS App (UK) | [Book and cancel at the own GP](https://www.nhs.uk/nhs-app/help/appointments/gp-surgery-appointments/), up to 16 weeks ahead | It can add a visit to the calendar of the phone. We cannot yet |

**Our score, own judgement, minimum 9:** booking, moving and cancelling 9, safe link to the file 9, settings of the centre 9, look 9, form before the visit **8**: fixed questions, no signature. Finding a centre **7**: name and town only, no map and no distance.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| What the television shows | Numbers and rooms | Names: some systems offer it, but the whole room then knows who is a patient |
| How a television is connected | It shows 6 letters, the desk types them. Only fingerprints are kept | A long secret address: hard to type on a remote control, easy to pass on |
| Whose turn | Booked time. Up to 10 minutes late keeps it, after that the time of arrival. Without an appointment: time of arrival | Only by arrival: a booking is worth nothing |
| Who is urgent | A person decides in three steps and types a reason. It is in the log | The computer: not allowed to judge. A nurse with vitals and approved levels comes in sprint 5 |
| Numbers | One row per day and centre, given by the database lock | One row per doctor: two people with number 4 |
| Not there when called | Keeps the number, waits behind the others | Out of the queue |
| Without an appointment | A visit that takes no time in the diary | A booked slot: blocks times for others |
| Check-in on the phone | Only on the day, 90 minutes before until 10 minutes after, with 4 numbers from the waiting room, and only after an ID check | By location: needs more data of the patient |
| How long to wait | "About", rounded up to 5 minutes | An exact time that is wrong |
| Live | Each screen asks again every 4 to 10 seconds | Open connections: more servers to run. Later, when the load asks for it |

## Part 2
**Desk and care team (website and care app):** queue with the next person on top, call into a free room, call again, not there, done, urgent with a reason, rooms with time inside, four numbers, people and waiting time per hour. "Is here now" on the file of a patient gives a number. The care app now has "Who is this?" and the code for the app of the patient. Prices moved there to My day, because five menus fit under a thumb.

**Waiting room:** `/screen` on any television or tablet. A voice says the number after one tap.

**Patient (website and app):** check in, own number, people before, about how long, and the room when called.

**Module:** Check-in and queue is built. In Medical centre, Laboratory and Hospital it is in the package, Solo GP can add it. The price is an example.

**Database:** queue_places (per centre, protected), waiting_screens (directory, no patients), visits.walk_in. The rule against double visits leaves out people without an appointment.

**API v1, added:** `/queue`, `/patients/{id}/walk-in`, `/patients/{id}/check`, `/patients/{id}/code`, `/me/visits/{link}/{id}/arrive`.

**Limits:** no paper tickets, no message by SMS when it is nearly your turn, the voice speaks English only, the queue needs internet.

**Not proven:** a real waiting room, a real television, how good the estimate is, load of many centres at once.

## Leaders, part 2
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Yezza | [Calls by name or number, voice, television, printed tickets, inside the clinic system](https://yezza.com/clinic-management-system/queue) | The same idea. They print tickets, we do not. We never show names |
| Qminder | [Check-in at a kiosk, by phone or web, with alerts by SMS](https://www.qminder.com/blog/queue-management/25-plus-best-patient-queueing-software/) | Better than ours: alerts by SMS |
| Wavetec | [From booking to a rating after the visit, check-in on WhatsApp](https://www.wavetec.com/industries/healthcare/laboratories) | Better than ours: WhatsApp and ratings |
| South African Triage Scale | [Colours with target times, from at once to 4 hours](https://pmc.ncbi.nlm.nih.gov/articles/PMC6400395/table/pone.0213362.t001) | A nurse uses it with vitals. Ours is only "can this person wait?". Sprint 5, with a doctor adviser |

**Our score, own judgement, minimum 9:** queue for the team 9, television 9, urgent first 9 as a hand-over from the desk, privacy in the waiting room 9, look 9, check-in on the phone **8**: no message when it is nearly your turn. Without internet **3**: planned for the offline work.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| What is income | Received (money that came in). Billed stands next to it, never added to it | Billed only: looks good, but nobody can pay salaries with it |
| Compared with | The same number of days before: 1 to 14 April with 1 to 14 March | The whole month before: the first days always look bad |
| By doctor | The doctor on the bill, by money received | By money billed: a doctor whose patients do not pay looks the same |
| By service | Billed, because a payment is for a whole bill | Splitting each payment over services: a guess |
| What is in the safe | Worked out from counted drawers and what was written down after that. A count sets it right | Typed by hand each day |
| Deposits | Number of the slip, and somebody else looks for it on the bank statement. After 3 days a warning | Only written down: a deposit that never arrived is not seen |
| Mistakes | A second line. The first stays, also in the database | Change the line |
| Small differences | The owner sets a limit, R100 at most, 0 at the start. A reason is enough, for the own drawer, 3 times in 30 days | No limit on how often: R20 a day is R600 a month |
| Who sees it | Owner, practice manager and finance | Everybody at the desk |

## Part 3
**Income:** today, this week, this month. Received next to the same days before, line day by day, by way of payment, doctor and service. Open bills by age and by who owes, the five oldest to ask about.

**Safe and bank:** what should be in the safe, deposits with slip, seen at the bank, count, take out, put in, undo.

**Cash-up:** limit for small differences, and the whole day on one paper with room for two names.

**Care app:** the short income view, from My day. Safe and paper are on the website.

**Demo:** `php artisan demo:centre {phone} --history` makes bills of the last months, always the same ones.

**Database:** safe_moves and bank_checks (per centre, protected, only added to), bill_settings.small_difference_cents.

**API v1, added:** `/income`. A drawer also has `may.finish`.

**Limits:** no costs and no profit, no export to accounting software yet, no reading of bank statements, no statement for the tax office. The cash for change is counted as staying in the drawer.

**Not proven:** real cash, a real bank, a centre with years of bills, and nobody has checked the sums as an accountant.

## Leaders, part 3
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Cliniko | [Revenue over any period, for the clinic or a practitioner, open invoices, expenses](https://www.cliniko.com/features/reporting/) | Better than ours: any dates, and expenses. We show three periods, next to the days before |
| GoodX (SA) | [Cash-up without seeing the expected amount, with sign-off](https://goodx.co.za/?p=472) | The same idea. We found no public page of theirs about deposits seen at the bank |
| Healthbridge (SA) | [Dashboards for money, care and work](https://healthbridge.co.za/?p=2427) | Better than ours: also claims. Ours come with claims |

**Our score, own judgement, minimum 9:** income in one look 9, safe and bank 9, small differences 9, paper of the day 9, look 9. Accounting **5, below our minimum**: no costs, no own dates, no export. Medical aid money is only as good as what is typed, until claims are built.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Names | Three: registered (bills, "registered as" on the payment page), the name people see, a short one for messages | One name: "Hope HIV Centre" would then stand in every SMS |
| Who may read logo, name and colour | Everybody, they are public. Only the centre itself can write its line, the database refuses the rest | Protected like files: then no payment page or search could show them |
| Where the logo is kept | In the database, drawn again as PNG, at most 640 by 320 | On a disk: needs a shared disk for many servers. Easy to move later, the address stays |
| SVG | Refused: it can hold a program | Cleaning it: never sure |
| Colour | One. We make the lighter and darker ones from it, always 4.5 to 1 or more | Two or three free colours: easily unreadable |
| A colour that is too light | Not saved. The page offers the same colour, a bit darker | Changed silently: the centre wonders why |
| Which texts | 7 texts to patients. Sign-in code, invitations and warnings about money stay ours | All: a warning about money could be weakened |
| Blanks | Each one of the standard text, exactly once | Free: a reminder without a time |
| Links | Only the one we put in | Free links: people learn to tap anything |
| WhatsApp | Always the text that Meta approved | Own texts there: each one needs approval at Meta |
| What was sent | Kept with the message. A later change does not change the outbox | Shown with the text of today: a wrong history |

## Part 4
**Your look** (Settings, only the owner): logo, name, name in messages, colour, with a live picture of the payment page, television and bill. It is used on the menu, payment page, bill, cash-up paper, television and when a patient books. The care app and the patient app show the logo.

**Own message texts** (Settings, only the owner): 7 texts, blanks to tap, how the patient reads it, how many SMS it costs, back to the standard text.

**The check for words:** `packages/domain/private-words.json`, English, Afrikaans, isiZulu, isiXhosa and Sesotho. A help, not a proof.

**Database:** centre_looks (directory, everybody reads, only the own centre writes), message_texts (per centre, protected), messages.own_text.

**API v1, added:** `look` at home of a centre and at booking, `logo` at places to book.

**Demo:** `php artisan demo:centre {phone} --look`.

**Limits:** the apps show the logo, not the colour. No own web address. No emails to patients yet, so no own look there. Own texts in one language per centre. Places to choose after sign-in show the registered name.

**Not proven:** speakers of the languages have not read the word list. No real SMS was sent. No real logo of a centre was tried.

## Leaders, part 4
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Jane | [Logo and colours for booking page, account and emails](https://jane.app/guide/branding-your-online-booking-page) | Better than ours: emails too |
| Cliniko | [Free SMS texts with many blanks, a text per kind of visit](https://help.cliniko.com/en/articles/1023870-set-up-sms-appointment-reminders) | Better than ours: more blanks, more texts, when to send |
| GoodX (SA) | [Own SMS texts in many parts of the system](https://learning.goodx.co.za/mod/page/view.php?id=580), [kiosk with logo and colours](https://goodx.co.za/?p=472) | They have a kiosk, we have a television |

**Our score, own judgement, minimum 9:** logo, name and colour on the website 9, easy to read 9, checked texts 9, look 9. Own look in the apps **7**: logo only. Freedom in texts **7**: 7 texts, no text per kind of visit. WhatsApp in own words **4**: needs approval at Meta.

## Sprint 4 as a whole
A patient books, checks in with a number, is called by the television, pays, and the owner sees the money until it is at the bank. All of it in the look of the centre.

| Goal | State |
|---|---|
| A cash-up with an exact result | Built and tested. The 5 minutes are not measured with real staff |
| A day of 40 patients with real reception staff | **Open.** Needs the pilot centre |

**Below 9 after this sprint:** without internet 3, WhatsApp in own words 4, accounting 5, finding a centre 7, look in the apps 7, freedom in texts 7, form before the visit 8, check-in on the phone 8.
