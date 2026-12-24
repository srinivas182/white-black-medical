# Sprint 5: Nurse, passport and shop window

Started 24 December 2026. Four parts, each its own pull request.

**Aim.** Care begins, and patients see their own records.

| Part | What | State |
|---|---|---|
| 1 | Nurse: vitals with trends, how urgent, treatment and items used, warning levels that stay off until a doctor approves them | **Done** |
| 2 | Health passport: one timeline with the source of each record, own medicines and allergies, papers by photo, birth date at the door | **Done** |
| 3 | Store catalogue: products, vendors, licence dates, HQ approves products | Next |
| 4 | Support: requests from centres, timed access with a yes from the centre, first Ask me | |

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
