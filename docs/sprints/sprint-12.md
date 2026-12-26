# Sprint 12: Pilot of wave 1

Started 26 December 2026. Five parts, each its own pull request. **There is no pilot centre and no native speaker yet.** We build our side and write down what is missing.

| Part | What | State |
|---|---|---|
| 1 | Languages for patients, checked by native speakers. Screen reader and keyboard | **Done on our side. isiZulu is a first try that nobody has checked** |
| 2 | Fixes for the clinic, what went wrong and what we learned, infection watch (role 19) | **Done. Closed until a quality lead has read the words** |
| 3 | Money tests: bank and cash match, refunds, returns, vendors (role 8) | **Done with made-up money. Ten real days are missing, there is no pilot centre** |
| 4 | Security and load test, putting a backup back (role 9) | **Done on our own machine. A test by an outside company is missing, and there is no hosting yet** |
| 5 | Pathologist: sign with words, urgent result confirmed, normal ones in groups (role 32) | **Done on our side. No pathologist has read it** |

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Who writes the isiZulu | We made a first try of 189 short texts. **A native speaker reads each one before a patient sees it** | A translation service while the page loads: nobody has read it |
| Words about health, consent, sharing, online visits | **Two different** native speakers | One |
| A text that is missing | Stays English, word by word | Hide the page |
| When patients can choose a language | When every text of sign-in, home and visits is checked (362 texts) | From the first text on |
| Which pages | Patients only: website, app, messages. Staff stay English | All at once: 5 to 10 times as many texts |
| Where the choice is kept | With the account, so it goes along to another phone | On the phone only |
| Test systems | Show the first try, and say so on the page | |
| Own texts of a centre | Win over our translation | |
| WhatsApp | **Stays English.** Meta approves every text in every language | |
| Approve | One text at a time, no "approve all" | Faster, and nobody has read them |
| A translator works in Excel | A table goes out and comes back. All that comes back is a draft | Work on the page only |
| Place where patients report a wrong word | Help, with the topic "A word is wrong or not in my language" | A new page |

## Part 1 in short
**Patient, website and app:** choice on the sign-in page and at home, each language in its own word. SMS and the sign-in code too. The app keeps the texts and opens in the language without internet.
**HQ, Languages** (super admin, onboarding and training): texts per place, missing, not checked, one of two, checked. Write, "was read" with the name of the native speaker, take back, table for a translator, per week, who read them.
**For everybody:** "Skip the menu" as the first stop of the keyboard. After a change of page the keyboard and the voice start at the new heading.
**Checked by machine:** 13 pages of a patient on four sizes of screen, with normal and large text, no movement, every button with a name, WCAG 2.2 AA rules of axe.

**How it works for developers:** a text of a page for patients stands in t`...`, a text of a list goes through `say()`. Then run `pnpm --filter @bwm/domain words`. A test fails when the list is old.
**Switch:** `languages`. It belongs to a person, so it works for all patients as soon as the first centres have it. Off: all is English, nothing is lost.
**Database, only added:** word_texts, word_events, `accounts.language`. **API v1, added:** `/words`, `/words/{lang}`, `/me/language`, `language` at sign-in. **Demo:** `demo:languages`.

**Limits:** staff pages, bills, prescriptions and other papers are English. What a doctor writes is never translated. Some sentences are put together from two texts, and that can be clumsy in isiZulu. No plural forms. Dates have the order of English. isiXhosa and Afrikaans are empty. The page `/start` and the public pages are English.

**Not proven:** **no native speaker has read one word. No person with a screen reader has used it**, and a machine finds only a part of the problems. No real SMS in isiZulu.

