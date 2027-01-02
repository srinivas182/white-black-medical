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

## 32C: Share and Earn library (built, 2 January 2027)
**What the leaders do.** They give agents ready posts and short links. Their gaps: the posts praise the product, nobody sees which post works, and a picture without a link brings nothing.

**What we built**
- 220 posts in `packages/domain/share-library.json`: 20 for each of 10 kinds of readers and 20 for everybody. Each begins with a pain of the day and ends with a question. No prices, no numbers of success, no words of customers, nothing for patients. A test keeps watch.
- WhatsApp with one tap. Facebook, LinkedIn, X, email and SMS too. Facebook and LinkedIn take only the link, so the words are copied first and the page says so.
- A picture of each post, as a post or for a status, with the address of the agent on it. It is drawn on the phone of the agent. Nothing is uploaded.
- Each link carries the post and the place, so agents and HQ see which post works best in 30 days.
- A chat that draws a small picture under a link gets a headline and a picture (`public/site/share`, made by `scripts/share-pictures.mjs`).
- HQ changes, adds and takes off posts under Agents. Another person always agrees.

**Not here yet.** Posting by itself at a set time: each network needs an own agreement and a check of our app. Posts are in English only. The number of likes and comments stays with the networks.

## 32D: everybody can share, and new pictures (built, 2 January 2027)
Asked by the owner after seeing the first pictures: they looked plain, each should be unique, and every role should share.

**What we built**
- **Every post has an own picture.** People, things, backgrounds and 14 sets of colours are drawn by our own code (`resources/js/kit/scenes.ts`, `sharing.tsx`). No photo, no bought drawing. Three kinds: a challenge of the day, a solution (today and with us), and three tips.
- **The library shows the pictures themselves.** Filter by reader and by kind.
- **One tap to share.** On a phone the own apps open with picture, words and link. On a computer WhatsApp, LinkedIn, X, email and SMS open with the post in them (corrected 2 January, after the owner showed that another project of his does it: LinkedIn takes the whole post through `feed/?shareActive=true&text=`). Facebook makes the post out of the link: picture, headline and words of this very post stand in its card (`public/site/share/<key>.jpg`, made by `scripts/share-pictures.mjs`). The words are copied too, for the line above the card.
- **Share and earn for every role.** In the menu of staff, vendors, partners, ambulance, employers and patients. The name is known, one yes to the rules gives the link, and Back leads to work again. Posts for the own kind of work come first. Money and the bank account still need a second check.
- **People of HQ cannot earn.** They decide about the percentages.
- **A plan from the start:** 10, 4, 2, 1 and 1 percent of package money without VAT, as long as the centre pays (`agents.json`, `start`). HQ changes it with a second person.

**The person always presses Post.** Facebook lets no program write on a personal wall without that, since 2018. LinkedIn would allow it after connecting the account, with an app that the owner registers. That is a later step.

**Found on the way:** the closed test site also refused Facebook, LinkedIn and X, so a shared link had no picture there. Now they get the headline and the picture of a shared post, and nothing else (`deploy/test/Caddyfile`, looked after by `look.sh`).

**Our rating:** first pictures 5 for looks, 7 for content, 6 for ease. Now 9, 9 and 9.
**Not proven:** no agent has used it, and we do not know yet which posts people open.
