# Sprint 5: Nurse, passport and shop window

Started 24 December 2026. Four parts, each its own pull request.

**Aim.** Care begins, and patients see their own records.

| Part | What | State |
|---|---|---|
| 1 | Nurse: vitals with trends, how urgent, treatment and items used, warning levels that stay off until a doctor approves them | **Done** |
| 2 | Health passport: one timeline with the source of each record, medicines, papers by photo with a safe upload | Next |
| 3 | Store catalogue: products, vendors, licence dates, HQ approves products | |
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
