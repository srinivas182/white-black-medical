# Sprint 31: The open door

1 January 2027. Agreed with the owner today: design of the website, demo people for each role, lists of the packages, email, live tests.

| Part | What | State |
|---|---|---|
| A | One made-up person for each role, one list of numbers on the sign-in page | **Done** |
| B | What each package gets, written by HQ | **Done** |
| C | Public website with an editor for HQ | **Done. No real customer has seen it** |
| D | Sign in by email | **Done for the website. Real emails need a mailbox under Settings. The phone apps still take the phone number only** |
| E | Live tests after each update | **Done on our side. They begin when the secret stands in GitHub** |

## Decisions
1. **The made-up people stand in one file,** `packages/domain/demo-people.json`. The command, the list on the sign-in page and the live tests read the same one. Team: 082 555 00 and two figures. Tests: 082 555 90 and two figures, with a code of their own.
2. **The list is only on a test system that has a test code.** It says numbers, never a code. Who shares papers as a patient types a birth date, so it stands there too.
3. **The website is words on our design, not boxes to push around.** HQ changes texts, colours, order, two pictures, and switches parts off. So it cannot break on a phone or become hard to read: each colour is tested for contrast.
4. **Two people, as with warning levels.** The writer cannot put it online. Each version stays and can come back as a draft.
5. **Nothing invented.** No words of customers until HQ types real ones with a name. Claims for medical aids are marked as coming. Prices and lists come from Packages, never typed twice.
6. **An email is added from inside,** confirmed with a code, and the phone gets a message about it. An unknown address gets the same answer as a known one. Staff still show two things.
7. **The live tests run at GitHub.** Nobody of us sees the code. They are not one of the checks that the server waits for, because they wait for the server.

8. **One sequence, for the test system and the live one: number or email, password, second proof** (owner, 1 January 2027). On a test system all made-up people have the password and the code of the team, and the code stands for the authenticator app too, so nobody sets one up there.
9. **One field for phone and email.** The +27 goes away as soon as somebody types a letter. Who asks to join can leave an email too.
10. **The pages before the sign-in fit on one desktop screen** of 640 points high, also the second step with its picture.
11. **What is enough for whom.** A patient: a code, or password and code, or the password alone on a device of their own. Whoever works: always two different things, because a phone number can be stolen and then the codes go to the thief. HQ and owners of a centre: the app or the fingerprint is one of the two. After 30 quiet minutes one proof again.
12. **"This is my own device"** keeps a mark in the browser: 30 days for people who work, one year for patients.
13. **Passwords** have 10 letters or more. Easy ones, the own phone number and the password of the test system are refused. Only a slow hash is stored. Five wrong ones close the password for 15 minutes, a code still opens. A new password ends every other sign-in, and the phone gets a message.
14. **Fingerprint and face (passkeys)** are enough alone: they are the device and the person in one. The finger and the face never leave the device, we keep only a public key. The browser binds it to our address, so a false page cannot use it.
15. **Forgotten password.** A patient chooses a new one with a code. Who works shows the app or the fingerprint too, or the owner of the centre presses "Forgot password" under Team. That works for 24 hours, and not for owners, HQ or people who work in two places: one centre must not open the door of another one.
16. **The phone apps keep the code and the authenticator app for now.** Whoever has a password types it before an app is connected there. Password and fingerprint in the apps come later.

## Leaders, and what is better here
| | Leaders | Here |
|---|---|---|
| Price on the website | Often "ask for a quote" | On the page, with a counter |
| Try each role | A guided demo with a seller | On a test system: tap a role |
| Change the website | Another program, another sign-in | Inside HQ, with a second person and a way back |

**Not proven:** no visitor and no doctor has judged the page. Until we go live each page says `noindex`. When we go live the page needs to be written by the server too, so that search engines and AI services read it well.

## Score
Website 9.2. Demo people 9.3. Packages 9.1. Email 9.0. Live tests 9.0 once the secret is there. Our own scores.

## Menu, after the first look of the owner (1 January 2027)
17. **Long menus are read in groups.** More than nine items: one line for each group, with the sum of what waits. The group of the open page is open, and each browser keeps what was opened. A phone keeps its four items and shows the groups under More.
18. **Integrations is a page of its own,** for HQ and for owners. Settings keeps our own things: company, look, texts, apps, packages.

## Twelve stories for testers (owner, 1 January 2027)
19. **Each story runs by itself on the real address** before it stands in the guide: `apps/web/tests/live/stories`, one after the other. The same steps, words and pictures make the PDF, so the guide cannot say something that does not work.
20. **A fresh place for each round.** On a test system the made-up people can press "Test a story again with a fresh place" under Your places. The old round stays, but nobody can book there or work there any more.
21. **What the stories found and we repaired:** an allergy that the patient wrote before the visit did not stand beside the notes; "epilepsy" could be written on a paper for an employer; private talks of the made-up centre stood with the owner; the home page promised screens "sprint by sprint".

**Covered:** 65 of 66 made-up people. The driver works only in the delivery app, and the three phone apps are tested when Expo is connected.
