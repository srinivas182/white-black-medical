# Store and returns

Draft. A lawyer must check rules 5 to 8 against consumer and medical device law.

1. A vendor buys a package from HQ, proves its licences, and HQ approves the vendor and each product.
2. The clinic pays the vendor directly. HQ takes no commission.
3. One order per vendor. Three vendors in the basket are three orders, shown on one page.
4. The vendor accepts within its promised time. If not, the clinic is told and can cancel for free.
5. Unopened and not special-made: return within the time the vendor shows before purchase.
6. Broken, wrong or late: the vendor collects and pays the way back.
7. Opened sterile goods, medicines and special-made items do not come back, unless they are faulty or recalled.
8. The refund goes from the vendor to the clinic, by the way it was paid.
9. No answer from the vendor in 3 working days: HQ steps in as referee. HQ can pause the vendor, but cannot take or refund money.
10. Recall: the batch number finds every buyer, and each gets a message at once.

## What the app does today (25 December 2026)
Rules 1 to 4, 8 and 9 are built. Rule 5 uses the days that stood in the store on the day of the order. Rule 6: broken, wrong and missing within 30 days (broken like a fault), a fault during the guarantee and at least 6 months. Rule 7 is only said, a person has to check it. Rule 10 is built (sprint 6, part 4): the vendor, or HQ when the vendor does not do it, calls back one batch or all. An order without a batch counts as "maybe". **For the lawyer:** the days for faults, late delivery, opened sterile goods, and what it means when HQ decides.

## After the sale (26 December 2026)
11. Goods that come back are fetched with a code, looked at, and then solved. Money is never held until the vendor has looked: the vendor may be faster.
12. A returned thing goes back on the shelf only when it was never opened, never cold, and we know its batch.
13. A loan machine stays the property of the vendor. Normal wear: the vendor. Wrong use, loss, theft: the centre, up to the value that it agreed to. No rent. **A lawyer must read these words** (`packages/domain/machines.json`).
14. A machine leaves a centre clean and without data of patients. X-ray machines do not leave this way.
15. A quote is never above the store price. A yes makes the order. HQ takes nothing.

