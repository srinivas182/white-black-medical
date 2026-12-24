# Prices and VAT

Draft, prices built in sprint 1, bills in sprint 2. An accountant must confirm before the first real bill.

1. Money is stored in whole cents with its currency. Never in decimals.
2. Each centre sets its own prices per service, per doctor, for cash and for medical aid, from a start date. Old bills keep the old price.
3. A price is shown including VAT. The bill shows the VAT part when the tenant is registered.
4. VAT is a setting of the tenant (registered or not, number) and of each service or product (standard, zero, exempt). It is never fixed in the code.
5. South Africa today: standard rate 15%, and registration is compulsory above R2.3 million of taxable sales in 12 months (since 1 April 2026). Source: sars.gov.za. Rates live in the country settings with a start date.
6. VAT is worked out per line, rounded half up to a cent, then added.
7. A discount needs a reason and is spread over the lines, so the VAT per line stays right. Above the limit set by the owner (0% at the start) the owner or practice manager says yes first. No bill exists before that.
8. A finished bill is never changed, also not in the database. A mistake is corrected with a credit note for the whole bill, and a new bill.
9. A payment is only written down: cash, card, bank transfer or medical aid. A wrong payment, or money given back, gets a second line below zero. Online payments are written by the payment service only, after we asked it. Cash always belongs to the drawer of a person.
10. A bill with VAT shows the words Tax invoice, the name, address and VAT number of the centre. Above R5 000 it also needs the address of the patient ([SARS](https://www.sars.gov.za/businesses-and-employers/tax-invoices/)). The limit is in the country settings.
11. Bill numbers and receipt numbers run per centre, without gaps. Credit notes share the row of the bills.

**Ask the accountant:** which medical services carry VAT for a registered doctor, how medical aid and cash bills must look, and how long papers are kept.
