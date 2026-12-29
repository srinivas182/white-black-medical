# Sprint 22: Safe medicine

Started 29 December 2026. Five parts, each its own pull request. Demo: the wrong medicine is scanned, and the app stops it.

| Part | What | State |
|---|---|---|
| 1 | My hospital day: what happens next, meals and needs, questions for the round (role 51) | **Done on our side. No patient, ward or kitchen has used it, and nobody who knows food and allergies has checked the list of the kitchen** |
| 2 | Hospital pharmacist: check by risk, suggest a dose, compare lists (role 47) | **Done on our side. No doctor, pharmacist or ward has used it, no licensed medicine data and no accredited signature service is connected** |
| 3 | Ward stock and charges: items to the patient, ward cupboards, daily charges (roles 18, 47) | **Done on our side. No ward, pharmacy or office has used it, and no lawyer has said if two names in the program are enough for Schedule 5 and 6** |
| 4 | Scanners and bands: band and medicine scan, label printers, test devices | **Done on our side. No real scanner, printer, band or box has been scanned with it, and no pharmacist has read the rules of comparing** |
| 5 | Medicine round: two scans, refused or missed, second person (role 39) | **Done on our side. No nurse has given a medicine with it, no hospital has written its rule, and no lawyer has said if it may take the place of the medicine paper** |

**Finished when** 200 test scans went through without one wrong match. **In the program: yes, 200 made-up scans of ten patients and twelve things, checked again with every change. With real scanners: not begun, the page for it is ready.**

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| What does the patient see about the day? | **Only what a person of the ward has released, in words for the patient.** Tasks of the ward never appear by themselves | Show all tasks: then somebody reads "bowel chart", or a test that nobody has explained |
| Bad news and results | Never here. The nurse ticks before each line that the patient knows about it already | A filter by the program: it cannot know |
| Times | "About". Half an hour over it the phone says: it takes a little longer | Exact times: broken every day |
| Is it a bell? | **No. Every page says so.** For pain and "I feel worse" the first words are: press the bell now. Then it goes to the ward too, on top of the list | Replace the bell: a phone can be empty or without network |
| Who answers? | "I come" with a name, then "done". The patient sees both. If nobody looks after this patient, it stands in the menu of the whole team | |
| Tapped twice | One open wish of each kind | |
| Where does the menu come from? | **The hospital writes meals, dishes, kinds of food and the hour when the choice ends. None from us** | A list of diets from us: a decision about health |
| Allergies | In the words of whoever wrote them, with the source. **Never "no allergies": it says "nobody wrote anything down"** | |
| The same word in dish and allergy | On the phone the dish cannot be chosen. The ward has to tick that it asked patient and kitchen. The kitchen sees a red line | No check. Or a check that says "safe": it compares words and not food, so it never says that |
| Nothing by mouth | The ward sets it. It wins over everything: phone, kitchen, water. It ends only when a person changes it | It ends by the clock: dangerous when the operation is late |
| The kind of food changes | What was chosen before and does not fit is not cooked. The list says: call the ward | |
| After the end of the choice | Only the ward can change it. The tray is marked as changed late | |
| What does the kitchen see? | Bed, name, birth date, dish, kind of food, words of the ward, allergies. Not why somebody is here | Only a number: then a tray goes to the next bed |
| Who answers questions? | A doctor who goes on rounds: in few words, or "we talked about it" | |
| Questions of the family | Through the patient. The family page of sprint 21 only tells | |
| Switch | `hospital-day`, for hospitals. Needs `ward-nurse` | |

## Part 1 in short
**Patient, website and app, "My day in hospital":** what comes next, six wishes, questions and answers, meals of today and tomorrow, who looks after me, which doctor wrote about me today, and visiting times. A parent sees it for a young child.
**Hospital, "Beds", "Wishes and questions":** pain first, then the oldest; who has no nurse, who has not chosen; the usual time until somebody comes; a chart with a table. **Day of one patient:** release a line, food, choose for somebody without a phone, answer.
**"Meals":** one list for each meal, by ward, with numbers of each dish, to print. **"Menu":** meals, kinds of food, dishes.
**Care app:** wishes, "I come", "done"; the doctor answers questions on the round.

**Database, only added:** `day_lines`, `patient_needs`, `round_questions`, `food_kinds`, `food_meals`, `food_dishes`, `food_rules`, `food_choices`. What somebody may eat and has chosen cannot be changed or deleted, only followed by a new line. **API v1, added:** `/me/stay/day`, `/patient-day`, `/stays/{stay}/day`. All of it stands in "my data".

