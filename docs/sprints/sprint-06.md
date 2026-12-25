# Sprint 6: Doctor and sharing

Started 25 December 2026. Four parts, each its own pull request.

**Aim.** The doctor writes, signs and sees shared history.

| Part | What | State |
|---|---|---|
| 1 | Share the passport with consent: a request, a code, what and how long, who looked, stop | **Done** |
| 2 | Doctor's page and note: the story on one page, note, sign and correct | **Done** |
| 3 | Buy equipment: compare, the owner approves, the vendor is paid directly | Next |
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

## Choices in part 2
| Question | Chosen | Also possible |
|---|---|---|
| Shape of a note | Six parts in simple words: why the person came, what the person tells, what I found, what I think it is, what we do, for the patient. All can stay empty except one | One large field: nobody finds anything again |
| When does it count | When it is signed, with name and time. Before that only the writer sees it. It is kept while typing | A button to save: forgotten once is enough |
| A mistake in a signed note | A new version with a reason. The old one stays and can be read. Only the writer can do it, others write an own note | Change the note: not allowed by the guidelines of the HPCSA |
| Written on a later day | Possible, with a reason that stands next to it | Put back the date without a word |
| Who reads notes | People who give care. Not the desk, not an owner or manager without a care role, not a community health worker, not HQ | Everybody in the centre |
| Private note | Only the writer reads it, others see that it exists. A counsellor starts with this | Hide that it exists: then a colleague asks nobody |
| What the patient reads | The part "for the patient" always. All of it only when the writer opens it, and can close it again. Under 12 years also the parent, from 12 not | Everything at once: a word about cancer read alone at night |
| Diagnosis codes (ICD-10) | Not in yet, plain words. WHO gives licences for use in software that is sold. **We need one, or a written answer, before sprint 14 (claims)** | Load the table of the Department of Health: free to download does not mean free to sell |
| The computer and the diagnosis | It never suggests one. AI drafts come in sprint 8, and a doctor signs | |
| Copy the last note | Not offered: old findings get copied as new ones | |

## Part 2
**Doctor and care team (website and care app):** "Story and notes" on the file. Everything about the care of one patient on one page: allergies or that they are not known, who cannot wait, values far outside, next visit, what the patient wrote, values over time, and the story with a search and filters. The passport of other centres stands in the same story while the patient shares it, with the name of the other centre.

**Note:** kept while typing, the values of today with one tap, sign, correct, private, written later, let the patient read it. "Notes that are not signed" on the first page.

**Patient (website and app):** notes in the passport, as far as the writer lets them. "Notes of doctors that you can read" is a new tick when sharing. Notes are in the download.

**Database:** notes and note_openings (only added to, the database refuses a change), note_drafts. All per centre, protected, words locked. The log says that there is a note, never what stands in it.

**API v1, added:** `/patients/{id}/story`, `/note/draft`, `/notes`, `/notes/{id}/correct`, `/notes/{id}/open`. `can.notes` and `drafts` at home of a centre. A line of the kind `note` in the passport.

**Limits:** laboratory results do not come in yet (sprint 10), and the page says so. Correcting and "written later" are on the website only. No pictures, drawings or files in a note, no templates of the centre, no letters or sick notes, no second signature by a senior doctor (sprint 8). When two screens are open, the last typed draft counts. A private note of somebody who left the centre cannot be read by anybody: this needs a rule. The desk sees in the log that a note was signed.

**Not proven:** no doctor has written a real note. We have not measured how long it takes. A lawyer has not read the rule for private notes.

**Found by the full browser run and repaired:** pages that load themselves (queue, bill, visit) could swallow the next message on the screen, and they kept the lock after 30 quiet minutes from ever starting. Now such a reload keeps nothing in the session (`QuietReload`). For the desk this means: a queue page that nobody touches for 30 minutes asks for the second step again.

## Leaders, part 2
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Healthbridge Clinical, South Africa | [Summary with allergies and chronic conditions, time line of visits](https://healthbridge.co.za/healthbridge-clinical/), [results of three large laboratories in one place](https://healthbridge.co.za/healthbridge-clinical-go/), notes from speech | Ahead of us: laboratory results and speech. We show the story of other centres in the same page, with a yes |
| GoodX, South Africa | [One time line with pathology, notes, recordings and operations](https://learning.goodx.co.za/mod/book/tool/print/index.php?id=8072) | Ahead of us in what is connected |
| Elation Health, USA | [Signed notes are amended, with a trail of the changes](https://help.elationhealth.com/s/article/Visit-Note-Documentation-Guide-Amending-signed-Visit-Notes) | The same idea. Ours always asks for a reason |

Rules read on 25 December 2026: [HPCSA on patient records](https://www.hpcsa-blogs.co.za/patient-records-hpcsa-ethical-principles-and-professional-conduct/), [draft of booklet 9 from 2022](https://www.hpcsa-blogs.co.za/wp-content/uploads/2022/11/Booklet-9-Keeping-of-Patient-Records_Review-Draft_-FINAL_Sept-2022.pdf), [WHO on licences](https://webarchive.library.unt.edu/web/20161225013120/http://www.who.int/about/copyright/en).

**Our score, own judgement, minimum 9:** story on one page 9, sign and correct 9, privacy of notes 9, look 9. Speed of writing **6, below our minimum**: no speech and no templates. Results **2**: no laboratory yet. Diagnosis codes **0**: licence.
