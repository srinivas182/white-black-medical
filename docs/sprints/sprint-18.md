# Sprint 18: Pilot of wave 2, claims and laboratory beside the current systems

Started 28 December 2026. Five parts, each its own pull request. Demo: a report that puts the laboratory and the claims side by side with the current systems.

| Part | What | State |
|---|---|---|
| 1 | Patient fixes: plain words for 50 common tests, checked by a doctor, languages | **Done on our side. No registered doctor has signed a text, no translation of them exists, no patient has read one** |
| 2 | Clinic fixes: fewer taps in orders, result inbox, training videos | **Done on our side. No doctor or nurse has used it. The films are pictures with words, no real recordings** |
| 3 | Claims approval: switch certification, three medical aids, money exact (role 15) | **Done on our side. There is no certificate, no real switch and no real medical aid. All of it ran against our own test switch** |
| 4 | Load test: 1,000 centres in one cell, slow queries, cost per centre (role 1) | **Done on a small machine with invented centres. Not measured on real hosting, and HQ has not typed one price yet** |
| 5 | Laboratory pilot: two weeks side by side, compare every result, sign-off of quality (roles 31, 32, 36) | **Done on our side. No real laboratory has used it. All results are made up** |

**Finished when** there is no different result, and the certificate of the switch is here. **From others:** the pilot laboratory, and the date of the switch. **Both are missing, so this sprint ends with our side only.** We build and test it with made-up data.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Who writes the texts? | **We write a draft, a registered doctor signs it.** Since sprint 14 each centre had to write its own, and nobody has time for that | Buy a library: a contract, and often long texts in the English of doctors |
| From where | MedlinePlus of the library of medicine of the USA, because its own texts are free. We read, and wrote in our own words. The link and the day stand beside each text. **The encyclopedia on the same website belongs to a company, so it is not a source** | Leaflets of laboratories here: they belong to them |
| What is in a text | What the test looks at, and what it is for. **No range, no illness of the reader, no advice.** A test of ours looks for that | More: then it stops being the same for everybody |
| What does a yes cover? | **Exactly these words.** One changed letter, and it is a draft again. Before that, no patient on a live system sees it | The whole list at once: nobody reads fifty at once |
| How does the doctor work? | A link and a code, no account. One text at a time: yes, change, no, later. What changed since the last yes is marked | An account at HQ: slower, and it opens more than texts |
| Who says that the doctor is one? | HQ looks the number up in the public register, and ticks that it did | We ask the register by program: no open way found |
| Which text belongs to which test of a centre? | The same name is only a proposal. **A doctor of the centre says yes** | By itself: "Urea" can be two things |
| And the own words of a centre? | They stay, and win as soon as somebody writes them again | |
| Languages | Only signed texts go to native speakers. **Two different ones have to say yes**, as with everything about health. Then the page speaks that language | Translate by computer: read below what a university found |
| When the English changes | The translation is gone too, until it is checked again | Keep the old one: then it says something else |
| "I did not understand this" | One of three reasons, no own words, once for each person and text. **We store no name, no centre and no result** | A free field: people would write about their illness there |
| A test system | Shows drafts, and says so. **A yes from there never counts on the live system** | |
| Switch | `test-words`. The page of HQ is open before, so that a doctor can begin | |

## Part 1 in short
**HQ, page "Words about tests":** how many are signed, wait or have to be written again, find and change a text, invite a doctor or a native speaker, each language in percent, which texts patients did not understand and why, per week.
**A doctor or a native speaker, `/reader`:** one text at a time, on a phone too.
**Centre, "Words for patients":** ready words for a test and each value, with one tap when the names are the same.
**Patient, website and app:** the words next to the result, that a doctor has read them, and "I did not understand this".

**50 texts are written.** Not written, because we did not have a good page to read: tuberculosis, HDL cholesterol, pregnancy test, stool tests, urine culture. **Tuberculosis is important here, so it should be the next one. A new text comes with a new version of the program: the page can only change the fifty.**

