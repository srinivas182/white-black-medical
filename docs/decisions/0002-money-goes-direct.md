# 0002: Money goes straight to the tenant

Status: agreed 24 December 2026

**Decision.** The platform is a SaaS. HQ charges tenants for packages and add-ons, nothing else. No split payments, no commission.

| Who pays | Who receives | How |
|---|---|---|
| Patient | Centre or doctor | Card, cash, bank transfer, medical aid, into their own account |
| Clinic buying equipment | Vendor | Straight to the vendor |
| Centre, doctor, hospital, laboratory, vendor | HQ | Package and add-ons |

**What this means for the build**
- Each tenant connects its **own** payment account, or shows its own bank details. Its name and logo are on the payment page, the invoice and the receipt.
- A basket with items of three vendors becomes three orders and three payments.
- Refunds go from the tenant's own account. HQ cannot refund for a tenant.
- HQ sees that an order is paid, but never holds the money.
- Changing bank details needs two people and a waiting time, because this is a common fraud.
- Package payments to HQ and tenant payments use separate code paths and separate keys.

**Better than splitting.** HQ holds no money of others, so there are fewer legal duties, no payouts to run and simpler refunds. **Price of this choice:** each tenant opens its own account with a payment service, so sign-up must guide them. HQ earns nothing from store turnover, so the vendor package price must cover the store.

## Payment services to compare
Choose at least two, so a centre is not tied to one. Ask each for a written quote before sprint 3.

| Service | Known | Ask |
|---|---|---|
| Paystack | API for cards in rand | Can a platform help open accounts for thousands of tenants? |
| Peach Payments | Works in South Africa, Kenya and Mauritius; fast payouts | Monthly cost for a small practice |
| Ozow | Instant EFT | Refunds, limits |
| Yoco | Online and card machines | Can our reception screen start the card machine? |

Score each on: tenant opens an account alone, time to open, fees for a R520 visit, card machine, instant EFT, refunds through the API, test system, other African countries. **No fees are written here, because we have no quotes yet.**

Bank transfer needs no service: the invoice shows the tenant's bank details and a reference, and staff mark it as paid. Automatic matching comes in sprint 17.

## Partners (30 December 2026, waits for the owner)

Part 30C can count a fee for a company that brings centres. It comes only out of what a centre has paid to HQ for its package, never out of money of patients or of the store. The switch `partners` stays off until the owner has said yes and a lawyer has read the agreement.

## Agents (1 January 2027, decided by the owner)

Agents get a commission from HQ, on up to 5 levels. The lawyer of the owner has agreed to 5 levels. It comes only from package money that a centre has really paid to HQ. Joining is free and nobody earns for recruiting. Agents never bring patients. HQ types the percentages, and a second person agrees. More than 5 levels need a new yes of a lawyer.

2 January 2027, by the owner: there is a plan from the start (10, 4, 2, 1 and 1 percent, as long as the centre pays), and HQ can change it with a second person. Everybody who signs in can share and earn, except people of HQ, because they decide about the percentages.
