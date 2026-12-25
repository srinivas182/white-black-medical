# Sprint 7: Online care and prescriptions

Started 25 December 2026. Four parts, each its own pull request.

**Aim.** See a doctor from home, and get a legal prescription.

| Part | What | State |
|---|---|---|
| 1 | Online visits: waiting room, consent, video, voice, chat with photos | **Done** |
| 2 | Prescriptions: signature, allergy and clash warnings, page for the pharmacy | Next |
| 3 | Branches and orders: accept in time, stock by batch, HQ moves late orders | Planned |
| 4 | Safe updates: a few centres first, automatic go-back, health checks | Planned |

**Finished when** a call works on a slow line, by voice at least. **From others:** contract for the call service, accredited signature service, licensed medicine data.

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Video first or chat first | The patient chooses: video, voice or only chat. The page says which one needs little data. In South Africa a large telehealth app says that [58% of its users write, because data is expensive](https://www.trtafrika.com/article/18255155) | Video for all: many cannot pay for it |
| Weak line | After about 12 seconds of a weak line both pictures go off by themselves and the voice goes on. The patient turns the picture on again. When the voice is weak too, the page offers the chat and the phone | The call breaks off |
| Who carries the call | A service behind a connection, first LiveKit: open source, so HQ can also run it in the country. Keys in Settings, of HQ or of the centre. **Costs and contract: the owner decides** | One built in: then we can never change it |
| Can that service look in | No. Picture and sound are locked on the phone and opened on the computer of the doctor. The service gets no name, only a number | Trust the contract |
| No service connected | The waiting room and the chat work. For the voice the doctor calls by phone | Online visits closed |
| Recording | Never. There is no button | With consent: storage, a risk, and more law |
| Consent | Before each visit, in short sentences, with the way out: come in person. Kept with day, time and version | One yes for ever |
| Where is the patient | Asked each time. In an emergency the doctor must know where to send help | Ask when it happens: too late |
| Who is it | The doctor says how: ID held into the camera, or known. Without this the visit cannot be finished | Trust the phone number |
| Chat and photos | They belong to the file and stay. Nobody can change or delete a line. Photos are drawn again (no place, no hidden data) and locked | Gone after the call: not allowed by the HPCSA |
| Phone apps | Waiting room and chat are in the app. The call itself opens in a safe browser page with a link that works once. **Reason:** a call built into the app has to be tested on real phones, and that needs the Expo account | Build it in untested |
| First visit online | Allowed, the doctor decides. HPCSA booklet 10 of 2021 allows it when it is best for the patient. The end of each visit asks: enough, or come in | Only known patients |

## Part 1
**Patient (website and app):** on an online visit "Go to the online waiting room", open from half an hour before. Read five short points, choose video, voice or only writing, try camera and microphone, say where you are. Then wait, write and send photos. When the doctor opens the door: one green button. After the visit: how it ended, and what was written.

**Doctor, nurse and care team (website and care app):** new menu "Online": who waits, how long, what they want. In the room: the call, the chat, allergies the patient wrote, the place, and the own note next to it, kept while typing. Finish with how it ended and how the person was known. Then sign the note.

**Desk:** sees who waits and can send the link. Not the chat, not the photos.

**How the weak line works.** Every 4 seconds the page looks at the line. Three weak looks: both pictures off, voice goes on. Five more: chat and phone are offered. After three good looks the picture is offered again, a person decides (`packages/domain/src/room.ts`, tested).

**Who can look in.** A ticket opens one room for one side for 5 minutes, and only after the doctor has opened the door. Picture and sound are locked with a key that only our server gives to both sides. The call service sees a number, no name.

**Database:** calls, call_lines (per centre, protected, lines only added to). Photos on the disk of papers, locked.

**API v1, added:** `/me/visits/{link}/{id}/online/…` and `/centres/{centre}/visits/{visit}/online/…` with `now`, `lines`, `ticket`, `door`, and `agree` for the patient, `admit`, `invite`, `finish` for the centre. `/centres/{centre}/online`.

**Settings:** a card "Video and voice calls" for HQ (can be shared with centres) and for each centre. A connection counts only after its test. Module "Online visits": in the packages Medical centre and Hospital, else R149 a month. HQ can change both.

**Scheduler:** `online:remind`, every 5 minutes: the link goes out half an hour before.

**Found and repaired while testing:** the patient read the name of the booked doctor when a colleague had opened the room. Now it is the name of who is really there. A patient at home got a number on the screen of the waiting room, now not any more.

**Limits:** only two people in a call, no interpreter and no family from another place (sprint 9). No sharing of a screen. In the apps the call opens in the browser of the phone. From the care app no photos can be sent, and the note is on another page. The chat asks every 3 seconds, there is no push message to the phone yet (sprint 11). The practice number of the doctor is not in the yes, HPCSA booklet 10 asks for it: it comes with prescriptions (part 2), where we need it too. Old browsers that cannot lock the call are refused.

**Not proven:** no doctor and no patient has used it. The call was tested between browsers with a made-up camera, straight and through a real LiveKit server (1.14.1, in our checks on GitHub), not on real phones and not on a real 3G line. The weak line was played by us. A lawyer has not read the five points.

## Leaders, part 1
From public pages, 25 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| Doxy.me | [Waiting room, chat and calls with sound only](https://doxy.me/en/media/blog/patient_queue), [forms for a yes](https://doxy.me/en/product/overview) | The simplest one, no account for the patient. Ours needs a sign-in, but the visit, file and note are one, and a weak line goes to voice by itself |
| Healthbridge Telehealth, South Africa | [Link in the reminder, waiting room, file and bill in one](https://healthbridge.co.za/?p=2432) | Ahead: notes from speech, real use. We have the chat with photos and the choice of the patient |
| Kena Health, South Africa | [58% of its users write, because of the cost of data](https://www.trtafrika.com/article/18255155) | They have their own doctors. We learned from them: writing only is a full visit here |
| Udok, South Africa | [Video, voice or chat, with file and prescription](https://www.itweb.co.za/article/udok-takes-connected-healthcare-beyond-the-video-consultation/O2rQGqAEgO1qd1ea) | Ahead: prescriptions (our next part) and pharmacies |

Rules read: [HPCSA booklet 10, December 2021](https://foh.fra1.digitaloceanspaces.com/activity/14666/article/RnMy1UigBepNcPjogLRmHxE8VCYh47hOUueRcZq9.pdf): a yes to the visit and to the technology, who both sides are, everything written goes into the file, and nobody works only from far away.

**Our score, own judgement, minimum 9:** waiting room and yes 9, chat with photos 9, privacy of the call 9, weak line 9 by rule and test, note next to the call 9, look 9. Calls in the phone apps **7, below our minimum**: they open in the browser. The call as a whole **8, below our minimum**, until it has worked on real phones and a real slow line. More than two people **0**.
