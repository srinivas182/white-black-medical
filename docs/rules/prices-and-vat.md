# Prices and VAT

Draft, built in sprint 1. An accountant must confirm before the first real bill.

1. Money is stored in whole cents with its currency. Never in decimals.
2. Each centre sets its own prices per service, per doctor, for cash and for medical aid, from a start date. Old bills keep the old price.
3. A price is shown including VAT. The bill shows the VAT part when the tenant is registered.
4. VAT is a setting of the tenant (registered or not, number) and of each service or product (standard, zero, exempt). It is never fixed in the code.
5. South Africa today: standard rate 15%, and registration is compulsory above R2.3 million of taxable sales in 12 months (since 1 April 2026). Source: sars.gov.za. Rates live in the country settings with a start date.
6. VAT is worked out per line, rounded half up to a cent, then added.
7. A discount needs a reason. Above the limit set by the owner, it needs approval.
8. A finished bill is never changed. A mistake is corrected with a credit note.

**Ask the accountant:** which medical services carry VAT for a registered doctor, how medical aid and cash bills must look, and how long papers are kept.
