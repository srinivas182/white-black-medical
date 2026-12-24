# Sprint 1: Accounts and centres

Approved 24 December 2026. Built in three parts, each its own pull request.

**Aim.** People and centres can sign in, and every centre is separate.

| Part | What | State |
|---|---|---|
| 1 | Separate centres, sign-in, family, team and roles, activity log, HQ opens centres (website) | **Done** |
| 2 | Services, prices, VAT, cash or medical aid price per service (website) | **Done** |
| 3 | Patient app and care app: base and sign-in, API for the apps | **Done**, still to test on real phones |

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

## Part 2
**For people:** a list of services with one tap to start; a cash price and a medical aid price; a price that starts on a later day by itself; an own price for one doctor; change all prices by a percentage with an exact preview; VAT on or off per centre and per service. Everyone in the centre sees the prices, only the owner and practice manager change them.

**Database, new tables:** vat_settings, services, service_prices. The database refuses a price for the service of another centre.

**Rules in one place:** VAT rates, VAT number and time zone come from `packages/domain/countries.json`, not from the code. Money is whole cents. Prices of past days cannot change.

**Open**
- An accountant confirms the VAT rules (`docs/rules/prices-and-vat.md`).
- Medical aid codes per service come with claims (sprint 14).
- Prices per scheme come with claims. Today there is one medical aid price.

## Part 3
**For people:** a patient app (sign in, add the family) and a care app (sign in, second step, choose the workplace, My day, prices of today with search). Same look, words and rules as the website.

**API v1:** sign-in, people, places, second step, centre home and prices. A token per phone, stored in the safe of the phone, only a hash on the server, ends after 90 days or with sign-out. For work the second step is asked again after 12 hours. Rules are shared with the website, not written twice: `Family`, `Workplaces`, `CentreHome`, `CentreDoor`.

**Database:** one new table, personal_access_tokens.

**Packages:** `packages/api` (talks to the server), `packages/mobile` (screens parts), `apps/patient`, `apps/care`.

**Speed:** only used icons are loaded, which took the browser build from 3.6 MB to 1.2 MB. The phone bundle is 2.8 MB.

**Checked:** server tests, tests of the API package, both apps in a phone-sized browser against the real API, and the iPhone and Android bundles are built on every change. **Not checked: a real phone.** That needs the Expo account.

**Open**
- Team and changes of prices on the phone: in the website for now.
- App icons, start picture and store texts: with the final logo.
- The addresses in `eas.json` are placeholders until hosting exists.

## Leaders
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Gap we use |
|---|---|---|
| GoodX (SA) | Patient portal by app and website, check-in by face or tablet | [Several features cost extra](https://learning.goodx.co.za/mod/book/tool/print/index.php?id=8023) |
| Healthbridge (SA) | Virtual waiting room, digital files, family check for new patients | One family under one phone number across centres: not found on its pages |
| athenahealth (US) | [Self check-in, AI at the front desk](https://www.athenahealth.com/resources/blog/athenaone-summer-2026-release) | Made for the US |
| Price changes | Leaders keep price lists too; we could not see on their public pages how they work | Planned prices, preview and history in plain words |
| Semble (UK) | Access rights per person, activity dashboard | We show the log in plain sentences to the owner |

## Our score
Our own judgement. Minimum is 9.

| Area | Score | Why |
|---|---|---|
| Separation of centres | 9 | Database rule, own key, tests that try to break in. Outside security test is in sprint 12 |
| Sign-in and safety | 9 | No passwords, two steps for staff. Passkeys and new device warning are missing |
| Modern look, KPIs, charts, tables | 9 | Real numbers from the database |
| Phone first | 9 on the website, **8 for the apps** | Apps were not on a real phone yet |
| Easy to use | **7 until tested** | No real person has used it yet |
| Prices | 9 | Exact sums with tests; preview before a change. Accountant has not checked the rules |
| Features against the leaders | **2** | Accounts, teams, prices and the base of two apps only |
