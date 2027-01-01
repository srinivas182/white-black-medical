# Sprint 32: the website with pages and news, then agents, then Share and Earn

Approved by the owner on 1 January 2027, in this order.

## 32A: pages and news
1. **Eleven pages** instead of one: home, a page for each kind of reader (doctors, centres, laboratories, hospitals, shops, patients), prices, switch, safety and news. `packages/domain/website.json` says which parts stand on which page. One part can stand on several pages, and is written once.
2. **The same editor and the same rule:** HQ chooses a page, changes words, colours and order, and a second person puts all changes online together. Older versions still come back.
3. **News, one piece a day if HQ likes.** The plan shows the next 14 days and which ones are empty. A piece comes online by itself on its day, without a timer: the page simply asks which day it is in the country.
4. **Two people here too.** An agreed piece cannot be changed quietly. Whoever wants to change it takes it off first. Its address stays, so a shared link works again afterwards.
5. **14 prepared drafts** in `packages/domain/news.json`. No numbers, no promises, no medical advice. HQ reads each one before it is used.
6. **The words of a piece are never code.** Empty line, `## ` and `- ` are all that counts.

| | Leaders | Here |
|---|---|---|
| News | A separate blog program with an own sign-in | Inside HQ, with a plan and a second person |
| Words for each reader | One text for all, or a request for a demo | A page for each, with the trouble of today beside the answer |
| Prices | Often "ask for a quote" | An own page with a counter |

**Not proven:** no doctor has judged the texts. Search engines see nothing until we go live, and then the pages have to be written by the server too.

**Score (our own):** pages 9.3, news 9.2.

## 32B: agents (built, 2 January 2027)
**What the leaders do.** Programs for affiliates give a link, count clicks and pay a part of each sale. Their gaps: many pay for recruiting, count robots as visitors, and show the buyer nothing about the money.

**What we built**
- `/agents` on the website, `/agents/begin` to join after sign-in. Free, with five short rules.
- Own link `/a/CODE` with a mark for where it stood (`w=whatsapp`). A day counts views, people and requests. Nothing of the visitor is kept. Programs that only draw a picture of a link, and own clicks, do not count.
- The practice reads the name of the agent and that there is a commission, and can leave the agent out.
- One plan for all agents: a percentage for each level. Written by one person of HQ, agreed by another. 5 levels are open, 6 to 10 are locked (`packages/domain/agents.json`). All levels together never more than 100%. The first plan may begin this month, each later one next month at the earliest.
- A commission only from an invoice of a centre that is fully paid, without VAT. An invoice that is taken back comes off the next paper. Nothing for an own practice, also not for the one of an agent above.
- Papers: one person writes them (for all agents with one tap), another one pays at the bank and ticks them. A new bank account waits 3 days. Only people who handle invoices see the full account.
- Stopped agents keep what they earned. The agents above go on.

**Not here yet.** No message to the agent when a centre opens or money is sent. No tax papers. The percentages: HQ types them. No own pages in the phone app, the website works on the phone.

## 32C: Share and Earn library (after that)
10 kinds of readers with 20 templates each, and 20 for everybody.
