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
6. **An email is added from inside,** confirmed with a code, and the phone gets a message about it. An unknown address gets the same answer as a known one. Staff still have the second step.
7. **The live tests run at GitHub.** Nobody of us sees the code. They are not one of the checks that the server waits for, because they wait for the server.

8. **On a test system: number or email, code, password, in.** No authenticator app for any role. On the live system nothing changes: a real code, and the second step for everybody who works (owner, 1 January 2027).
9. **One field for phone and email.** The +27 goes away as soon as somebody types a letter. Who asks to join can leave an email too.
10. **The pages before the sign-in fit on one desktop screen** of 640 points high, also the second step with its picture.

## Leaders, and what is better here
| | Leaders | Here |
|---|---|---|
| Price on the website | Often "ask for a quote" | On the page, with a counter |
| Try each role | A guided demo with a seller | On a test system: tap a role |
| Change the website | Another program, another sign-in | Inside HQ, with a second person and a way back |

**Not proven:** no visitor and no doctor has judged the page. Until we go live each page says `noindex`. When we go live the page needs to be written by the server too, so that search engines and AI services read it well.

## Score
Website 9.2. Demo people 9.3. Packages 9.1. Email 9.0. Live tests 9.0 once the secret is there. Our own scores.
