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

## 32B: agents (next)
Joining is free. Commission comes only from package money that a centre has really paid to HQ, and nobody earns for recruiting. The lawyer of the owner has agreed to 5 levels. HQ types the percentages later. More than 5 levels stay locked. Agents never bring patients.

## 32C: Share and Earn library (after that)
10 kinds of readers with 20 templates each, and 20 for everybody.
