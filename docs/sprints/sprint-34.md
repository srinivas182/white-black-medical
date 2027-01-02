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

## 34B to 34D: real people instead of drawings (asked and approved by the owner, 2 January 2027)

- 63 photos in `apps/web/public/site/photos` (large and small), listed in `packages/domain/photos.json`: what is seen, who took it as far as it is known, the page it is from, and the point that always stays visible.
- Website: a person and one of our screens on the landing page and on the six pages for a kind of reader. The pictures under links show the same.
- Posts: 88 challenges with a photo in four layouts, 66 solutions with a photo and a real screen. 66 tips keep the drawings. Never the same photo twice next to each other.
- HQ chooses the photo of a post, or a drawing, in the library. A second person agrees, as before.
- In a list only the small photos are loaded, so it stays light on a phone. If a photo does not load, the drawing stands in.

**Rules for photos.** Nobody looks ill. Nobody seems to recommend us: no praise beside a face. No hurtful or doubtful words about a person beside a face. No faces made by a computer. No logos of other firms.

**Not proven.** Free sites do not promise that the person in the photo agreed. Before paid advertising: photos with a signed release, or our own from the pilot clinic.