**Found while testing:** two quick taps on day and meal in the kitchen lost the first one on a slow line. Repaired.

**Limits:**
- Words are compared, not food. "Dairy" is not found in "milk", and a wrong word finds nothing. **A person has to look at each allergy.**
- No sound and no message to the nurse when a wish comes. The list looks for news every 15 seconds while it is open.
- A patient without a phone asks at the bed. The ward can choose meals for this person.
- The patient needs the code from the desk once, as for all pages of the hospital.
- Speaking a question uses the microphone of the phone keyboard, not our own speech service.
- The program does not know if a tray has arrived, or how much somebody ate or drank.
- That somebody printed the list of the kitchen is not written down yet.
- New words for patients are English until native speakers have checked them.

**Not proven:** no patient, ward or kitchen has used it. All names, dishes, wishes and answers in the pictures are invented.

## The law and the rules, for part 1
Read on 29 December 2026, public pages only. **A health lawyer has to check our reading.**

| What we read | What it means for us |
|---|---|
| [Lawyers about the law on personal information](https://werksmans.com/the-legal-and-ethical-processing-of-healthcare-information/): a hospital may use facts about health for care and for running the hospital | The kitchen gets only what a tray needs. **To ask: may the kitchen, or an outside caterer, read names together with allergies?** |
| [New rules of March 2026](https://www.eversheds-sutherland.com/en/austria/insights/new-popia-regulations-processing-of-health-information) about facts on health | **To ask: do they reach the pages of this sprint?** We have read only a summary |

## What studies say, for part 1
- [Reports of hospitals in Pennsylvania](https://collections.nlm.nih.gov/catalog/nlm:nlmuid-101661143-pdf): of 285 mistakes with food, [181 were about allergies](https://www.foodservicedirector.com/operations/study-shows-challenge-getting-right-meal-right-acute-care-patient). Others were a wrong diet, a tray for somebody else, and food for people who may not eat. The list of our kitchen has an answer to each of the four.
- [A page of questions before the round](https://www.imrpress.com/journal/BJHM/80/8/10.12968/hmed.2019.80.8.472): more than 8 of 10 patients said that it helped. That was paper on one ward for surgery.
- [Patients with a tablet in Ohio](https://www.thieme-connect.de/products/ejournals/html/10.1055/s-0039-1677722?lang=de) used it most for meals, for looking things up and for seeing who cares for them. The team worried about messages. So we have six fixed wishes and no chat.

## Leaders, part 1
| Who | What they do | What we saw as a gap |
|---|---|---|
| Epic, [MyChart Bedside](https://pmc.ncbi.nlm.nih.gov/articles/PMC7647162) | Schedule, wishes, meals, values, results and teaching, on a tablet or the own phone | **Far ahead: used for years, medicines and results too.** Many hospitals [hand out tablets](https://pmc.ncbi.nlm.nih.gov/articles/PMC9008224), and that is work for nurses. Ours runs on the own phone |
| South Africa: [MediCater](https://medicater.co.za) | Meals at the bed for hospital groups and caterers | **Ahead: real kitchens and real wards.** Its public pages are about food. We found no questions for the round there |
| [Netcare app](https://www.netcare.co.za/Netcare-Apps) | Papers before the stay, a guide, and a summary afterwards | We found nothing about the day itself on that page |

**Better in our design:** the day, wishes, food and questions stand on one page of the own phone; no line without a person; "nothing by mouth" stops phone and kitchen at once; every wish gets an answer with a name. **Not better:** no real use, no medicines, no results, no link to a kitchen program.

---

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Where does the pharmacist get something to check? | **First a doctor of the ward can write and sign medicines for a stay.** Until now only a doctor of a practice could, for a pharmacy outside | Only check a photo of the paper: nobody could count or compare |
| How is it signed? | As for prescriptions: with an accredited signature service, or on paper by hand. **To sign in with the phone is not called a signature** | Count the login as a signature: the law asks for more for a prescription. A lawyer has to say if that is so for a stay too |
| Names, doses, limits | Typed by the doctor. **None from us, and nothing is proposed** | A list of medicines: needs a licence |
| Change a medicine | A new line that is signed. The old one stops and stays readable | Change the text: then nobody knows what counted yesterday |
| Before signing | Name, birth date, file and bed beside the button, a sentence that reads the line aloud, and a tick. Each change takes the tick away | Only a button. A study found new mistakes just there: a wrong line in a list, a wrong rhythm |
| Who is looked at first? | **Points that the hospital writes, with the source, signed by a second person.** Eight kinds of lines, for example "at least so many medicines" or "one of these words" | Points from a study: they fit the hospital where they were made |
| The same word in medicine and allergy | Always first, also without points | Wait for points |
| May the pharmacist change a dose? | **No. A proposal with a source; the doctor writes and signs it, or says no with a reason** | Pharmacist writes, doctor nods: other countries do it. Here a lawyer has to say who may |
| Does the program count a dose? | Never. Also no "usual dose" | A licensed service, later, under Settings |
| When are the lists compared? | At coming in, after a change of ward, before going home. The program notices when it is time | Only at coming in: mistakes happen at each door |
| Who decides about a line? | A doctor. The pharmacist can write it down, with the name of the doctor | The program: the same word is not the same medicine |
| "Takes nothing at home" | A tick, with whom somebody asked | An empty list: could mean that nobody asked |
| What does the patient read? | Only a list that a person released, each line with "how" and "what for", in simple words. What to stop stands in red | The text of the doctor: "1 tab 8-hourly prn" |
| The ward changes something later | The phone says that the list is old | Change the list by itself: nobody has explained the new line |
| Medicines from the health passport | Not taken by us. The patient puts them into the form before the stay | Read the passport: only with a yes of the patient, on its own page |
| Switch | `stay-medicines`, for hospitals. Needs `ward-round` | |

## Part 2 in short
**Doctor, website:** "New medicine" on the page of a patient: up to 8 lines with one signature; each day at times, once, or only when needed with a reason and the most in 24 hours. Change, stop, answer the pharmacist.
**Hospital pharmacist, website and care app:** all patients in the order of the points, with the reasons; "Looked at, fine", ask, propose another dose, ask to stop. Four numbers, a chart of 14 days with a table.
**Both lists:** home on the left, hospital on the right, lines without an answer on top.
**Patient, website and app:** "My medicines from the hospital", also after going home. **Print:** the medicine list with a line for the pen.
**Care app of a doctor:** reads and answers. Writing and signing is on the website only.

**Database, only added:** `medicine_orders`, `stay_medicines`, `medicine_talks`, `home_medicines`, `medicine_compares`, `medicine_answers`, `medicine_lists`, `medicine_risk_rules`. Nothing in them can be deleted. **API v1, added:** `/ward-medicines`, `/stays/{stay}/medicines`, `/me/stay/medicines`. Released lists stand in "my data".

**Found while testing:** after stopping one medicine and signing another one, two messages stood on the page, and the old one came first. Repaired.

**Limits:**
- **Words are compared, not medicines.** The brand name and the name of the substance are two words for us, and a medicine of the same family is not found. Only a licensed service can do that.
- Giving a medicine is not written here. That is part 5. Until then each hospital needs its own paper for giving.
- Schedule 5 and 6: no register of the ward. The amount in words is asked for Schedule 6.
- No message to the phone of a doctor when the pharmacist asks. The number stands in the menu, and the page says: if it is urgent, call.
- The care app only looks and answers.
- A list for home is not a prescription. The doctor still writes one, on the page of prescriptions.
- The whole list "now" is not shown to the patient by itself; somebody has to release it.
- New words for patients are English until native speakers have checked them.

**Not proven:** no doctor, pharmacist, ward or patient has used it. All medicines, doses, points and reasons in the pictures are invented.

## The law and the rules, for part 2
Read on 29 December 2026, public pages only. **A health lawyer and a pharmacist have to check our reading.**

| What we read | What it means for us |
|---|---|
| [Regulation 33](https://www.acts.co.za/medicines-/n859_33__particulars_which_mus) on prescriptions: signed by hand, or with an advanced electronic signature. It names what has to stand on it; for Schedule 6 the amount in figures and in words | Prescriber with number and address, patient, day, name, form, strength, how, age and sex stand in the signed text. **Not in it: the quantity to supply, because a ward gives from its stock.** To ask: does this regulation count for a list inside a hospital, and what about regulation 38, which we have not read? |
| The same page: what somebody orders by phone has to be signed within seven working days | Orders by phone are not built. **To ask, before part 5** |
| [Pages on advanced electronic signatures](https://ojs.sabinet.co.za/index.php/sapj/article/download/321/167/1974): only through an accredited service | The login of the program does not count. We say so on the page |
| [Good pharmacy practice, ward pharmacy](https://www.acts.co.za/pharmacy/bn129_2_11_minimum_standard): the pharmacist is a part of the team on the ward, and looking at prescriptions does not replace looking at the patient | Points and lists only help with the order. **To ask a pharmacist: what does the rest of the rule want to see written down?** We have read a part of the page |

## What studies say, for part 2
- [A hospital in South Africa, 2026](https://www.scielo.org.za/j/hsa/a/GZV9jwZRTZh3DNBxyMyT5Gk/?lang=en): 137 of 181 patients had a problem with medicines. Most often a dose was not given. **Doctors took only 22.7% of what the pharmacist proposed.** So a proposal here waits visibly for an answer with a name, and "no" needs a reason. If that helps, only a real hospital can show.
- [Writing on a computer](https://pmc.ncbi.nlm.nih.gov/articles/PMC2253693): mistakes fell from 3.8% to 2.0% of the lines in one hospital in England, **and new kinds of mistakes came**: the wrong line of a menu, a wrong rhythm. So we have no menu of medicines, and read each line aloud in a sentence.
- [Comparing lists, a review of 25 studies](https://www.cochrane.org/evidence/CD010791_what-interventions-improve-accuracy-and-continuity-medication-lists-patients-move-between-healthcare): it is **not sure** that it helps patients; the studies were weak. We do it because it is asked for everywhere, and promise nothing.
- [Points for who is seen first, a survey in the UK](https://pmc.ncbi.nlm.nih.gov/articles/PMC8640403): most hospitals made their own, and few have tested them. [In Dublin](https://pmc.ncbi.nlm.nih.gov/articles/PMC10542416) more difficult patients were seen after such points came. So the hospital writes them, and can see the reasons.

## Leaders, part 2
| Who | What they do | What we saw as a gap |
|---|---|---|
| Epic, [Willow](https://epicsupport.sites.uiowa.edu/node/631) | Order, check, prepare, give and watch, all in one program | **Far ahead: real medicine data, years of use.** Points for the order exist too; [hospitals build them there themselves](https://scholarlycommons.henryford.com/pharmacy_articles/190) |
| South Africa: Netcare, [CareOn](https://www.medicalbrief.co.za/?p=162507) | Electronic prescriptions with an advanced signature, more than a million, in 26 hospitals at that time; [a licensed medicine database is a partner](https://netcare.co.za/NewsHub/Articles/pioneering-electronic-medical-record-system-a-game-changer-for-hospital) | **Far ahead: real patients, real signatures.** It was built for the own group. We found nothing on these pages about a list that the patient reads |
| Mayo Clinic, [its own list](https://www.thieme-connect.com/products/ejournals/html/10.1055/s-0041-1731341) | Points in real time for pharmacists | Needs people who build and look after the rules |

**Better in our design:** the hospital writes its own points without a programmer, and each number shows its reasons; a proposal stays visible until a doctor answers; one page for home and hospital with a doctor's name on every line; a list for the patient that says "what for" and "do not take it any more". **Not better:** no medicine data, no giving, no real use.

## Choices in part 3
| Question | Chosen | Also possible |
|---|---|---|
| Where does the number live? | **In the one book of the shelf.** A cupboard is a place in it, with a ward | A book of its own for each ward: then a batch that is pulled back is found in the pharmacy, and not on the ward |
| From the shelf to the ward | "On the way" until **another person** counts and receives it. We do not fill in the number | It arrives by itself: nobody notices what got lost |
| Less arrived than was sent | It stays in sight until the shelf writes "found" or "lost", with words | A correction of the number: the reason is gone |
| Controlled medicines | Only in a locked cupboard, each line with a second name, and the number that was left. Broken ones go back to the pharmacy | Throw them away on the ward: the law wants witnesses |
| Taking for a patient | Tap what you hold in your hand, one tap is one piece | Scan it: part 4 |
| The book says 3, the nurse holds 5 | It stops: count the cupboard first | Go below zero: then no number is true |
| What has ended or was pulled back | Cannot be taken. The cupboard stands in red until it is sent back | Only a warning |
| Counting | The number of the book is not shown, and a difference needs a reason | Show it: people type what they read |
| How much belongs in a cupboard | The hospital writes it. We propose nothing | A formula from use: only honest with months of real use |
| What does a thing cost? | **The office says once which price of the list belongs to it, or "nothing is charged".** The sum comes from the list that was agreed on | A price at the shelf: two prices for one thing |
| No price yet | Said loudly on every page: "2 without a price" | Count it as zero: nobody would find it |
| Bills | Nothing is billed by itself. Whoever counts the costs of a stay finds the numbers filled in | A bill each night: comes with sprint 25, and a person looks first |
| Switch | `ward-stock`, for hospitals. Needs beds and the shelf. For the costs also the prices of a stay, and days and costs | |

## Part 3 in short
**Nurse, website and care app:** all cupboards of the wards with what runs low; receive, count, take for a patient in a few taps, second name. On the website also: send back, throw away.
**Hospital pharmacist and whoever keeps the shelf:** open a cupboard, write how much belongs in it, fill it up with numbers that are filled in, look for what did not arrive.
**Each patient:** what was used, day by day, with batch and name. A mistake is taken back with a reason and never wiped out.
**Office:** what was used without a price stands on top; a sum for each patient, today and until now. The count of the costs of a stay takes the numbers from here.

**Database, only added:** `ward_stock_levels`, `ward_stock_trips`, `ward_stock_uses`, `ward_stock_counts`, `ward_charge_links`, and four columns at `shelf_places`. Nothing in them can be deleted. **API v1, added:** `/ward-cupboards`, `/stays/{stay}/items`.

**Found while testing:** a nurse of another ward could have sent the number of a cupboard by hand and counted it. Now every step asks first if she may see this ward.

**Limits:**
- **This is not the record of giving a medicine.** The pages say so. Giving comes in part 5.
- No scanner and no cabinet with a motor. Somebody can still take something and write nothing down; only counting finds that.
- No register that is printed and signed each month, see the law below.
- For a cupboard without a lock the last 60 lines are shown, for a locked one the last 200. All of them stay in the database.
- The program does not order anything by itself. When the shelf runs low, the page of the shelf says so.
- Only prices for one piece can be chosen. A box that is sold as a whole needs a line of its own on the shelf.
- A cupboard belongs to one ward. A theatre works too, if it is written down as a ward.
- Swapping between two wards goes over the shelf.

**Not proven:** no ward, pharmacy or office has used it. All goods, numbers and prices in the pictures are invented.

## The law and the rules, for part 3
Read on 29 December 2026, public pages only. **A health lawyer and a pharmacist have to check our reading.**

| What we read | What it means for us |
|---|---|
| [Regulation 36](https://www.acts.co.za/medicines-/n859_36__register_for_specifie), the register for some medicines: date, from whom or to whom, the amount in words and figures, who prescribed it, the number that is left on the last day of each quarter, kept for five years. A register on a computer is printed each month, dated and signed | We have date, person, amount in figures, both names and what is left. **We do not have: the amount in words, who prescribed it, and the monthly print.** The page does not say a word about wards. So we never call it the register, and each hospital keeps its own until a lawyer has answered |
| [Regulation 38](https://www.gov.za/sites/default/files/gcis_document/201708/41064gon859.pdf), medicines in hospitals: we know that it exists, and **have not read it** | To ask, before a real hospital puts a Schedule 5 or 6 medicine into a cupboard here |

## What studies say, for part 3
- [KwaZulu-Natal](https://ojs.sabinet.co.za/index.php/sapj/article/view/3865): walking through the wards and looking for medicines that end soon moved goods for more than R31 000 to places where they were needed. So "ends soon" stands on each cupboard.
- [A hospital in Johannesburg](https://core.ac.uk/download/188773296.pdf): medicines for R838 029 ended in 42 months, about 0.6% of what was spent. So the saving is real, and not huge.
- [Eight places in the north of KwaZulu-Natal](https://link.springer.com/article/10.1186/s12913-023-10096-4): too much, too little and ended medicines at the same time.
- [Yale-New Haven](https://www.isixsigma.com/?p=1570): in 2003 only about 36% of the things to charge were written down on the wards. Old, from another country, and told by the project itself. We promise no number.
- [Better numbers in cabinets](https://pubmed.ncbi.nlm.nih.gov/27646814/): empty places each week fell from 3.2% to 0.5%, after somebody had worked on how much belongs in them.
- [A review from Canada](https://pmc.ncbi.nlm.nih.gov/articles/PMC4006759): **no firm proof that cabinets with a motor lower harm or costs.** So we do not say that a hospital needs one.

## Leaders, part 3
| Who | What they do | What we saw as a gap |
|---|---|---|
| [Omnicell](https://www.omnicell.com/points-of-care/xt-automated-supply-dispensing-cabinets/) | Cabinets that open one drawer, count, and write down who took what for whom | **Far ahead: the drawer itself knows.** It needs a machine on each ward |
| [Infor](https://www.infor.com/blog/optimizing-supply-availability-for-nurses) | Goods of the whole hospital, and orders by themselves. In a survey of its own, about a third of nurses looked for things for more than 20 minutes a shift | Made for large groups |
| [Compucare, in South Africa](https://www.streets-heaver.com/private-healthcare-software-south-africa/) | A program for private hospitals, with many years of use | Its public page tells nothing about cupboards of the wards, so we cannot compare |

**Better in our design:** works with a normal cupboard and a phone; two people between shelf and ward, and what got lost stays in sight; a batch that is pulled back is found on each ward and with each patient; what has no price is said and never counted as zero. **Not better:** no scanner yet, no drawer that counts, no orders by themselves, no real use.

---

## Choices in part 4
| Question | Chosen | Also possible |
|---|---|---|
| What does a scan say? | **"Fits a signed line" or "stop". Never "right", and never "give it"** | A green tick: then nobody looks at dose and time |
| What comes first? | The band. Then every box is compared with this patient, until somebody says "next patient" | Any order: a box would belong to whoever was scanned last |
| Another band in between | A red stop with both names. It does not change the patient by itself | Change quietly: just the mistake that scanning should find |
| What is compared? | Name and strength, letter by letter. "10MG" and "10 mg" are the same, "10" and "100" never | A list of medicines from us: needs a licence |
| Another name on the box | The pharmacist writes the pair with the source, **a second person signs it** | One person alone: one mistake would then count for every patient |
| Order of the stops | Pulled back, ended, allergy, not on the list, another strength, signature, open question of the pharmacist | |
| The code has no batch | It says so, and asks to read the box | Quiet: somebody would think that it was checked |
| Things without a code | Own label: a letter, eight figures, and two that prove them. A thing of one batch keeps its code | The number of our database: long, and one wrong figure could be another thing |
| Label for each patient's dose | Not now. A label says what is in it, not for whom | Belongs to the pharmacy that packs doses. To ask in the pilot |
| Printers | The page has exactly the size that the hospital wrote, and its computer prints it | Speak to each printer: every brand has its own language |
| When is a scanner good? | **200 right ones in a row on a sheet of codes that belong to nobody.** One wrong one, and the row begins again | "It works": that is how scanners that drop a sign come to a ward |
| Somebody scans the wrong square of the sheet | "That was number 5". It does not count against the scanner | |
| A real band on the test page | Refused, and nothing is written down | |
| Too fast | The next code waits and is not lost | |
| Switch | `ward-scans`, for hospitals. Needs beds and the admissions desk. To compare it needs `stay-medicines` | |

## Part 4 in short
**Nurse, website with a scanner, care app with the camera:** one field that is always ready. Band, then box. A stop is red, on top, heard and felt (the phone shakes).
**Cupboards of the wards:** scan the band to choose the patient, scan what you take, and it counts one more. Labels for things and for the cupboard itself.
**"Scanners and labels":** each device with its row of right ones and what makes trouble, scans of 14 days as a chart, what was stopped, pairs of names, size of labels.
**Test sheet:** twelve codes. Two of them carry an invisible sign that some scanners drop; then the batch would be read wrong. The page notices it and says what to turn on.

**Database, only added:** `ward_scans`, `scan_labels`, `scan_names`, `scan_devices`, `scan_tests`, `label_settings`. Scans, tests and labels cannot be changed or deleted. **API v1, added:** `/ward-scan`.

**Found while testing:** a second scan that came before the first answer was lost: repaired, it waits now. In the newest Chrome the page went white after a scan: repaired. On a phone the answer stood below the edge of the screen: it stands on top now.

**Limits:**
- **It does not know the dose, the time or the way.** "Fits" is the smallest check, not the last one. That a medicine was given is written in part 5.
- Words are compared. A medicine of the same family is not found, and an allergy only when it is the same word.
- Somebody can scan a copy of a band at a door. We say "at the wrist, never a copy", and cannot see it.
- Without internet there is no scan. The page says so, and people look with their eyes, as before.
- The website uses a scanner. The camera works only in the care app.
- The test sheet has QR squares. Boxes carry Data Matrix, which looks a little different, so the sheet asks for ten real boxes too.
- One scan is one piece in a cupboard. A box of 28 is not opened by the program.
- A test of a phone camera is typed in by the page of the website; the care app has no test page yet.

**Not proven:** no real device, band or box was used. Names, codes and medicines in the pictures are invented.

## The rules, for part 4
Read on 29 December 2026. **A pharmacist has to check our reading.**

| What we read | What it means for us |
|---|---|
| [SAHPRA, October 2025](https://www.sahpra.org.za/wp-content/uploads/2025/10/HPA16-202526-Industry-Comms-for-Traceability-Guideline-publication.pdf): makers have to put product number, end date and batch into a code, also on blisters and bottles. Imported from 1 October 2027, made in the country from 1 October 2029. A number for each single pack two years later | We read exactly these parts. **Until then many blisters have no code, or one without a batch.** So own labels are needed for some years. The page names no duties of hospitals |

## What studies say, for part 4
- [Cochrane, 2021](https://pubmed.ncbi.nlm.nih.gov/34822165/): scanning **may** lower mistakes with medicines. Two studies, and the authors are not very sure.
- [Four hospitals in the Netherlands](https://pmc.ncbi.nlm.nih.gov/articles/PMC7646849): in about two of three times somebody went around the scanning, and then mistakes were about three times as frequent. Most often nobody scanned at all, or the patient had no band. So "no band" and "not read" are counted on our page.
- [Why people go around it](https://pmc.ncbi.nlm.nih.gov/articles/PMC2442264): 31 reasons, among them torn codes, wet bands, and bands stuck to doors. A tested scanner and a label that can be printed again take away some of them, not all.
- [Epic, 2024](https://www.epicresearch.org/articles/improved-barcode-scanning-for-medication-administration-with-mobile-devices-compared-to-standalone-scanners/): people scan more often with a phone than with a scanner at a computer. It is a study of the maker itself. So the phone comes first here too.

## Leaders, part 4
| Who | What they do | What we saw as a gap |
|---|---|---|
| Epic, [Rover](https://consultqd.clevelandclinic.org/mobile-app-makes-it-easy-to-deliver-meds) | Band and medicine with a phone, and the giving is written at once | **Far ahead: hundreds of millions of real scans** |
| South Africa: [Netcare](https://gs1.org/insights-events/case-studies/netcare-investing-gs1-standards-and-quality-product-information-patient-safety) | Scans codes of products from the pharmacy to wards and theatres | **Far ahead: real hospitals, and makers who changed their codes for it.** Built for the own group |
| [Scandit](https://www.scandit.com/partners/epic-android/) | Reads damaged codes with the camera | Costs money, and is only the eye. Possible later |

**Better in our design:** a test for each scanner that anybody can do; it says loudly what a code does not say; pairs of names need two people; words that never say "right". **Not better:** no real scan yet, no dose and time, no camera software for torn codes.

---

## Choices in part 5
| Question | Chosen | Also possible |
|---|---|---|
| Who gives the medicine? | **A person, who writes it down with one tap.** The program compares with what a doctor signed, and stops | A green light: then nobody looks any more |
| Which times? | Only the signed ones, from the signature on until it is stopped. Each time gets one answer: given, refused, not given, or "comes later" | Free text: then nobody can count what was left out |
| What is late, what is missed? | **Only what the hospital writes and a second person signs.** Without a rule the page says "35 min ago", and nothing more | Minutes from us: a decision about health |
| Which medicines need two people? | The hospital writes schedules and words. We name none | A list from us |
| When does the second person look? | **Before it is given.** Prepared, looked at, given: three steps with two names. Never the same person | A second name afterwards: a signature, and not a look |
| Nobody can come | Possible with a reason, and it is counted | Not possible: then people sign for each other |
| No scan possible | Possible with a reason, and it is counted. The server looks itself if both scans are of this person, this patient, the last 30 minutes and a box that fits this very line | Believe what the page says |
| Allergy, nothing by mouth, too early | Words that stay, for example which doctor was asked | A click on "yes, I know" |
| Open question of the pharmacist, a signature that does not fit, a stopped line | **No words open it.** A doctor has to do something first | |
| Only when needed | The most in a day and the hours between, as the doctor signed them. The page says from when it is possible again. A changed line counts together with the one before | Numbers of a book: needs a licence |
| A mistake | Taken back with a reason. The old line stays readable, and what came from a cupboard goes back into its book | Change or delete |
| Written down later | With the real time, at most 24 hours back, and why | |
| The cupboard | After a scan the nurse can count the same box out of the cupboard. Two boxes that differ are refused | Take it off by itself: we do not know how many are in the hand |
| Without network | A paper for each patient with the next 12 hours. It is typed in afterwards | |
| The patient | Sees nothing new. That needs a release by a person | |
| Switch | `medicine-round`, for hospitals. Needs `stay-medicines`. More with `ward-scans` and `ward-stock` | |

## Part 5 in short
**Nurse, website, "Medicine round":** what is to give now with the longest wait first, the next 12 hours by the hour, what a colleague has prepared, and 14 days as a chart: given, not given, and nobody wrote anything.
**One patient:** band, box, and the line that fits opens by itself. One tap writes it down. Below: what stands written, with names, reasons and batch.
**Rule of the hospital:** three times in minutes and which medicines need two people. One person writes it, another one signs.
**Care app:** the same round and the same page at the bed, with the camera.

**Database, only added:** `medicine_gives`, `medicine_round_rules`. What was written cannot be changed or deleted. The database itself refuses a second answer to one time, and one person in both places. **API v1, added:** `/ward-medicine-round`, `/stays/{stay}/give`.

**Found while testing:** a line that the pharmacist had asked about stood in the round like any other. It says "stop" there now. For half an hour of our tests, calls to a doctor were missing in the number of the menu, because two parts of the program had the same name. The tests on GitHub stopped it before it was merged.

**Limits:**
- **It does not know if a medicine helps or harms.** No doses, no medicines that do not go together. That needs licensed medicine data.
- "Given" is what a person says. Nobody can prove here that it was swallowed.
- No sound and no message when a time comes. The list looks for news every 30 seconds while it is open.
- Without internet the paper is the only way. The app does not keep the round on the phone.
- A drip that runs for hours is one time here, without a speed and without an end.
- **It is not the register for Schedule 5 and 6.**
- What the ward has for times that were left out is only shown. Nobody is told by itself.
- To take back a mistake, or to write something down later, use the website. The app shows it only.

**Not proven:** no nurse, no patient and no real medicine. Names, medicines, times and the rule in the pictures are invented.

## The rules, for part 5
Read on 29 December 2026, public pages only. **A health lawyer and a nursing lead have to check our reading.**

| What we read | What it means for us |
|---|---|
| [Rules about what nurses may not leave undone, 2014](https://www.acts.co.za/nursing-act-2005/r767_chapter_2): clear and true records of all that was done, and a duty to know who the patient is | Each line has a name and a time, cannot be changed, and the band comes first. The page says nothing special about giving medicines |
| [The older rules of the nursing council](https://sanc.co.za/?p=2840) | **To ask: who may give what, and may this record take the place of the paper?** |

## What studies say, for part 5
- [Eight public hospitals in Gauteng](https://repository.nwu.ac.za/handle/10394/26362): somebody watched 1,847 medicines being given and saw 296 mistakes. Most were a wrong time or a medicine left out. **What people skipped most often was to make sure who the patient is.** So the band comes first here.
- [Another South African study](https://www.scielo.org.za/j/hsa/a/GZV9jwZRTZh3DNBxyMyT5Gk/?lang=en): the most frequent problem was not to get the medicine at all.
- [756 doses that were left out](https://pmc.ncbi.nlm.nih.gov/articles/PMC2213483/table/tbl2): for more than a third nobody had written why. So "nobody wrote anything" is a colour of its own in our chart.
- [Two people, 13 studies](https://pmc.ncbi.nlm.nih.gov/articles/PMC7362775): **not enough proof that a second person lowers mistakes**, and it was done in only 52 to 97 of 100 cases. So the hospital decides for which medicines, and we do not promise anything.

## Leaders, part 5
| Who | What they do | What we saw as a gap |
|---|---|---|
| Epic, [Rover](https://consultqd.clevelandclinic.org/mobile-app-makes-it-easy-to-deliver-meds) | Both scans with a phone, and the giving is written at once | **Far ahead: used every day in large hospitals, with licensed medicine data** |
| South Africa: [Netcare CareOn](https://netcare.co.za/NewsHub/Articles/pioneering-electronic-medical-record-system-a-game-changer-for-hospital) | A file without paper in its own hospitals, medicines too | **Far ahead: real wards.** Built for the own group |
| [Four hospitals in the Netherlands](https://pmc.ncbi.nlm.nih.gov/articles/PMC7646849), with scanning in use | People went around the scan in about two of three times | Our answer: it is possible without a scan, but only with words, and the number stands on the page |

**Better in our design:** the second person looks before it is given, and not afterwards; "nobody wrote anything" is shown and never hidden; nothing is called late that the hospital has not called late; shelf, cupboard, scan and giving are one chain with one batch. **Not better:** no medicine data, no drips, no reminder with a sound, no real use.
