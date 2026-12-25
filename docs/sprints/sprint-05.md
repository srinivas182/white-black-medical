# Sprint 5: Nurse, passport and shop window

Started 24 December 2026. Four parts, each its own pull request.

**Aim.** Care begins, and patients see their own records.

| Part | What | State |
|---|---|---|
| 1 | Nurse: vitals with trends, how urgent, treatment and items used, warning levels that stay off until a doctor approves them | **Done** |
| 2 | Health passport: one timeline with the source of each record, own medicines and allergies, papers by photo, birth date at the door | **Done** |
| 3 | Store: vendors, licences with their last day, products that HQ approves, a catalogue for centres | **Done** |
| 4 | Support: requests from centres, timed access with a yes from the centre, first Ask me | **Done** |

**Finished when** the warning levels are approved by the doctor adviser. **This needs a doctor. We cannot do it ourselves.**

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Who reads vitals | People who give care. Not the desk, not an owner or manager without a care role | Everybody in the centre |
| Warning levels | Off, until HQ writes down which doctor approved exactly these numbers. One changed number, and the approval is gone | On from the start: we would play doctor |
| Which draft | NEWS2 of the Royal College of Physicians, only the points of single values | The South African Triage Scale fits our country better, but its licence does not allow use in a product that is sold. We need a written yes from the authors |
| A total score | Never. We show single values | NEWS2 adds them up, for hospital wards in England |
| Children and pregnancy | No signs. The page says so. When pregnancy is not answered: also no signs | Use the levels for all: wrong and dangerous |
| Values that cannot be true | Stopped, for example 3,6 degrees. These limits only catch typing | A warning only |
| A big jump in weight (15%) | The page asks once more | Nothing: 28 in place of 82 changes a dose |
| Mistakes | A new line with a reason. The old one stays, crossed out, also in the database | Change the line |
| What was shown | The signs are kept with the values. A later approval does not change old ones | Worked out again each time: nobody knows what the nurse saw |
| Log | "Measured Sipho", never the values, because the desk can read the log of a file | With the values |
| Treatment and the bill | A treatment from the price list is on the bill of the visit, filled in for the desk to check | The desk asks the nurse |
| Files put together later | Lines are found through the old file, because they cannot be moved | Move them: the database refuses it |

## Part 1
**Care team (website and care app):** "Vitals and treatment" on the file and on the visit. Blood pressure, pulse, breaths, temperature, oxygen, blood sugar, pain, weight, height, awake, pregnant, a note, and a time when it was measured earlier. Newest values, a line over time with a table, all measurements. What the patient wrote before the visit stands above it, allergies first.

**How urgent:** the nurse changes the place in the queue next to the values. The computer never does.

**Treatment:** what was done, items with number and batch. A mistake is taken back with a reason.

**HQ:** Settings, Warning levels: the draft with source, limits and words, the form for the approval, and off again.

**Database:** vital_signs, treatments (per centre, protected, only added to, values locked), level_approvals (HQ, only added to).

**API v1, added:** `/patients/{id}/care`, `/vitals`, `/vitals/{set}/correct`, `/treatments`, `/urgency`. `can.care` at home of a centre.

**Limits:** taking back a treatment and more than one item per line are on the website only. Items are not taken from stock (sprint 9). No machines are connected. No levels for children. Bills made in the care app do not fill in the treatment yet. HQ types the approval from a paper: the system cannot check the signature.

**Not proven:** no nurse and no doctor has used it. No doctor has read the levels.

