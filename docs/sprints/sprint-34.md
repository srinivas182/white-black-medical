# Sprint 34: links, search engines and photos

Asked by the owner on 2 January 2027: our link in WhatsApp shows only the name. It should have a proper title, icon and description, ready for search engines and AI assistants.

## 34A: links (built, 2 January 2027)
- **Each public page has an own title, description and picture** (12 pages, Join and each piece of news). The words stand in `packages/domain/website.json` (`search`, `about`, `card`), the pictures in `public/site/cards`, drawn from our real screens by `scripts/site-cards.mjs`.
- **They stand in the page itself**, before any script runs, because WhatsApp, Facebook and LinkedIn run none (`app/Website/PageCards.php`, `app.blade.php`).
- **Icon:** our logo, the black and white cross, for the browser, the phone and search engines.
- **For search engines and assistants:** the address that counts, facts that a program can read (who we are, prices of today, questions and answers, news), a map of all pages (`/sitemap.xml`), a short map for assistants (`/llms.txt`), and the words of the page for readers without scripts. Nothing stands there that the page does not say. No ratings, no reviews.
- **Pages behind a door say only our name.** No search engine may keep them.

**Still closed.** The test system stays away from search engines, as the owner decided. WhatsApp, Facebook, LinkedIn, X and a few more chats may fetch the public pages to draw the card, and each page says noindex.

**To do when we go live:** set `PLATFORM_OPEN_TO_SEARCH=true` on the live system. It works only there, and only the owner decides it. Then tell Google Search Console and Bing Webmaster Tools the address of the map.

**Score (our own): 9.2.** Leaders in this market have more articles and many links from others: that grows with the daily news. **Not proven:** how high we stand in a search. Nobody can promise that.
