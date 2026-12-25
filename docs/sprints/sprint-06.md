# Sprint 6: Doctor and sharing

Started 25 December 2026. Four parts, each its own pull request.

**Aim.** The doctor writes, signs and sees shared history.

| Part | What | State |
|---|---|---|
| 1 | Share the passport with consent: a request, a code, what and how long, who looked, stop | **Done** |
| 2 | Doctor's page and note: the story on one page, note, sign and correct | Next |
| 3 | Buy equipment: compare, the owner approves, the vendor is paid directly | |
| 4 | Safety centre: who opened what, incidents, backup and restore test | |

**Finished when** nothing opens without consent, and the restore test works. **A health lawyer has to confirm the rule for the photo and for emergencies.**

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| How does a doctor get in | The patient makes a code of 8 numbers in the app and tells it to the doctor. It works once, for 15 minutes, and only when the birth date in the file fits | A list of doctors to tick: a tap by mistake opens everything |
| A centre asks first | Possible when the patient has connected this centre. The patient chooses, and gets the same code | A yes in the app without a code: somebody with the phone could say yes from anywhere |
| The patient has not connected the centre | The page tells the doctor to ask in person. We do not write to the phone in the file: that would tell a stranger where somebody is a patient | A message to that phone |
| Reasons | Four fixed ones | Free text: a doctor could write an illness, and it would stand on a phone |
| Photo | A person compares the photo of the ID with the face, and says so. No picture is taken | Face recognition by machine: a contract, a cost, and a hard legal question |
| Who sees it at the centre | The people who give care there. Not the desk. Each look has a name | Only one doctor: the nurse asks everything again |
| What is shared | The patient ticks: medicines and allergies, visits, measured, treatment, papers. And can leave out a centre | All or nothing |
| Something was left out | The page always says "this may not be all", also when nothing was left out | Tell the doctor what is hidden: then it is not private |
| How long | 1 hour, 1 day, 7 days or 30 days | Without an end |
| Copy into the file | No. When the time is over, the centre sees nothing any more. The doctor writes what counts into the own note | A copy: stop would mean nothing |
| Children from 12 and other adults | A share holds only what this account sees itself: own words, never what a centre wrote. For an adult you say that you asked | |
| Emergency without a yes | Not built. Off until a lawyer has confirmed the rule | |

## Part 1
**Patient (website and app):** "Share with a doctor" in the passport. Choose what, from which centres and for how long. The code in large numbers. Who can read it now, who looked, stop, and what was before. A centre that asks stands on the first page too.

**Centre (website and care app):** "Health passport" on the file, only for people who give care. Type the code and say how you know the person, or ask the patient. Then allergies first, medicines, values over time from all centres, the story, papers.

**How it stays separate.** The page of the doctor stands outside the centre. It goes in, checks the role and the yes, writes the look down, and comes out. Only then the story is put together, centre by centre. No centre gets near the tables of another one (`app/Sharing/SharedPassport.php`).

**Rules that end a share by themselves:** the time is over, the patient stops it, a new code for the same centre, the birth date or relation of the person changes, the phone number gets a new owner, two files are put together. A child who turns 12 while a share is open: what centres wrote is gone from the page that day.

**Database:** passport_shares (nothing about health in it, the code only as a fingerprint), passport_looks (only added to). Both are in the download under Privacy.

**API v1, added:** `/me/share`, `/centres/{centre}/patients/{patient}/passport` with `/ask`, `/open` and `/papers/{id}`. `asked` at `/me/people` and `/me/passport`.

**Also repaired:** tick boxes in the patient app did not tell a screen reader if they were ticked, also under Privacy. Long words on a choice ran off the edge of a phone.

**Limits:** the patient needs the app or the website, so a person without a phone cannot share. Only centres on this platform. A code from one cell does not work in another one. Notes of doctors come with part 2. Several looks within ten minutes are one line. Emergency access is not built.

**Not proven:** no doctor and no patient has used it. A screen can be photographed: nobody can stop that. A lawyer has not read the rule for children, for other adults, and that a doctor keeps no copy.

## Leaders, part 1
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Epic, Share Everywhere | [A code that the patient makes, up to 60 minutes, with the birth date. Closed when the doctor signs out](https://shareeverywhere.epic.com/FAQ) | They reach any doctor with a browser, also outside Epic. Ours needs a centre on our platform, but the patient chooses parts, centres and time |
| ABDM, India | [Requests that the patient changes, grants, refuses and takes back](https://kiranma72.github.io/abdm-docs/5-building-a-phr-app/managing-consents/index.html) | A whole country, many products. Our model in small |
| myGC (GoodX) | [Documents shared with a practitioner of your choice](https://learning.goodx.co.za/mod/page/view.php?id=4995) | They share single documents. Ours is one story from several centres, with an end and a list of looks |

**Our score, own judgement, minimum 9:** consent and control 9, who looked and stop 9, reading for the doctor 9, look 9. Reach **5, below our minimum**: only our own centres. People without a phone **2**. Emergency **0**: waits for a lawyer.