## Leaders, part 1
From public pages, 24 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| OpenMRS 3 | [Reference ranges by age for vitals, edit and delete](https://openmrs.atlassian.net/wiki/spaces/docs/pages/384696321/Release+Notes+3.4+2025-05) | Better than ours: ranges for children too. Ours never deletes |
| MediRecords | [History as list or line over time](https://support.medirecords.com/hc/en-us/articles/13421078102031) | The same |
| AxisCare | [Entry on the phone at home visits, checked, each change with name and time](https://axiscare.com/features/vital-signs/) | The same idea |
| VA Vitals | [Managers of a hospital set the limits for abnormal values](https://www.va.gov/vdl/documents/Clinical/Vitals_Measurements/vitl5_um.pdf) | Better than ours: each hospital its own. Ours are the same for all, with the name of the doctor |

**Our score, own judgement, minimum 9:** entering vitals 9, corrections and proof 9, line over time 9, treatment to the bill 9, look 9. Warning signs **5, below our minimum**: only a draft, off, nothing for children. How urgent **8**: a person decides without a tested scale. Machines **0**: not built.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| A phone number gets a new owner | Each new sign-in types a birth date, five tries a day. Closes threat 7 | Only the code by SMS: the next owner reads everything |
| What a patient reads of a centre | Visits, values, treatments with items. Not the note of the nurse. The page of the nurse says so | All notes: staff would write less honestly before a rule is agreed with doctors |
| Children from 12 years, and other adults | What a centre writes is not shown to another account, only what the family booked. The Children's Act lets a child from 12 agree to treatment alone | Parents read all until 18. **A health lawyer must confirm our choice** |
| Who sees the passport | Only the patient. Nothing goes to a centre. The form before a visit starts with the own medicines and allergies, and goes when the patient sends it | Open for all centres: that is a decision with consent, a code and a time limit, later |
| Do medicines fit together | We do not check, and say so | A checked list of medicines: a contract and a cost |
| Papers | Photos only, drawn again by us, locked, at most 60 for each person | PDF: needs a virus scan, comes with a service in Settings |
| Where papers are kept | A private disk that hosting chooses (`PLATFORM_PAPERS_DISK`), locked before they are written | In the database: too large |
| Day of a paper | Today where the day begins first. A phone in another land can be a day further than we are | Today in South Africa: a photo just after midnight in Mauritius was refused. Found by a test |

## Part 2
**Patient (website and app):** Passport in the menu. Four numbers, allergies, medicines (add, stopped, taken again, delete), a line over time from all centres with a table, and the story by month. Each line names who wrote it, where and when. Corrections are marked. Chips change the person and the kind of line.

**Papers:** take or choose a photo, name, kind and day. The photo is made smaller on the phone, so it goes over a slow line. The place where it was taken is removed.

**Door:** the birth date, once for each sign-in.

**Files:** papers and own lines are in the download under Privacy.

**Database:** own_records, papers (locked), door_open on the tokens of the apps.

**API v1, added:** `/me/door`, `/me/passport`, `/me/passport/records`, `/me/passport/papers`. The pages under `/me` answer 403 with the code `birth_date` until the door is open.

**Limits:** no PDF. No test results from laboratories (sprint 10) and no prescriptions (sprint 7). The newest 200 lines on the page, all of them in the download. A child of 12 cannot yet open an own account next to the family. Whoever has a new number of somebody else is stopped at the door, and needs support (part 4). The server must accept files of 8 MB (`upload_max_filesize`).

**Not proven:** the camera on a real phone. The preview in a browser only chooses files. No patient has used it.

**Error found and repaired:** questions to the database about "today" were two hours off, because Laravel sends a moment without its zone. Around midnight a visit, a drawer or a reminder could be counted on the wrong day. This was in sprints 2 to 5. Now each moment goes with its zone, in one place (`app/Database/ZonedPostgres.php`), with a test.

## Leaders, part 2
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Apple Health Records | [Collects records from many institutions. Institutions can register in the USA, Canada and the UK only](https://apple.com/healthcare/health-records/) | Far more hospitals than we have. Not for South Africa, and only on iPhone |
| myGC (GoodX) | [Allergies, operations and documents in one app, shared as the patient chooses](https://learning.goodx.co.za/mod/page/view.php?id=5045) | Better than ours: real sharing with doctors, PDF. Doctors outside GoodX are not connected |
| My Health Record, Australia | [Parents lose access when the child turns 14](https://www.digitalhealth.gov.au/1800MEDICAREapp/support/guide/view-and-manage-a-childs-record) | The same idea, a whole country. Ours from 12, after our own law |

**Our score, own judgement, minimum 9:** one story with sources 9, privacy and door 9, medicines and allergies 9, look 9. Papers **8**: no PDF, camera not tried on a real phone. Sharing with a doctor **5, below our minimum**: only through the form before a visit. How many centres are in it **0**: none yet.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| When may a vendor start | At once after sign-in: licences and products can be prepared while HQ checks the company | Wait for HQ first: days lost for both |
| Words and photos | Need a yes of HQ. While a change waits, centres see the approved words | Take the product out during a change: the vendor loses sales and stops correcting |
| Price and stock | Free at any time, each price change stays in the log | A yes for each price: always too late |
| Licences | Which class needs which licence stands per country in `packages/domain/store.json`. The day after the last day the products are hidden by themselves, and come back with the new licence | A person hides them: forgotten once is enough |
| Reminders | 60, 30 and 7 days before | |
| HQ reads one text and approves another | Not possible: the yes belongs to the words that were read | |
| HQ and own business | Nobody at HQ answers for a company they work for | |
| Company after the yes | Name and numbers are fixed. A change goes through HQ | Free: a checked company could turn into another one |
| What a vendor learns about centres | How often a product was opened. Not by whom | Names of centres: sales calls, and a hint about their work |
| Who sees the store in a centre | Owner, practice manager, stock, and people who give care | Everybody |
| Medicines | Not in the store | They need other licences and rules |

## Part 3
**Vendor (website, page `/sell`):** asks to join, first page with steps and looks per day, products with photos and facts, price and stock, licences with a photo, team with admins, company.

**HQ, new menu Store:** what waits, three checks for a vendor, licences to look up, a product as a centre will see it with what is different, licences that end, close a shop for now, how many products per group.

**Centre (website and care app):** search by the start of any word, groups, only in stock, four orders, product page with class, licence, price with VAT, delivery, returns, guarantee, similar products.

**Database:** vendors, vendor_members, vendor_licences, products, product_photos, product_views, vendor_activities (only added to).

**API v1, added:** `/centres/{centre}/store`, `/store/{product}`; `can.store` at home of a centre.

**Scheduler:** `licences:remind`, each morning. **Test systems:** `php artisan demo:shop {phone} {name} [--asking]`.

**Limits:** no buying yet (sprint 6). HQ makes no invoice for a vendor package yet, so there is no price for it. Photos only, no PDF and no video. No upload of many products at once. The most a product can cost is R1 000 000. A vendor without a company number cannot join. No ratings and no questions to a vendor. The store lies in each cell by itself: with a second cell the catalogue has to be copied.

**Not proven:** no vendor has used it. A lawyer has not read which class needs which licence. We cannot look up a licence at SAHPRA by machine: a person does it.

## Leaders, part 3
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Takealot | [A compliance team reads the licence of SAHPRA before the category opens. Products without a valid one are switched off](https://help.takealot.com/hc/en-us/articles/9618143180956-Regulatory-Product-Certification-Required) | The same idea. Ours goes by the last day alone, and centres see number and date |
| Amazon | [Devices on prescription only for sellers of its healthcare program](https://sellercentral.amazon.com/help/hub/reference/external/G200164650) | Buying, delivery and millions of products: far ahead of us |
| MedicYard, Nigeria | [Search, compare prices, order and follow the delivery, since September 2026](https://techcabal.com/2026/09/28/medicyard-launches-an-e-commerce-platform-for-medical-supplies-in-nigeria/) | Better than ours today: they sell already. We are inside the system that a centre works with all day |

The rule for licences: [SAHPRA, medical devices](https://sahpra.org.za/medical-devices), read on 25 December 2026.

**Our score, own judgement, minimum 9:** look and search 9, vendor start 9, checks and licences 9, clear answers to a vendor 9. Whole store **4, below our minimum**: nobody can buy yet. Many products at once **3**: one by one only.

## Answers of the owner, 25 December 2026
| Question | Answer | What was built |
|---|---|---|
| Prices of packages and add-ons | Start with standard prices, HQ can change them | The prices in `packages/domain` count on invoices now. HQ changes each one under Packages. When a centre pays already, a new price needs 30 days of notice |
| Company details | In the settings | HQ: Settings, Our company. Centre: Settings, Company on our invoices to you. Vendor: Company |
| A centre pays late | A warning, then only add-ons close. Never patient files | See below |
| Doctor adviser | For now Thabo helps with tests | "Only try them out" on test systems: levels can be on without a doctor, and every page says so. In production this yes counts for nothing. **For real patients a registered doctor is still needed** |

**Late payment.** An invoice is due after 14 days. The morning after, the owners get a warning with a date, 14 days later. Three days before that date they hear it again. On that date the add-ons close and the owners get a message. Payment written down: open again at once. HQ can give up to 60 days more. No warning, no closing: if the scheduler stood still, the centre only gets more time. Closed add-ons are not billed. Command: `invoices:remind`, each morning.

**Know this:** the packages Medical centre, Laboratory and Hospital have all modules inside, so nothing closes there. They get the warnings, and somebody has to call. The standard prices are our proposal, not checked with the market.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Where do people ask | In the product, next to fixed answers. The answer stays there, the SMS only says that it is there | E-mail or WhatsApp: copies outside, and a stranger with the phone reads along |
| Ask me | Fixed answers written by people, a search, a link to the page. Words about health bring the emergency numbers first | An AI service: a contract, costs, and it can invent. It can come later through Integrations |
| HQ looks into a centre | Only after a yes, one person of HQ, chosen parts, 1, 4 or 24 hours, only for reading, a bar on every page with Stop | Signing in as the owner, like others do: HQ would see everything, and the log would show the wrong name |
| What HQ can never ask for | Patient files, visits, bills, income, phone numbers, keys. They are not in the list, so no yes can open them | Leave it to the centre: people under stress say yes to everything |
| Who says yes | Owner or practice manager. They can open less than was asked | |
| Wrong birth date | A code of the desk, after they saw the ID. It works only when the name fits and the date is nearly right | HQ by phone: a voice proves nothing |
| New owner of a number | Seven days. Whoever still uses the pages stops it. Then an empty page. The old family is kept, but closed | Delete the old page: cannot be undone. Never: the new owner is stuck |

## Part 4
**Everybody (website, patient app, care app):** Ask me with search. Ask a person: topic, question, "we cannot work". The conversation, a red number when an answer is new, "it is solved". An ID number is sent back.

**HQ, new menu Help** (super admin, support, onboarding): who waits and how long, who cannot work comes first, the middle time to a first answer, topics, questions per day, answer, ask to look inside.

**Centre:** yes or no to a look, choose parts, the bar with Stop, a list of all looks. Each opened page is a line in Activity with the name of the person at HQ.

**Door of the patient:** "I cannot get in".

**Database:** help_requests, help_messages (only added to), support_looks. Words, names and phone numbers are locked.

**API v1, added:** `/me/help`, `/centres/{centre}/help`, `/me/door/code`.

**Limits:** no photo with a question. No opening hours and no promise of an answer time. Questions are not handed to one person of HQ. A yes to a look only on the website. The start for a new owner only on the website. HQ has no screen to give an old page back. The answers of Ask me are only in English.

**Not proven:** nobody has asked a real question. The seven days are our own choice: a lawyer has to look at it.

## Leaders, part 4
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Zendesk | [Off by default. An admin opens the account for a day up to a year, or without an end](https://support.zendesk.com/hc/en-us/articles/4408824477082-Granting-Zendesk-temporary-access-to-assume-your-account). [All admins get an e-mail](https://support.zendesk.com/hc/en-us/articles/4408830808474/comments/6169129589914) | Their help desk itself is far ahead: hand-over, answer times, many languages. Our look inside is narrower: parts, hours, one person |
| MediRecords, Australia | [A tick box lets support in for as long as it is ticked. Screen sharing too](https://support.medirecords.com/hc/en-us/articles/360000418295) | Ours ends by itself. They have a phone line and screen sharing, we do not |
| GoodX, South Africa | [Free click-and-learn courses for each role](https://courses.goodx.co.za/) | Better than ours: we have answers, no lessons |

**Our score, own judgement, minimum 9:** look inside with a yes 9, asking and reading an answer 9, door 9. Ask me **7, below our minimum**: short list, one language, it does not understand sentences. Help desk of HQ **7**: no hand-over and no promised time. Training **2**: no lessons yet.
