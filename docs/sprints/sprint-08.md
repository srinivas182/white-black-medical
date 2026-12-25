# Sprint 8: The solo doctor, AI notes, delivery and own steps

Started 25 December 2026. Four parts, each its own pull request.

**Aim.** One doctor alone can run an online practice, notes are written faster, goods arrive with proof, and a centre builds its own steps.

| Part | What | State |
|---|---|---|
| 1 | My hours, available now, visits paid ahead (solo GP) | **Done** |
| 2 | AI notes: speak, draft, check, sign. Templates by specialty. The clinical associate asks the doctor | Next |
| 3 | Delivery app: pick and pack with scan, route and proof of delivery, set up and certificate | Waiting |
| 4 | Workflow builder: move and add steps, locked safety steps, rules for signature, time, place and photo | Waiting |

**Finished when** doctors accept AI drafts with light changes in 8 of 10 notes. **From others:** a decision of the owner where AI may process health data, and developer accounts for both app stores.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Hours for online visits | An own table, next to the working hours. A switch says if the normal hours count too | A mark on the working hours: the program before this one would then book people into a closed building |
| Lower price for a chat | An own service with its own price and only "Only write". So there is one price book | A price per way: a second price book |
| "Available now" must be true | It ends at the chosen time, after 10 minutes without work on the screen, and when nobody comes in 15 minutes. It pauses during a visit and before the next one | A switch that stays on until somebody thinks of it |
| Two patients tap at once | One after the other. The second is asked to choose a time | A queue without an end |
| Nobody comes | The visit is cancelled, costs nothing, the patient gets a message | The patient waits |
| How many visits in a package | A number, 2 to 12. Never "as often as you like" | A fixed fee per month: that looks like a medical scheme, see the law |
| A lower price for paying ahead | **No.** The normal price. The HPCSA says the fee is the same however a patient pays | 10% off: usual in other countries |
| Last day | None | Three years, the least the law allows for vouchers |
| Giving back | What is left, at any time, without a reason, at the price paid | Only with a reason |
| Who may use it | One named patient | The family: then each of them sees the visits of the others |
| Doctor leaves | The package belongs to the centre, any doctor can do the visit. Service stops: the page says "give back" | Bound to one doctor |
| What counts | Only a visit that is done. Not cancelled, not missed, not when the line broke. A person taps "Take it from the package" | By itself when booked |
| Not paid in full | Cannot be used | Used in part |
| The money before the visit | Shown as "belongs to patients, not income yet", with the advice to keep it apart | Counted as income |
| VAT | At the sale, on the bill. Given back: a credit note with the VAT. **The accountant has to say if this is right** | At each visit |
| May it be sold at all | **Closed for all, until HQ ticks that a lawyer and the accountant said yes in writing** | Open, with a warning |

## Part 1
**Doctor (website), Online > My hours:** times per day, "same from Monday to Friday", normal hours yes or no, ways to talk per service, price, free times of the next 7 days, visits per week. One button: "I am available now", for 30 minutes to 4 hours. In the care app the same button.

**Patient (website and app):** "Free now" at the centre, name and price of the doctor, "Go in now", then straight to the waiting room. Under Visits: "Visits paid ahead" to buy, see each use, and ask for the rest.

**Centre, Bills > Paid ahead:** what belongs to patients, visits not used, who has what, who wants money back, what is sold. Sell from the file of a patient, take a visit from it on the page of the visit, also in the care app.

**Bill:** the sale is a normal bill, so there is no second bill for the visit. Giving back makes a credit note for the rest. Money given back by hand stands on the bill.

**Two switches (updates `my-hours` and `visit-packages`).** Off: online visits in the normal hours as before. Packages that were bought stay usable and can be given back.

**Database, only added:** online_hours, online_doctors, package_offers, patient_packages, package_uses; services.ways, visits.at_once, booking_places.now_until.

