# Sprint 17: Payments matched, second country prepared

Started 27 December 2026. Five parts, each its own pull request. Demo: one day of payments of medical aids is matched in minutes.

| Part | What | State |
|---|---|---|
| 1 | Repeats and delivery: ask for the next prescription, ready, sent, handed over, a code at the counter and the door (roles 51, 63) | **Done on our side. No pharmacy, driver or patient has used it** |
| 2 | Checks and policies: walks with photos, policies with sign-off, risk list, checklists with proof for inspections (role 19) | Next |
| 3 | Match payments: files of the bank and of medical aids, short payments, statements and payment plans (roles 15, 16) | |
| 4 | Country kit: language, money, tax and rules per country, own data place, a test country (role 2) | |
| 5 | Real machines: three machines of the pilot laboratory, a person confirms, by hand when it fails (role 31) | |

**Finished when** 95% of payments match without typing. **From others:** list and manuals of the machines from the laboratory.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Does the patient ask for each repeat? | **No, when the doctor has allowed it already:** then the patient goes to any pharmacy, as since sprint 7. Only when all is used up, the patient asks | Ask each time: more work, and no safer |
| What is a "yes"? | **Only a new prescription with a signature.** The old medicines stand in the form, the doctor changes and signs. The program never answers | A button "yes": then nobody has looked, and the law wants a prescription |
| Who answers | Yes and no: who may write prescriptions. "Come first": all of the care team, so a nurse can stop a danger | Only doctors: slower |
| What the patient says | Has something changed? Yes or no has to be chosen, then in own words | A form with questions about illness: that is medicine |
| How fast | Two working days, then red. **Our own number** | Each centre chooses: later |
| When is the next one due? | The doctor types the days between two times. **The program never works out how long a pack lasts** | Amount divided by dose: wrong as soon as somebody writes "when it hurts" |
| Schedule 5 | Days between two times must be written. That was missing since sprint 7, and is repaired | |
| Earlier than the day | Only with a reason in the words of the pharmacist | Block it: people travel |
| When does it count as given? | **When somebody has it in the hand**, not when it is packed. Until then it is held, so no second pharmacy gives it too | At once: then a parcel that came back is missing |
| Who may take it | The patient, or one person whom the patient named. Naming is the yes in writing | Whoever opens the door: against the rules |
| The code | Six numbers. Only the patient has them, in the message and the app. **Not the pharmacy, not the centre, not the driver** | The pharmacy sees it: then it proves nothing |
| No phone, or five wrong tries | At the counter, with an ID and a reason. At the door never | |
| Schedule 6 | Only at the counter, no repeat, and the patient cannot ask without a visit. **The first is our own careful choice** | |
| Courier company | Only medicine that is repeated, as the Pharmacy Council says. Somebody of the pharmacy may bring all but Schedule 6 | |
| Who brings it | An own page without account: pharmacy, cold or not, who may take it. **No patient, no medicine** | Our delivery app: that is for vendors, and needs an account |
| Money | None. The patient pays the pharmacy as always | |
| Switch | `repeats` | |

## Part 1 in short
**Patient, website and app:** what comes next for each medicine, ask for a new one, the answer in the words of the doctor, ready or on the way with the six numbers, who else may take it.
**Centre, page "Repeats":** who waits and how long, yes, no or come first, who has not collected the next one, where the medicine is, answered in time, ready in time, handed over, how it ended. **Care app:** questions of patients, and the form with the old medicine in it.
**Pharmacy, `/rx`, still without an account:** ready, handed over, sent with a label for the outside, back. **Whoever brings it, `/drop`:** the six numbers, or why it did not work.
**By itself, once each:** a reminder five days before the next one, and one when something waits for three days. Without a word about medicine.

**Database, only added:** `repeat_asks`, `repeat_calls` and `script_parcel_lines` (nobody can change a line in these two), `script_parcels`, `script_parcel_links` (no name in it), one column on `shelf_gives`. **API v1, added:** `/me/scripts/{link}/{script}/ask`, `/off`, `/receiver`, `/centres/{centre}/repeats`, `every` and `ask` for a prescription. **One thing is stricter:** a repeat of Schedule 5 without `every` is refused, because the law wants it. **Messages, added:** repeat_answer, repeat_due, parcel_ready, parcel_waits, parcel_sent, parcel_missed. **Scheduler:** `repeats:remind` 10:40. **Demo:** `demo:centre <phone> <name> --repeats=<phone of a patient>`

**Found on the way, and repaired:**
- The strict rule "tell no other site where you come from" was overwritten on all pages with a code or link: pharmacy, laboratory, courier, medical aid, inspector. Now it holds, with a test.
- The list of messages showed codes that belong to the patient, also the code for a driver since sprint 9. Now the team sees that there was a code, not which.
- The label for the outside printed the whole page, with the name of the patient. Now only the label.
- The patient had to look for the parcel at the end of the page. Now it stands on top.
- Imaging, since sprint 13: a picture that goes on over midnight was offered as a free time on the next day, and then refused. A browser test found it late in the evening. Now the list knows it, with a test.

