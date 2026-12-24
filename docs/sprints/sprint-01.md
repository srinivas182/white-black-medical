# Sprint 1: Accounts and centres

Approved 24 December 2026. Built in three parts, each its own pull request.

**Aim.** People and centres can sign in, and every centre is separate.

| Part | What | State |
|---|---|---|
| 1 | Separate centres, sign-in, family, team and roles, activity log, HQ opens centres (website) | **Done** |
| 2 | Services, prices, VAT, cash or medical aid price per service (website) | Next |
| 3 | Patient app and care app: base and sign-in, API for the apps | After part 2 |

Discounts with approval move to sprint 2, because they need a bill.

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Sign-in | Phone number and one-time code, no password | Password: forgotten, reused, stolen |
| Second step for staff | Authenticator app, 8 recovery codes | SMS again: same phone, weak against number theft. Passkeys: later, as an extra |
| Where the centre is checked | In the database, on every row | Only in the code: one forgotten filter leaks data |
| Roles | From one shared file, limited by the package | Free roles per centre: later |

## Part 1
**For people:** sign in with a code; add family; choose a workplace; invite, change roles, stop access; see who did what. HQ opens a centre with a package and an owner, and cannot look inside.

**Database, new tables:** accounts, people, sign_in_codes, centres, workplaces, hq_members, staff_members, activities, hq_activities. All changes can be undone.

**API:** none yet, comes with part 3.

**Safety:** phone numbers, names and birth dates are stored locked; codes only as a hash; five tries per code; access ends at the next click; the log can only grow; a failed step saves nothing.

**Speed:** a page inside a centre needs one short transaction. No load test yet, planned in sprint 12.

**Risks**
- The sign-in code shows on the screen in test systems. No SMS service is connected until sprint 3, so no real person can sign in before that. In production the app refuses to do it.
- AWS KMS must be connected before the first real centre.
- An invitation does not end by itself yet (sprint 2).

## Leaders
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Gap we use |
|---|---|---|
| GoodX (SA) | Patient portal by app and website, check-in by face or tablet | [Several features cost extra](https://learning.goodx.co.za/mod/book/tool/print/index.php?id=8023) |
| Healthbridge (SA) | Virtual waiting room, digital files, family check for new patients | One family under one phone number across centres: not found on its pages |
| athenahealth (US) | [Self check-in, AI at the front desk](https://www.athenahealth.com/resources/blog/athenaone-summer-2026-release) | Made for the US |
| Semble (UK) | Access rights per person, activity dashboard | We show the log in plain sentences to the owner |

## Our score
Our own judgement. Minimum is 9.

| Area | Score | Why |
|---|---|---|
| Separation of centres | 9 | Database rule, own key, tests that try to break in. Outside security test is in sprint 12 |
| Sign-in and safety | 9 | No passwords, two steps for staff. Passkeys and new device warning are missing |
| Modern look, KPIs, charts, tables | 9 | Real numbers from the database |
| Phone first | 9 | Whole flow tested at 390 px, plus 340 px and two desktop sizes |
| Easy to use | **7 until tested** | No real person has used it yet |
| Features against the leaders | **2** | Accounts and teams only |