**API v1, added:** `/me/packages…`, `/centres/{centre}/online/now`, `/centres/{centre}/visits/{visit}/package`; `now` in booking, `ways` and `paidAhead` in the room, `ahead` in my visits.

**Found and repaired while testing:** a refused time wiped everything typed in the hours; a key of the frame had the same name as a list on the page; a patient who had paid ahead still read a price before the online visit.

**Limits:** the doctor learns by SMS and on the screen that somebody came in, no push message yet (sprint 11). Without a message service only the screen says it. A package holds one kind of visit. Medical aid cannot pay for one. Nobody is told by itself after three years, the page shows it. If a centre closes, HQ has to see to the refunds by hand: a list for that is missing. Cash refunds are written down by the centre, we cannot check them. No waiting line behind the first patient.

**Not proven:** no doctor and no patient has used it. No lawyer and no accountant has read it. All money was play money.

## The law, for part 1
Read on 25 December 2026. **A health lawyer and the accountant have to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| A paid voucher is good until it is used up, or for three years or longer if so agreed | [Consumer Protection Act, section 63](https://www.acts.co.za/consumer-protection/63_prepaid_certificates_credits_and_vouchers) | No last day |
| Money for services more than 25 business days ahead stays the consumer's. Closing: 40 business days' notice, money back within 5 | [Section 64](https://shop.acts.co.za/consumer-protection-act-2008/64_prepaid_services_and_access_to_service_facilities.php) | Shown as money of patients. Closing: by hand |
| Money of a consumer is not treated as the own | [Section 65](https://source.acts.co.za/consumer-protection-act-2008/65_supplier_to_hold_and_account_for_consumer_s_property.php) | Never in our hands. The centre reads: keep it apart |
| Taking on a risk for a premium is the business of a medical scheme. The Council stopped prepaid GP vouchers of a large insurer in 2020; the court refused the Council's request in 2023 without saying if vouchers are allowed | [Government news](https://www.sanews.gov.za/index.ph%70/node/66187), [Moonstone](https://www.moonstone.co.za/high-court-rules-on-regulators-bid-to-stop-prepaid-healthcare-vouchers/) | Counted visits of one practice, at the normal price, the rest given back: no risk is taken on. **This is the main question for the lawyer** |
| The same fee however a patient pays, and an account that shows each service | [HPCSA](https://www.hpcsa-blogs.co.za/?p=2072) | No discount for paying ahead |
| VAT when a voucher for one named service is sold | [Cliffe Dekker Hofmeyr](https://www.cliffedekkerhofmeyr.com/en/news/publications/2021/Tax/tax-and-exchange-control-alert-22-january-vat-and-vouchers-a-recent-high-court-decision.html) | VAT at the sale |

## Leaders, part 1
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Jane App, Canada | [Packages paid ahead, with last days and refunds in part](https://jane.app/guide/selling-and-redeeming-a-package), [online for the own profile](https://jane.app/guide/online-packages-sales-beta) | Ahead: many kinds in one package, memberships, years of use. We: no last day, and the patient asks for the rest with two taps |
| RecoMed, South Africa | ["Available today", booked at once](https://recomed.co.za/virtual/newlands/?offset=300) | Ahead: many doctors in one place. We: this minute, straight into the waiting room, and it ends by itself |
| Intercare, South Africa | [The next free doctor online](https://www.intercare.co.za/find?page=57) | They have a team, so nearly always somebody. With us the patient sees who it is and the price |
| Udok, South Africa | [Express queue](https://www.itweb.co.za/office/udok/content/P3gQ2MGAl2xvnRD1) | Ahead: a queue over many doctors |

**Our score, own judgement, minimum 9:** own hours 9, available now 9 by rule and test, ways and prices 9, paying ahead for the patient 9, giving back 9, look 9. Paying ahead as a whole **7, below our minimum**, until lawyer and accountant have said yes. A free doctor at any time **3**: that needs many doctors, not a program.