**Limits:** the own dispensary of a centre prepares and hands out at the counter as before; **it cannot send to a home yet.** A pharmacy opens each prescription with its code, it has no list of all its parcels. No map, no route, no signature on glass. No price, no stock and no medical aid of the pharmacy. The pharmacy is not told by itself when the doctor stops something on the way: the page at the door stops it. Public holidays are not counted.

**Not proven:** no pharmacist, driver, doctor or patient has used it. No real pharmacy, courier or list of medicines is connected.

## The law and the rules, for part 1
Read on 27 December 2026. **A pharmacist and a lawyer have to check our reading.**

| Rule | Where | What we did |
|---|---|---|
| Schedule 2 to 4: repeats only as often as written, at most six months. Schedule 5: also the days between, at most six months. Schedule 6: a new prescription each time | [Section 22A(6) f, g and i](https://www.acts.co.za/medicines-/22a__control_of_medicines_and_scheduled_substances) | Checked when signing and when giving. **To ask: Schedule 5 against fear or pain has more rules (h), and we only know the schedule** |
| A prescription has to be used within 30 days | The same, 6(d) | As since sprint 7 |
| For some time twelve months were allowed for Schedule 2 to 4 | [Notice 252 of 2021](https://www.gov.za/sites/default/files/gcis_document/202103/44322gon252.pdf) | We stay with six. **To ask: does anything of it still count?** |
| In an emergency a pharmacist may give a little without a prescription | The same, 6(k) and (l) | Not in the program. The patient reads: call now when nothing is left |
| The number of repeats stands on the prescription | [Regulation 33](https://www.acts.co.za/medicines-/n859_33__particulars_which_mus) | As since sprint 7, now with the days |
| An adult takes it, over 14. Nobody there: keep it well, or bring it back | [Pharmacy Council, rule 2.7.5.2](https://www.gov.za/sites/default/files/gcis_document/201706/40892gon431.pdf) | A tick at the door, and "I bring it back". **To ask: the Act speaks of 12 years in another place** |
| Somebody else only with the written yes of the patient | The same, 2.7.5.3 | The patient names the person. **To ask: is a tap in the app "in writing"?** |
| Not brought by a pharmacist: written instructions, leaflet | The same, 2.7.5.2(b) | A tick before it goes |
| Say that medicine is inside, prove that it came, **signed** by the patient | The same, 2.7.5.4(g) and (h) | Code, name and time. **To ask: does the code count as a signature?** |
| Who drives needs training, with a paper | The same, 2.7.5.4(d) | **Not checked by us** |
| By mail or courier: nothing for an illness of today, nothing that must be cold unless it stays cold | [Pharmacy Council, rule 1.9.7](https://www.acts.co.za/pharmacy/bn108_1_9_control_over_medi) | Refused, or an extra tick |
| POPIA: health information is a special kind | Read for sprint 10 | No medicine in a message or on the outside |

## Leaders, part 1
From public pages, 27 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [Clicks](https://clicks.co.za/repeat-meds-reminder), South Africa | Packed each month, message, collect or free delivery | **Far ahead: real shops, stock and drivers** |
| [Dis-Chem](https://www.dischem.co.za/pack-my-meds), South Africa | Message with a link to order the next one, and when it is ready | **Far ahead, the same reason** |
| [Pelebox](https://raeng.org.uk/programmes-and-prizes/programmes/international-programmes/lif/lif-entrepreneurs/advance-innovators/lif-advance-awardees-2024/neo-valentine-hutiri/), South Africa | A locker that opens with a PIN | **Ahead: day and night, no queue** |
| [NHS App](https://www.nhs.uk/nhs-app/help/prescriptions/check-progress/), England | Ask, approved or not, then each step at the pharmacy | **Ahead: millions of people, pharmacies connected** |
| [Patient Access](https://support.patientaccess.com/repeat-medication/smart-pharmacy), England | Part yes, part no, message at each step | **Ahead: connected.** Says itself that a no can come without a reason |
| [Amazon Pharmacy](https://pharmacy.amazon.com/how-it-works), USA | Packs by day and hour, tracking | **Far ahead: packing and delivery** |

**Their gap, as far as their pages show:** the shops in South Africa start at the pharmacy, at Clicks the patient collects repeats where he registered, and we found no page that shows the doctor what happened afterwards. **Ours joins patient, doctor, any pharmacy and the door,** and a no always has a reason.

**Our score, own judgement, minimum 9:** a yes only with a signature 9, the right hand 9, privacy on the way 9, a reason for each no 9, reminder without a hint 9, look 9. **Below our minimum:** pharmacies connected **0**, stock and price **0**, routes **0**, delivery from the own dispensary **0**, used by anybody **0**.

## What we need from others, for part 1
**One pharmacist, two hours:** the table of rules above, and ten made-up parcels. **One pharmacy with a driver, half a day.** **A lawyer:** a tap as a written yes, the code as a signature, twelve months. **The owner:** nothing.
