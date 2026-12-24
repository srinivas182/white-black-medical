# Sprint 0: Prepare

24 December 2026. Code and documents are done. Tests with people and outside contracts are open.

**Aim.** Everyone knows what we build, with whom, and by which rules.

| Part | Done | Open |
|---|---|---|
| 0A Design kit and patient test | Shared colours, flower, tiles, charts, tables, steps, messages, menu; clickable patient screens; test script | Test with 5 patients |
| 0B Clinic test at the pilot | Clickable reception, nurse, doctor and owner screens, working together as one visit; questions for the workflow | Test with 5 staff, agree the workflow |
| 0C Money and store rules | Decision: money goes straight to the tenant; price, VAT, store and return rules as drafts | Quotes, accountant, lawyer |
| 0D Code home and safety plan | Repository, automatic checks, separation proof, cells and keys, threats, environments plan | AWS account, approval of cells |

## Leaders
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do well | Gap we use |
|---|---|---|
| GoodX (SA) | Diary, patient app with booking, check-in by tablet or face | Calls and payment links cost extra. [Source](https://learning.goodx.co.za/mod/book/tool/print/index.php?id=8023) |
| Healthbridge (SA) | Billing; bought the AI note tool Nora in 2026 | Percentage pricing, according to a [competitor](https://pabau.com/blog/pabau-vs-healthbridge/) |
| athenahealth (US) | Self check-in with card on file, AI for the front desk. [Source](https://www.athenahealth.com/resources/blog/athenaone-summer-2026-release) | Made for American insurance |
| Semble (UK) | Booking, records, forms | A reviewer finds the new data page [harder to use](https://www.getapp.com/communication-software/a/semble/) |
| Practo Ray (IN) | Simple for small clinics, video | Less suited to large groups, according to a [competitor](https://www.zoho.com/healthcare/resources/guides/best-practice-management-software-2026.html?src=dd) |

## Our score
Our own judgement of what sprint 0 contains. Minimum is 9.

| Area | Score | Why |
|---|---|---|
| Look and one style for all roles | 9 | Every screen from the same parts |
| Numbers, charts, tables | 9 | Four numbers first, each chart also as a table, readable by keyboard |
| Phone first | 9 | Checked at 340, 390, 1280 and 1440 px, also with large text |
| Readable for everyone | 9 | Automatic WCAG 2.2 AA check on every screen. No test with a screen reader user yet |
| Separation of centres | 9 | 12 tests, but on test tables only |
| Easy to use | **7 until tested** | No patient or staff member has used it yet |
| Real features against the leaders | **1** | These are test screens. Leaders run real clinics today |

**Better than the leaders, by design:** one style for all roles, the next job always on top, one main button, plain words, money straight to the centre, a table behind every chart. **Not yet:** AI notes, claims, video, signed prescriptions.

## Needs before sprint 1
1. Pilot centre and dates for 5 patients and 5 staff
2. Yes or no to cells (`docs/decisions/0003`)
3. Expo account in the name of the joint venture
4. Final logo (the current one is a placeholder)