## The law and the rules, for part 1
Read on 26 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Tell the patient in a language that the patient understands, where possible, and think of how well somebody reads (National Health Act, section 6) | [Section 6](https://www.acts.co.za/national_health/6__user_to_have_full_knowledge.php) | This helps. **It does not replace the talk with the doctor** |
| USA: a person has to review a machine translation of critical text. Not a law here, a good rule | [45 CFR 92.201](https://www.ecfr.gov/current/title-45/subtitle-A/subchapter-A/part-92/subpart-C/section-92.201) | Stricter for health and consent: two people |
| isiZulu is the language spoken most at home, 24.4% | [Statistics South Africa](https://www.statssa.gov.za/?p=18173) | The first one |
| WhatsApp has isiZulu and Afrikaans for templates | [Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/supported-languages/) | Later, with approval |

**To ask:** is a yes to consent good when the person read it in isiZulu and the lawyer wrote it in English? Which text counts?

## Leaders, part 1
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [MomConnect](https://www.itu.int/net4/wsis/stocktaking/Prizes/2026/Details/17720121703313989), South Africa | 11 official languages, more than 5 million mothers | **Far ahead: real languages, real people** |
| [Epic MyChart](https://apps.apple.com/mt/app/mychart/id382952264) | 13 languages in the store, none of South Africa | Ahead in number and use |
| [Kena Health](https://www.itweb.co.za/content/G98Yd7LGlQDvX2PD), South Africa | English only when that article was written, others planned | We did not find newer news |
| [Hospitals in the USA](https://www.healthday.com/healthpro-news/health-technology/three-in-10-hospitals-offer-patient-portal-access-in-english-only) | About three in ten have a sign-in page in English only | Why ours begins at the sign-in |

**Our score, own judgement, minimum 9:** nobody reads an unchecked text on the live system 9, two people for health words 9, way for a translator 9, choice 9, keyboard and page structure 9, look 9. **Below our minimum:** isiZulu that is ready **1**, other languages **0**, WhatsApp in a language **0**, tested by a person with a screen reader **0**.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Where reports of mistakes stand | Stay under Safety, as before. New next to them: the reason, seen before, a task with a person, a lesson | A second place for the same thing |
| Reasons | Eight about the work and one "something else". None about a person | A free text: then nobody can count |
| Closing a report | Not while a task for it is open | A warning only |
| Did it help? | The lead is asked 30 days after a task is done (our choice) | Believe it |
| Lessons | For everybody who works there. The lead sees how many have read it, **not who** | A list of names: then people tick without reading |
| Clean hands | The five moments of the WHO. Moments and cleaned hands are counted, **never who** | Names: people behave for the list, and stop telling |
| Lists for rounds | The centre writes its own. Two short examples to start | A copy of the inspection tool: it changes, and it is not ours |
| Which infections | **We deliver no list.** The centre writes its own, and ticks that it looked at the official one | A list of ours: it would be wrong one day, and it looks like medical advice |
| More than usual | From 2 in 14 days on (the centre can change it), and more than twice the usual of the 12 weeks before | Statistics for hospitals: too few people in a clinic |
| Reporting to the authority | A time and a reminder. **A person does it on the page of the NICD** | Send it: we have no agreement, and a mistake would be ours |
| Who sees names | The care team. The quality lead sees the number of the file | Everybody with the page |
| Colleagues who are ill | Counted without a name | |

## Part 2 in short
**Clinic fixes:** the therapist gets a message when it hurts at home (325). Midwives and doctors get one for a sign of danger that cannot wait (398). No message says about whom.
**Quality, for everybody:** tasks for me, lessons to read. **Lead** (owner, practice manager, quality lead): all tasks, lists, reasons, what is most often not fine, percent per month. **Rounds:** yes, no, not here; or counting hands with the thumb.
**Infections:** who, since when, sure or not, from here or outside, keep apart (stands in the file for the care team), to report, over. A warning when there are more than usual, with a task and an end.
**A report under Safety:** why it could happen, the same reason before, who changes something, tell the team.

**Switch:** `quality`. Off: the pages are closed, Safety goes on as before.
**Database, only added:** quality_lists, quality_rounds, quality_tasks, lessons, lesson_reads, infection_kinds, infections, infection_alarms, `incidents.causes`. **Messages, added:** care_now, task_given. **Demo:** `demo:centre ... --quality=PHONE` (phone of a quality lead).

**Limits:** website only, not in the care app. No photos on a round. No papers of the steriliser, only a list. Laboratory results do not fill the list of infections. Nobody is told who shared a room. A free word can still name somebody. The number of a task is not on "My day". Still open from before: a health call with nobody chosen sends no message (420), allergies from own steps (240), and the rights of a hygienist (329).

**Not proven:** no quality lead or nurse has used it. No real infection was followed. Our rule for "more than usual" is simple and has not been tested against real numbers.

## The law and the rules, for part 2
Read on 26 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Notifiable conditions: the first group within 24 hours, the second within 7 days. Whoever makes the diagnosis reports it | [Regulation 13](https://source.acts.co.za/national-health-act-2003/n1434_13__notification_and_rep.php) | The centre chooses the time from the official list. Reminder, late, who did it |
| A health establishment keeps the risk of outbreaks and infection low, with places to wash hands | [Norms and standards, 8](https://www.acts.co.za/national_health/n67_8__infection_prevention_an) | Rounds and the list |
| Health information is special personal information (POPIA, sections 26 to 32) | Known to us, not read again today | Few people see names, notes are locked |

**To ask:** how long may the list of infections be kept? May a quality lead who gives no care see the number of a file? Does the OHSC accept rounds that are kept like this?

## Leaders, part 2
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [RLDatix](https://rldatix.com/en-mea/), also for Africa | Reports, risks, and [outbreaks with contact tracing](https://rldatix.com/en-uke/products/infection) | **Far ahead: laboratory feeds, contacts, thousands of hospitals** |
| [SafetyCulture](https://safetyculture.com/checklists/infection-control-audits/) | Thousands of ready checklists, actions, an app | **Ahead: photos, signature, ready lists.** Not joined to the patient file |
| WHO [observation form](https://depts.washington.edu/edgh/app-ipc/web/project-resources/SSI/hh_observation_form.pdf) | Moments and actions on paper | Same idea, the sum is made by itself |

**Our score, own judgement, minimum 9:** from a report to a change that is checked 9, lessons without names 9, rounds 9, privacy of infections 9, reminder to report 9, look 9. **Below our minimum:** outbreak work (contacts, rooms, laboratory) **2**, care app **0**, photos **0**, used by a quality lead **0**.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Where the check stands | A page under Finance for the centre, a page under Invoices for HQ | A report by e-mail: then nobody has the next step at hand |
| What a line needs | An amount, a person, a day and a next step | Only a red number |
| When a line goes away | When it is solved, or when **somebody else** wrote down what was found. The amount never changes | A button "all good" |
| Who may write that | Everybody with Finance, but not the person who wrote the money down. A practice of one person may do it alone | The owner only |
| When a payment is missing at the bank | 7 days after it, and only for days that a file of the bank covers (our choice) | At once: then half of the list is wrong |
| Money that was paid by card and goes back in cash | Possible with a reason, and somebody else looks at it | Forbidden: then nobody writes it down |
| A bill of a vendor that is paid in parts | The rest stays open. Never more than the bill | Only whole bills, as before |
| Several bills, one transfer | All open bills of one vendor, less what went back, are suggested together. A person taps | Match it without a person |
| Paid twice? | Same amount, same name, within 10 days. We ask, we do not claim | Block it: we do not see the bank before it is paid |
| A drawer with less than its cash for change | The safe goes down by that amount, because it is filled up from there. **This changes an earlier rule of ours** | As before: count it as zero, and the safe is wrong |
| Money that HQ gets twice | Written down with a tick, then "give back" | Refused, as before: then the money stood nowhere |

## Part 3 in short
**Money check of a centre:** green or not, seven parts (drawers, safe, payments at the bank, lines of the bank, money given back, vendors and costs, the sums), how much of the money was seen, days with exact cash one after the other, a list to print and a file for the accountant without names of patients.
**Money check of HQ:** centres without an invoice, money to give back, written down twice, late with its age, numbers without holes, and a table per month for the tax report. HQ earns only with packages and add-ons.
**A made-up month with known answers** runs as a test: 10 days of cash and cards, a fee, a deposit, a medical aid, rent, an order with torn goods. It has to be green to the cent. Then **ten mistakes** are put in, and each has to be found with its amount and person.

## Mistakes that we found in our own program
| Mistake | What could happen | Now |
|---|---|---|
| Money given back in cash **and** online for the same bill | The patient gets it twice | Never more than the centre holds, over all ways |
| The centre paid between asking and the yes of the vendor | "Taken off what is to pay", and the money of the centre was gone | The vendor has to give it back |
| Goods went back after the order was a cost | Costs and VAT too high | One tap makes a cost with a minus |
| Goods came off before paying | The cost was the full price, and no line of the bank fitted | The cost is what is really paid |
| A payment was undone although the bank shows it | The bank had money that no bill knew | Not possible while it is matched |
| A payment undone on a later day | The two lines of the bank fitted to nothing | Both can be matched |
| A drawer with less than its cash for change | The safe showed too much | Counted right |
| HQ: paid, then taken back, older than six months | It was gone from the list of open invoices | Stays until it went back |
| HQ: sums on the page counted at most 2,000 invoices | Too low with many centres | Counted over all |
| HQ: a centre paid twice | It could not be written down | Written down, then given back |

**Switch:** `money_check` (needs `finance`). Off: the pages are closed, a bill is paid in one piece again, no question for another way. The mistakes above stay fixed.
**Database, only added:** money_answers, `centre_costs.return_id`, `centre_costs.less`. One rule is looser: a cost may stand on several lines of the bank. **Demo:** `demo:centre ... --finance=`.

**Limits:** we are not connected to a bank, so a file that is missing or changed hides things. What nobody wrote down and the bank does not show (cash that never got a bill) is not found. Two mistakes that cancel each other are not found. The VAT in goods that went back is shared out evenly over the order. An order that was paid and then cancelled is not in the costs, so its two lines are written down as "something else". **HQ makes no invoices for vendors yet, only for centres.** HQ has no file of its own bank, payments are typed in. Not in the care app.

**Not proven:** **no real cash-up, no real bank file, no real refund. The goal "exact cash-up 10 days in a row" is reached only by a made-up centre in a test.** No accountant has looked at it.

## The law and the rules, for part 3
Read on 26 December 2026. An accountant and a lawyer have to check our reading.

| Rule | Where | What we did |
|---|---|---|
| Keep records five years after the return was sent, longer while it is late or in dispute | [SARS](https://www.sars.gov.za/businesses-and-employers/small-businesses-taxpayers/starting-a-business-and-tax/record-keeping/) | Nothing about money can be deleted |
| Electronic records outside South Africa need a yes of SARS | Same page | One more reason for servers in Cape Town |
| Goods that go back need a credit note, and the buyer lowers the VAT that it takes back (VAT Act, section 21) | [SARS note 56](https://www.sars.gov.za/lapd-intr-in-2012-56-recipient-created-tax-invoices-credit-debit-notes), [ruling 65](https://www.sars.gov.za/legal-intr-r-bgr-65-value-added-tax-treatment-of-rounding-difference-in-cash-transactions) | A cost with a minus and its VAT. The number of the credit note stands on it |
| Broken goods within six months: the buyer chooses repair, new or money (Consumer Protection Act, section 56) | [Comment of a law firm](https://www.cliffedekkerhofmeyr.com/en/news/publications/2026/South-Africa/Corporate-Commercial/corporate-commercial-15-april-the-rights-of-consumers-to-safe-good-quality-goods-and-the-case-of-avura-motors) | As built in sprint 9. **To ask: does it protect a big centre as a buyer?** |
| Money of a card goes back to the same card | [American Express, South Africa](https://www.americanexpress.com/content/dam/amex/za/network/documents/Amex_Fraud%20eBrochure_V14.pdf) | Another way needs a reason and a second person. **The contract of the card machine counts** |

## Leaders, part 3
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Xero](https://www.xero.com/za/accounting-software/reconcile-bank-transactions), South Africa | Connected to the bank, rules, matches by itself | **Far ahead: the bank comes by itself.** We saw no cash drawers and no patient bills on that page |
| [QuickBooks](https://quickbooks.intuit.com/learn-support/en-us/help-article/statement-reconciliation/fix-issues-end-reconciliation-quickbooks-online/L3mZimyAb_US_en_US) | Compares with the statement, help pages for what does not fit | Ahead in accounting. The search for a difference is a list of steps for the person |
| [GoodX](https://goodx.co.za/?p=472), South Africa | Cash-up without showing the amount, a manager signs, electronic remittances of medical aids | **Ahead: remittances of medical aids.** We found no page that joins drawer, bank and vendor |

**Our score, own judgement, minimum 9:** finds what does not fit 9, next step and person 9, money given back 9, vendors 9, HQ invoices 9, look 9. **Below our minimum:** joined to a bank **0**, remittances of medical aids **0** (sprint 14), invoices for vendors **0**, used with real money **0**.

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Who tests the security | We, with each change, and **an outside company before the first real patient** | Only one of them |
| A new page without a door | Stops the build | A person looks |
| What the browser remembers | Locked, the key goes away with signing out | Remember nothing: slower on bad internet |
| Load test | Our own machine, 300 made-up centres, one of them very big | A rented cloud: costs money |
| Compare after putting back | Rows **and** all amounts of money | Rows only |
| Erased people in an old backup | A list of numbers without names beside the backups | Never put back old backups |
| Clock after a breach | 1 hour, 24 hours, 72 hours, 30 days. **Our own aim: the law has no hours** | No clock |
| Whose data | Of centres (they report, we tell them), our own (we report), or both | One list for all |
| Change a line about a breach | Never. A step that is not needed gets a reason | Edit |
| Access of somebody who left | Super admin ends it. The name stays in the log | Delete the person |
| Where | New page Protection at HQ, beside Safety | More on Safety: too long |

## Part 4 in short
**HQ, Protection:** the worst thing on top. Eleven settings read from the server itself, with what to do. Breaches with steps, times and names. Five practices with the day when it is time again. Time to put a backup back. Erased accounts. Who of HQ may do what, and a button to end the access.

**For us:** `docs/safety/security-test.md` (eight mistakes found and repaired), `docs/testing/load.md`, `docs/safety/backup.md`.

**Numbers:** 300 centres at once, a page every 15 seconds each: 95 of 100 pages in 286 ms, none failed. On 2 cores that also did the testing. Putting back 300 centres: 21 seconds, 872,000 rows and 44 columns of money the same.

## The law and the rules, for part 4
| Rule | What it asks | What we do |
|---|---|---|
| POPIA, section 19 | Find the risks, protect against them, **look regularly if it works**, and make it better | The list of threats, settings read from the server, practices with a day |
| POPIA, section 21 | Who works for a centre (we) tells the centre at once when somebody may have got in. A written contract | The step "Tell the centres". **The contract is missing** |
| POPIA, section 22 | Tell the Regulator and the people as soon as reasonably possible | Steps with a time. Three days is what lawyers call good practice |
| Fact sheet of the Regulator, August 2025 | No "too small to report". Report before everything is certain, add later. Only on the eServices portal | Stands in the steps |

Sources: [Fact sheet on security compromises](https://inforegulator.org.za/wp-content/uploads/2025/08/Fact-Sheet-on-security-compromises-2.pdf), [Covington on the portal](https://www.insideprivacy.com/data-security/data-breaches/south-africa-introduces-mandatory-e-portal-reporting-for-data-breaches/), [Mondaq on section 22](https://webiis08.mondaq.com/southafrica/data-protection/1634772/managing-data-breaches-in-south-africa-understanding-your-legal-duties-under-popia), [CMS on section 19](https://cms.law/en/zaf/publication/data-breaches-prevention-is-better-than-cure). **We are not lawyers. A lawyer has to read the steps.**

## Leaders, part 4
| Who | What they do | What we did not find with them | We |
|---|---|---|---|
| [Cliniko](https://help.cliniko.com/en/articles/6038432-security-assessment) | Outside companies test it for weeks, and read the program | A page for the centre with what was practised | **They are ahead: we have no outside test** |
| [Zanda, before Power Diary](https://zandahealth.com/ca/security) | ISO 27001, outside tests, back within a day after a total loss | The time of the last practice | Time and result of each practice. **No certificate** |
| [Drata](https://help.drata.com/en/articles/8168169-soc-2-checklist) and [Vanta](https://www.vanta.com/collection/soc-2/maintain-soc-2-compliance) | Lists for certificates: outside test, practised breach, who has access | They stand beside the program | The same list inside, with settings read from the server itself |

"Did not find" means: not on the public pages that we read.

| Area | Score | Why not more |
|---|---|---|
| Every page has a door, and centres stay apart | 9.5 | Tested by us only |
| Steps after a breach | 9 | No lawyer has read them, never used |
| Putting a backup back | 9 | Up to 24 hours can be lost until there is hosting |
| Speed with many centres | 9 | Small machine, only reading |
| Proof from outside | **3** | **Below our minimum. No outside test, no certificate. It cannot be done by us** |

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| Which tests may be signed together | Each laboratory says it, test by test. **At the start: none** | All that are inside the range |
| What is "as usual" | The program finds twelve reasons for signing alone: outside the range, no range, far from the last one, words with it, typed again, own rules such as HIV, machine without a good check, and others | A person decides: tired eyes miss one |
| The page says "as usual" | The server looks at each one again at the moment of signing. What changed is left out | Believe the page |
| How many together | 20 (our choice), one kind of test | As many as there are |
| Ticks | None is set beforehand, every value stands on the page | "Select all": then nobody reads |
| Far from the last one | In percent, written by the laboratory. Empty: we do not judge | A number of ours |
| Who signs | "Every second person", or "only a pathologist". The laboratory decides per test | Always a pathologist: small laboratories have none |
| It cannot wait and no pathologist is there | A second person releases it and calls. The doctor sees "not signed yet", the pathologist signs later | Wait for the signature: dangerous |
| Limits do not see the danger | The pathologist can say "this cannot wait" | Only the limits count |
| Nobody confirms it | After 30 minutes a message goes to all doctors and pathologists, once, at most ten people. It stays on top | Every five minutes: then people switch it off |
| Words for the doctor | Under the signature. More words later are a new line, and the doctor has to read it again | Change the old ones |
| Ready sentences | The laboratory writes its own. **We deliver none** | A list of ours: that would be medical advice |
| Number of the HPCSA | Stands under the signature when it is valid. When not, the page says that | Lock the person out: then nobody can sign at night |
| AI | **None on this page.** Nothing is suggested, nothing signs by itself | A draft of the words: later, and only when a pathologist wants it |

## Part 5 in short
**Sign results** (everybody who may release; the pathologist sees all): not confirmed on top, then one by one with the reason, then groups. Four numbers, signed per day, why one by one, ready sentences. **One test:** a good look with the reason, words, "this cannot wait", sign. **The doctor:** words and name under the values, "not signed yet". **The laboratory:** who signs, together or not, how far from the last one.

**Switch:** `signing` (needs `lab-results`). Off: a second person releases as before, no test waits for a pathologist. Signatures and words stay.
**Database, only added:** lab_signs, lab_phrases, `lab_tests.signer`, `lab_tests.grouped`, `lab_works.sign`, `lab_works.raised_at`. **Every five minutes:** `results:watch`. **Demo:** `demo:centre ... --sign=PHONE` (phone of a pathologist).

**A mistake from part 1 that we found here and repaired:** the page for signing in of the patient app asked the server for the list of languages without end, about 36 times a second, as long as it was open. The page with the choice of language at home did the same. It emptied battery and data, and slowed the server down for everybody. A browser test that failed now and then led us to it. Now it asks once, and a test counts the questions of all three apps.

**Limits:** one signature for each test, not for a whole report of a patient. No tissue, no pictures, no bone marrow, no microbiology in stages. No second opinion of another pathologist. No printed report. Not in the care app. "Compared with the list of the machine" is a tick: no machine is connected. The signature is a name, a time and a line that nobody can change. **It is not an advanced electronic signature.** In a group the words have to be added later, one by one.

**Not proven:** no pathologist, technologist or doctor has used it. All values are invented. No real message went out at night.

## The law and the rules, for part 5
Read on 26 December 2026. **A pathologist, a laboratory and a lawyer have to check our reading.** We did not buy ISO 15189.

| Rule | Where | What we did |
|---|---|---|
| Trained and authorised people review results before they go out. Automatic release needs written and approved rules | [Spanish society, on ISO 15189:2012](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC10197272/) | Nothing goes out by itself. The laboratory writes down which tests go together |
| A person who may act hears about a critical result as soon as it matters (7.4.1.3 of the edition of 2022) | [European Accreditation, course](https://www.sas.admin.ch/dam/sas/de/dokumente/Wie%20wird%20meine%20Stelle%20akkreditiert/Gesetzliche%20Grundlagen/ea15189_kap7.pdf.download.pdf/EA%20LC%20TTT%20ISO%2015189%20-%20Chapter%207.pdf) | Call, read back, alarm after 30 minutes |
| Accreditation is voluntary in South Africa | [Review of accredited laboratories](https://scite.ai/authors/k-bhowan-3v4GpK) | We do not say that a centre is accredited |
| Tests from which a doctor makes a diagnosis belong to the profession of medical technology | [Regulation of 2 July 2004](https://www.gov.za/sites/default/files/gcis_document/201409/26497b0.pdf) | A technologist may release, unless the laboratory wants a pathologist |

**To ask:** **we found no rule in South Africa that says which tests a pathologist has to sign.** Is there one of the HPCSA, SANAS or the medical aids? Is a name with a time enough as a signature? How long are signatures kept?

## Leaders, part 5
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Epic Beaker](https://pmc.ncbi.nlm.nih.gov/articles/PMC4763507), USA | Laboratory inside the patient file. Rules release many results without a person | **Far ahead: machines, automatic release, tissue.** On the pages that we read we saw no reason beside each result |
| [InterSystems TrakCare at Tygerberg hospital](https://pmc.ncbi.nlm.nih.gov/articles/PMC11447589/), South Africa | Doctors confirm critical results in the system. 68.6% within 24 hours | Why ours raises an alarm after 30 minutes |
| [Read back at the same hospital](https://www.pubmed.gov/19225027/) | 51 mistakes in 472 calls were found by saying it back | Why "told" needs it |
| [Ampath](https://ampath.co.za/quality-assurance), South Africa | All laboratories accredited | **Far ahead: accredited, and used by real doctors** |

**Our score, own judgement, minimum 9:** nothing special slips into a group 9.5, what cannot wait 9, words and signature 9, reason beside each 9, look 9. **Below our minimum:** connected machines **0**, tissue and pictures **0**, printed report **0**, read by a pathologist **0**, advanced signature **0**.

# Sprint 12 as a whole
**Built and tested:** all five parts.

| Finished when | Reached? |
|---|---|
| No open safety problem | **No.** None is open in the program that we know of and could repair. Open in the list of threats: the words that professionals have to read, and the points marked "Open" |
| No open high security problem | **Not proven.** Our own tests find none. No outside company has looked |
| Exact cash-up, 10 days in a row | **No.** Only with a made-up month. There is no pilot centre |
| Demo: 10 normal working days at the pilot centre | **No.** There is no pilot centre |

So this sprint is finished on our side, and **the pilot itself has not taken place.** Wave 1 may not go live before these four are reached.