**Database, only added:** `word_readers`, `test_text_versions`, `test_text_reads` and `test_text_stucks` (nobody can change or delete a line in the last three), two columns on `plain_tests`. **API v1, added:** `why` and `ready` in a result, `/me/results/{link}/{work}/stuck`.

**Limits:**
- A native speaker starts with an empty field: we wrote no first try in isiZulu, isiXhosa or Afrikaans for medical words.
- A signature does not end after some years. MedlinePlus looks at its own pages at least every three years. **Open.**
- One signature is for all centres. A centre can write its own words instead.
- HQ has to look the number up by hand, and nobody checks that it did.
- No pictures and no voice for these texts.
- "Not understood" is only what people tap. Who says nothing may not have understood either.

**Not proven:** no doctor, native speaker or patient has used it.

## The law and the rules, for part 1
Read on 28 December 2026. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| A patient has to be told in a language that the person understands, where possible ([National Health Act, section 6](https://www.acts.co.za/national-health/6__user_to_have_full_knowledge)) | Short words, and languages. Our text helps, **it does not replace the talk with the doctor** |
| Texts of MedlinePlus itself are free to use, those of the company A.D.A.M. are not ([about using content](https://medlineplus.gov/about/using/usingcontent/)) | Only the free part was read. Nothing was copied |
| Do not use their logo or let it look as if they agree with us ([MedlinePlus Connect](https://medlineplus.gov/medlineplus-connect/web-service/)) | HQ and the doctor see the source, with the words that this library has not checked ours. Patients see no name of it |
| POPIA: health information is a special kind | "I did not understand this" keeps no person. **To ask: is the locked mark that stops a second tap still personal information?** |

## Leaders, part 1
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Lancet Laboratories](https://www.lancet.co.za/patient-information-leaflets/), South Africa | Leaflets for patients, and an app | **Ahead: their own doctors stand behind the texts** |
| [Ampath](https://ampath.co.za/pathology-pamphlets), South Africa | Leaflets about single tests, [an app](https://apps.apple.com/za/app/ampath/id1370756724) with results | **Ahead for the same reason, and used by many people** |
| [MedlinePlus Connect](https://medlineplus.gov/medlineplus-connect/web-service/), world | Portals for patients open the right page for a test | **Far ahead: many more tests, looked at by experts** |

**Why it matters:** in a [study in twelve clinics in Gauteng](https://phcfm.org/index.php/phcfm/article/view/4492/7391) only about one person in five knew the English health words well enough. In their own language it was between 56 and 97 in 100. The [University of the Western Cape](https://uwcscholar.uwc.ac.za/items/a002663d-c160-48b3-b5d2-080efb566128) had computers translate leaflets about medicine, and people check them. We do not start with the computer.

**Their gap, as far as their pages show:** the leaflet stands next to the result, not in it, and we found no button for "I did not understand". **Ours** stands under the value, a doctor signs each word, and HQ sees which words fail.

**Our score, own judgement, minimum 9:** a yes only for these words 9, fast for the doctor 9, no name with "not understood" 9, look 9, honest about drafts 9. **Below our minimum:** texts signed by a real doctor **0 of 50**, languages **0**, read by a patient **0**.

## What we need from others, for part 1
**A registered doctor, about two hours:** read 50 texts, and tell us the words for tuberculosis. **Two native speakers for each language, half a day each.** **Five patients:** read ten texts and say in their own words what they mean.

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Where are taps lost? | We counted. Three tests: 5 taps and typing the reason. **Now 2 taps and no typing.** A browser test counts it each time | Guess |
| What is a set? | Tests that a doctor picks and gives a name, for one person or for the whole centre. **We deliver none:** which tests belong together is medicine | Ready sets from us: nobody has signed them |
| Who makes one for everybody? | Whoever may show results to patients, so a doctor | Everybody: then there are thirty |
| HIV and other tests with rules of their own | **Never in a set, and never in "same as last time".** The page says only that something is left out | In a set: then somebody orders it without a talk |
| Which questions fell away? | **None.** Who said yes, the talk alone, "ordered already", the reason | |
| The usual reason of a set | It fills an empty field, and can be changed. What somebody typed stays | Typed each time: that is where most of the time goes |
| One list for results | It owns nothing. Each line comes from the page that knows it, and is done there. So two pages can never say two things | A second store of results: they drift apart |
| What stands on top? | Cannot wait, not as usual, questions, new, pictures, not told, not opened. The longest waiting one first | By time only |
| Does the list show values? | **No, only after a tap.** Opening one is written down | At once: the screen of a desk is seen by others |
| Read all at once? | **No button for it.** The next one opens by itself, so it is one tap each | Faster, and nobody has looked |
| When a doctor is away | The doctor names a colleague and the days. That person sees the results, **and is asked first when one cannot wait** | Only the days off under People: that waits for a yes of the manager |
| Nobody was named | The stand-in of the days off, then the list for urgent results, then the next doctor | They wait |
| Who may stand in? | For a doctor only a doctor. Not somebody who is away too, and no circle | |
| Films | Pictures of our own pages, taken by a program, with one sentence each and a ring where to tap | A real film: much more data, and old after each change of a page |
| Switches | `order-sets` and `result-inbox`, one can be on without the other | |

## Part 2 in short
**Order:** sets, "same as on that day", keep what is picked as a set. In the note, on the page of the patient and in the care app.
**Page "Results":** four numbers, one list with filters, the values open in the line with the range and the time before, "I have read it", tell the patient, do not forget. A chart shows how fast somebody reads.
**When somebody is away:** who reads for whom, from when until when. One message to the colleague, and both can end it.
**Help, "Short films":** order tests, read results, when you are away, take a sample, register a patient. Each 30 to 60 seconds and under 200 KB. Only films about pages in the own menu. No sound. With less movement for people who asked their phone for it.

**Database, only added:** `order_sets`, `result_stand_ins`. Nothing in them can be deleted. **API v1, added:** `quick` beside the tests of a patient. **Message, added:** stand_in, without a name and without a patient.

**Found on the way, and repaired:**
- **An order could get lost, since sprint 10.** Somebody ordered tests, and then other tests on the same page without loading it again. The program took the second one for a double tap, showed the first order once more, and wrote nothing down. Now the page starts a new order each time, and the server refuses other tests with the old mark. Both have a test. There is no real patient on the system, so nobody was harmed.
- The page of tests of one patient showed up to 100 results above the form for a new order. Now it shows four, and all with one tap.

**Limits:**
- **The care app has no page "Results" yet.** There everything stands under Follow-up and in the story as before, also for a stand-in when it cannot wait. New results of an absent colleague that can wait are only on the website.
- A set has no urgent mark and no picture (X-ray).
- An owner who reads no results cannot name a stand-in for others here, only under People.
- The colleague is not asked for a yes. The page says: ask first. A result that cannot wait still goes on to the next person after 15 minutes.
- Results of another laboratory come into the list only when somebody has typed them in.
- Nobody sees who has watched a film.
- The films are in English, and have to be taken again when a page changes: one command, then look at each picture. Days in them stand in the American order, month first: the browser that takes them does that.

**Not proven:** no doctor or nurse has used it. "Fewer taps" is counted by a program, not measured with a person and a clock.

## The law and the rules, for part 2
Read on 28 December 2026. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| Results have to be handled in time, also when a doctor is absent. This is a rule for practices in England ([CQC](https://www.cqc.org.uk/node/1959)). **We found no such clear page for South Africa** | Stand-in, and after 3 days everybody. **To ask: who answers here for a result while a doctor is away?** |
| Results of tests belong to the record ([HPCSA booklet 9](https://www.hpcsa-blogs.co.za/wp-content/uploads/2022/08/Booklet-9-Guidelines-on-Patient-Records.pdf)) | Each reading has a name and a time |
| POPIA: health information only for whoever needs it | A stand-in sees the results only on those days, and each look is written down |

## Leaders, part 2
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Healthbridge](https://healthbridge.co.za/healthbridge-clinical-go/), South Africa | One inbox for results of pathology, and a computer that sums up results | **Far ahead: real laboratories are connected** |
| [GoodX](https://goodx.co.za/?p=472), South Africa | Order tests and get results electronically, courses online | **Far ahead for the same reason** |
| Epic, world | [Own order sets](https://epicsupport.sites.uiowa.edu/epic-resources/efficiencies-orders), and [somebody covers the inbox](https://sites.duke.edu/nephfellow/files/2022/06/Out-Of-Office-Notification.pdf) on chosen days | **Ahead: the same ideas since years, in large hospitals** |

**Why it matters:** in a check of 647 practices in the United Kingdom, more than half had [no good way to match what was asked with what came back](https://pmc.ncbi.nlm.nih.gov/articles/PMC4663465/table/BMJOPEN2015008968TB2). A review of studies in the USA found that [between 6.8 and 62 in 100 tests were not followed up](https://bjgp.org/content/72/723/e747).

**Their gap, as far as their pages show:** the two from South Africa do not say what happens to results when a doctor is away. **Ours:** the stand-in is also the first who is called when a result cannot wait, and "the patient was not told" stands in the same list.

**Our score, own judgement, minimum 9:** taps in an order 9, no safety question lost 9, one list 9, stand-in 9, look 9. **Below our minimum:** care app has no such page **5**, real laboratories connected **0**, used by anybody **0**, films as real recordings **0**.

## What we need from others, for part 2
**Two doctors and a nurse of the pilot centre, one hour:** order for ten made-up patients with a clock, and make their own sets. **One doctor who has been away:** what went wrong at that time? **A health lawyer:** who answers for a result while a doctor is away.

# Part 3: claims approval

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Who gives the certificate? | **Only the switch.** We run the cases, print each message, and leave a line for their answer. The person, number and day of their paper are typed in by a super admin | We call ourselves ready: that would be a lie |
| Which cases? | 18 of our own, from what offices and switches write in public. The switch will have more, and other ones | Wait for their list, and lose weeks |
| What does the lock do? | A real switch is closed until its newest trial passed every case and a certificate is written down. **Then each medical aid is opened by itself.** When the certificate ends, nothing goes out, and centres send by hand | One switch for all |
| Does our own test switch need one? | No. It lives in our program, and the live system does not have it | |
| How are two systems compared? | A person types what the old system says, **and sees ours only after that**. Else everybody copies | Read the old system by program: each one is different, and needs a contract |
| When is it enough? | **25 claims in a row for each medical aid.** Our own number, between 2 files of 20 to 25 that one office asks for and what a small practice can do. A mistake of the old system does not count and does not stop it. A mistake of ours, or "we do not know yet", starts it again | A number of days: a quiet week proves nothing |
| What is "right to the cent"? | Asked for = paid by the medical aid + paid by others + taken off + still open. What is open comes from the database, the others from the program: two ways to count | One way, which agrees with itself |
| A bill is cancelled after its claim went out | **It can be taken back at the medical aid with one tap.** Before, the page only said "tell the medical aid" | By phone |
| Switch | `claims-trial`, needs the link and the answers. The lock for real switches is always on | |

## Part 3 in short
**HQ, "Trial of the switch":** one tap runs 18 cases, what failed stands first, each message can be opened. A paper for the switch. The certificate, and the medical aids that are open. Support can run it, only a super admin can write a certificate down.
**Centre, "Side by side":** four numbers, both answers next to each other, a reason for each difference, how many in a row for each medical aid, and the money of all claims with what does not fit, the amount and the next step.
**Three made-up medical aids:** one pays at once, one pays four fifths, one says nothing at first and then pays half of the first line. Each was tried from the bill to the payment with odd cents.
**Random test:** 60 bills in a random way each time, with a part paid, a patient who pays some, a rest that is let go, and sometimes a few cents too little. The check has to find exactly the differences that were put in.

**Database, only added:** `switch_trials` and `claim_sides` (nobody can change or delete a line), `switch_certificates`, `switch_aids`. **API v1:** nothing changed.

**Limits:**
- **A real switch needs an adapter first.** It is written when there is a contract and their description. Its trial then needs their test members: our cases use ours. A place for its test keys at HQ comes with it.
- The names of medical aids have to be written nearly the same as HQ opened them. Capital letters, spaces and signs do not matter, other words do.
- Side by side looks at 90 days and at most 300 claims.
- The comparison is typed by hand, and a person can type wrongly. That is why "typed wrong" is a reason.
- A claim that was sent by hand cannot be taken back here.
- One bill in the comparison is one amount. It does not compare line by line.

**Not proven:** no switch has seen it, no claims person has used it, and no old system stood beside it.

## The law and the rules, for part 3
Read on 28 December 2026. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| A medical aid has [30 days to say what is wrong with a claim, and there are 60 days to repair it](https://www.hpcsa-blogs.co.za/?p=2770) (Medical Schemes Act, section 59 and regulation 6) | Both days are counted since sprint 15. A lost claim costs money, so nothing leaves without a certificate |
| Regulation 6 as printed by the state ([2002](https://www.gov.za/sites/default/files/gcis_document/201409/240070.pdf)) | The same |
| POPIA: health information only for its purpose | Trials use made-up people only. The words typed at a comparison are locked with the key of the centre. Amounts are not locked, only separated by centre |
| **We found no public page of a switch in South Africa that says how a program is approved** | To ask first: their list of cases, the test place, the price and the date |

## Leaders, part 3
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Healthbridge](https://healthbridge.co.za/?p=1813), South Africa | Answers while the patient is there, and claims that match themselves with payments | **Far ahead: real medical aids are connected since 2000** |
| [SwitchOn of Altron](https://healthtech.altron.com/switchon), before MediSwitch, South Africa | Over 8,000 practices, by its own count of 2021 | **Far ahead. It is one of the switches we need** |
| [MediKredit](https://bhf.universal.co.za/medikredit/), South Africa | Connected with most programs for practices, and more than 22,000 doctor practices | **The same** |
| [Stedi](https://www.stedi.com/test-mode), USA | A test mode with made-up answers and payments, for programmers | **Ahead as a test place. The nearest to our trial** |
| [Nebraska Medicaid](https://dhhs.ne.gov/Pages/Electronic-Data-Interchange-Testing.aspx), USA | Two good test files of 20 to 25 claims before real ones | An office, not a product. It shows what an approval asks for |

**Their gap, as far as their pages show:** none of them shows a clinic how to compare the old and the new system claim by claim before it changes. **Ours:** that page, with the reason for each difference, and a lock that no sale can skip.

**Our score, own judgement, minimum 9:** cases and messages 9, the lock 10, side by side 9, money to the cent 9, look 9. **Below our minimum:** certificate **0**, real medical aids **0**, used by a claims person **0**, tried beside a real old system **0**.

## What we need from others, for part 3
**The owner:** which switch, and one contact there with a date. **The switch:** its list of cases, test members, the price, and what the paper looks like. **A claims person, two hours:** compare 20 claims of an old system, without names. **A health lawyer:** may a claim stand in two systems at the same time during the trial? It must be sent from one of them only.

# Part 4: load test and cost

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| Which centres? | 600 small, 300 middle, 70 large, 30 laboratories. **Our own choice, no real numbers exist** | All the same size: then nobody finds what goes wrong with a large one |
| How to find slow questions? | Open every page as one person, in a centre of each size, and let the database say which question took long | Only many people at once: then a slow page hides behind the others |
| The numbers in the menu | Kept for a minute for each person. Anything written in the centre throws them away at once | Count them each time: about 100 questions for each page |
| What if another place changes something? | A new package or a message of another doctor can show up to a minute later **in the menu**. The page itself is always fresh | |
| New index | Built beside the work, nobody waits | In the usual way: the log would stand still for some seconds |
| Prices of the hosting | **HQ types them, with where they come from. We put none in.** Old ones stay | Prices from a website: they change, and depend on the contract |
| Who pays how much of it? | Machines evenly, space by patients, messages by who sent them | By pages: we do not count pages for each centre, and do not want to |
| How many centres fit in? | Each limit by itself: centres, pages, space, regular work. **The lowest one decides**, at 80 percent | One fixed number: 1 000 was a guess of ours |
| When to begin the next cell? | 12 weeks before this one is full, at the speed of the last 12 weeks | When it is full: too late, a cell takes about two weeks and a person |
| Switch | None: it changes nothing in how a centre works. The page is for HQ only | |

## Part 4 in short
**HQ, "Room and cost"** (from Packages and Cells): how many centres still fit in, when it is full, what decides that, what one centre costs now and when the cell is full, from how many centres on the hosting is paid, by package beside what it brings, what fills the database, and how long the regular work takes. A super admin types prices, finance reads.
**Each night** the cell measures itself: only sums leave a centre. A package with fewer than 5 centres shows no size and no cost, else everybody would see how big that one is.
**HQ, "Centres":** a search. Before, only the newest 50 could be opened.
**Pages** are faster, see [the load test](../testing/load.md).

**Found on the way, and repaired:** the income page of a very large centre took 70 seconds. My day took up to 5 seconds in a full cell. One old message could close the page of all messages.

**Database, only added:** `hosting_numbers` (nobody can change or delete a line), `cell_sizes`, `job_times`, one index on `activities`. **API v1:** nothing changed.

**Limits:**
- "Twice as many centres need twice as much" is a guess. It is good enough for planning, and not exact.
- Work of people, on-call and support are not in the cost.
- Messages are counted, not their parts: a long SMS can cost twice.
- The number of pages a second has to be measured by hand on the real hosting.
- The page knows only its own cell.
- What a centre brings comes from the invoices of last month. Before the first invoices it is empty.

**Not proven:** nothing was measured on real hosting, and no price is known.

## The law and the rules, for part 4
Read on 28 December 2026. **A health lawyer has to check our reading.** POPIA wants personal information to be used only for its purpose. The page of HQ counts patients of a package together, never of one centre. No other rule touches this part.

## Leaders, part 4
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Altron HealthTech](https://healthtech.altron.com/), South Africa | Says it has handled more than 107 million transactions and over 15 million patient records | **Far ahead: real load for 30 years** |
| [Healthbridge](https://issuu.com/outlookpublishing/docs/healthbridge), South Africa | More than 1,000 practices moved to its cloud | **Far ahead: we have tried 1,000 invented ones** |
| [athenahealth](https://www.athenahealth.com/about/faq), USA | One system for all practices, from one doctor to large groups | **Far ahead in size.** We split into cells, so that a fault stays in one of them |
| [Epic](https://vendorservices.epic.com/Resources/OEC13), USA | Over 2 billion calls between programs each day, and it teaches others how to build for that | **Far ahead** |
| [AWS](https://aws.amazon.com/blogs/apn/calculating-tenant-costs-in-saas-environments), world | Describes how to work out the cost of one customer | The idea is the same. Ours stands on a page that finance can read |

**Their gap, as far as their pages show:** none of the three programs for practices says how fast its pages are, or shows a test. That does not mean that they have none. **Ours:** the numbers stand in this repository, also the bad ones.

**Our score, own judgement, minimum 9:** finding slow questions 9, repairs with before and after 9, cost page 9, no single centre in the numbers 9, look 9. **Below our minimum:** measured on real hosting **0**, many people saving at the same time **4**, real prices **0**, pages a second on a small machine **6**.

## What we need from others, for part 4
**The owner:** which hosting, and an offer with prices for the page. **Then, before the second hundred centres:** the same test on that hosting, about half a day. **Finance, half an hour:** is something missing in the cost?

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| Which system leads? | **The old one, until quality has signed a test.** Ours writes the result down as "only to compare". No doctor, no patient and no other program gets it | Ours leads from the first day: then a mistake of ours reaches a patient |
| Does that hang on the update switch? | **No.** When HQ switches the page off, results stay held back | Yes: then one click at HQ would send out results that nobody has compared |
| One date for all, or test by test? | Test by test. Sugar can lead here while the blood count still waits | All on one day: a small problem then stops everything |
| How do we match? | The number on the tube and the test. **Never a name.** Our program does not read a column with names, and refuses a file where names stand as tube numbers | Name and birth date: two people can share both |
| What may differ? | **The laboratory types it for each value, with its source and a name. Empty means exactly the same.** We put none in | A list from us: that is not ours to say |
| Fewer digits | 5.43 and 5.4 is the same, and the page says so in its own group | Count it as different: then half the list is noise |
| "<0.1" and "0.1" | Different | |
| Another unit | We do not convert. A person writes how it was calculated | Convert by program: a wrong factor would look like "the same" |
| What could change the care? | One says high, low or call, and the other does not. Also words that differ, another unit, a value that is missing, and a number without a range. **On top, also when the laboratory allows the difference** | Only big differences: 5.1 and 5.2 can be on two sides of a line |
| Who looks at that? | Not the person who typed it. With words. If the old system was wrong: only after somebody ticked that the doctor knows | |
| Copying | Ours is shown only after theirs is typed | |
| When can quality sign? | The 14 days are over, as many results as the laboratory wants are compared, nothing is open. **We name no number** | A percentage: 99 of 100 can still hide the one that matters |
| Who signs? | Quality lead or pathologist. Where the laboratory wants a pathologist, a second person signs too. Whoever changed what may differ after the comparing began cannot sign | |
| Our program was wrong and is repaired | The count for this test begins again | |
| The test changes after it was signed (range, unit, machine, code of the machine, method) | The signature is gone, and the old system leads again. **After the old system is switched off, results go on, and quality signs again with words** | Stop all results: nobody could get one any more |
| Stop before the end | What is not signed stays with the old system. A stop is no signature | |
| Switch | `lab-trial` | |

## Part 5 in short
**Laboratory, "Compare lab":** begin with the name of the old system, the first day, the tests and how many results. Type on the list of the laboratory as always. Then read the file of the old system, or type it. The program asks once which column is what, and what the old names and words mean.
**The page:** what could change the care, then all that is open, each test with what is missing for a signature, day by day, and a paper for the folder.
**One test** on the list says which system leads. A value that cannot wait says: look in the old system, has somebody called?
**Doctors** see under Tests which results still come from the old system.
**The owner, "Leave the old systems":** laboratory and claims on one page, what is left to do, and if an old system can go. Numbers only.

**Database, only added:** seven tables (`lab_trials` and what belongs to it). Nobody can delete a line. What was said, why it differs, what may differ and signatures cannot be changed either. Results have one new state, `pilot`. **API v1:** nothing changed.

**Limits:**
- The file is read by hand, for example once a day. There is no wire to an old system.
- A list has at most 5,000 lines, and the page shows the first 200 results. The numbers count all.
- One comparison at a time for a laboratory.
- We compare values. We do not compare how the paper of a result looks, or prices.
- A tube without the same number in both systems stands there twice, once for each side.
- Pictures, bacteria and tissue are not part of it. Our laboratory has no such results yet.

**Not proven:** no laboratory has worked with it, no real file of an old system was read, and nobody has signed anything real.

## The law and the rules, for part 5
Read on 28 December 2026, public pages only. **A health lawyer and a quality lead have to check our reading.**

| Rule | What we did |
|---|---|
| [SANAS](https://www.bsigroup.com/siteassets/pdf/en/about-us/r-04-14.pdf): only who is accredited may say so or show the sign | The paper says that it is no certificate, and that it does not say that the laboratory is accredited |
| ISO 15189 has a new edition since December 2022, and the one before ended in December 2025, says [SADCAS](https://www.sadcas.org/sites/default/files/2024-03/SADCAS_TR_29_-_SADCAS_Policy_-_ISO_15189_-_2022_Transition%5BIssue_1%5D.pdf) | We copied no text of it. The quality lead checks this paper against the own copy |
| POPIA: only what is needed | Tubes have a number, never a name. The owner sees counts. Who does not work with results sees no value |

## Leaders, part 5
From public pages, 28 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [NHLS with TrakCare](https://www.dailymaverick.co.za/article/national-health-laboratory-service-system-out-of-action-causing-massive-disruptions-to-health-facilities-), South Africa | Over 300 laboratories, for more than 80% of the people | **Far ahead: real work, each day** |
| [Lancet with LabOS](https://www.biospace.com/lancet-laboratories-chooses-labos-to-replace-their-laboratory-information-system), Africa | Chose a new system for 150 laboratories and hospitals | **Far ahead in size** |
| [Epic Beaker](https://www.tegria.com/?p=23972), USA | A partner compared 20,000 old cases by program, and 99.76% matched | **Ahead in number.** That was old data moved over. Ours compares each new result and asks a person why |
| [CrelioHealth](https://blog.creliohealth.com/creliohealth-vs-legacy-enterprise-lims-a-diagnostic-labs-guide-to-switching-without-downtime/), world | Runs both systems side by side for a time | The idea is the same. Its page shows no tool for the comparing |
| [MEDFAR](https://www.medfarsolutions.com/en-us/?p=9764), Canada | Advises: look at every difference, compare the flags too, write down before what is good enough, sign with names | We built these four into the program |
| [Data Innovations](https://datainnovations.com/one-pager-av-workflow-validation), USA | Its people test the rules of a laboratory as a paid service, with papers for inspectors | **Ahead: people who do it with you** |

**Their gap, as far as their pages show:** comparing is a service or a project with lists, and the page of an owner that joins laboratory and claims is on none of them. That does not mean that nobody has it.

**Our score, own judgement, minimum 9:** no result goes out before a signature 9, differences that matter on top 9, reasons with names 9, signature is lost when the test changes 9, one page for the owner 9, look 9. **Below our minimum:** tried in a real laboratory **0**, a file of a real old system **0**, a direct wire to the old system **0**.

## What we need from others, for part 5
**A pilot laboratory:** two weeks, a quality lead, and one file from the old system (first with made-up patients). **The quality lead, two hours:** what may differ for each test, how many results, and is something missing on the paper? **A pathologist, one hour:** is it right what we call "could change the care"? **A health lawyer:** results of one patient in two systems for two weeks.

## End of sprint 18
**Finished on our side:** all five parts, each with tests and made-up data. An owner can see laboratory and claims beside the old systems on one page.

**Not finished, because it waits for others.** The plan wanted "no different result, and the certificate of the switch". Neither is here:
| What | Who |
|---|---|
| A real laboratory that works in both systems for two weeks | The owner chooses it |
| The certificate of a claims switch, and three real medical aids | The switch, with a date and a contract |
| Signed plain words for 50 tests, and their languages | A registered doctor, two native speakers for each language |
| Two doctors and a nurse who use the inbox and the order sets | The pilot centre |
| Numbers on the real hosting, and prices | The owner |

**Until then no real result and no real claim leaves this program.**
