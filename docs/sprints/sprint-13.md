# Sprint 13: Wave 1 goes live

Started 26 December 2026. Five parts, each its own pull request. **Nothing is live. Going live is the decision of the owner, not of the builders.** We build what HQ needs on that day and in the first weeks.

| Part | What | State |
|---|---|---|
| 1 | App release: website first, phone apps later, help inside the apps, watch the first bookings | **Done on our side. No app is in a store, no hosting, no real booking** |
| 2 | The first 10 centres: training on site, daily fixes, list of feedback (role 4) | Next |
| 3 | The first vendors and branches (roles 6 and 7) | |
| 4 | Run it well: monitoring, who is on call, second cell, updates in waves (roles 1 and 5) | |
| 5 | Imaging: list per machine, safety questions, pictures and dose (role 33) | |

## Choices in part 1
| Question | Chosen | Also possible |
|---|---|---|
| Who opens the door | **Two different super admins**, and only when the whole list is true | One person: faster, and a mistake goes live |
| Who stops | One person, at once, with a reason | Two: too slow when something is wrong |
| What a stop does | No new centres. **Centres that are open go on**, their patients need them | Close all: dangerous for patients |
| How many doors | Three: first centre, website, phone apps | One big day |
| How many centres before the website is open | 1 | |
| Time before the apps | 3 days after the website, and 3 quiet days before the website. Our own choice, one line in `launch.json` | |
| What is quiet | No booking failed on our side, and no urgent question is open. **Days before the first centre do not count** | Ask somebody |
| Something is not true any more later | The page says so in red. **The door does not shut by itself** | Shut it: then a wrong check stops the work |
| Test systems | The doors stop nobody there | |
| Watch bookings | **Only how many, never who and never for what** | Follow each person: we do not want to know |
| One person opens the page ten times | Counts once a day | Count each time: the numbers lie |
| Which bookings are seen | The page of a centre in the website and in the app: opened, saw a time, found none, booked, refused, failed. Later: came, missed, message did not go out | |
| "Get the app" | An open page. It says "soon" until the third door is open | Links that lead to nothing |
| Help | Starts with the answers about the page where the person stands | One long list, as before |
| Switch for centres | None. HQ and open pages only, and nobody is live | |

## Part 1 in short
**HQ, Launch** (who opens centres sees it, only super admins sign): three doors with their lists. 11 points are checked by the platform itself, 12 are ticked by a person with a name. The list "Before going live" of Settings has moved here.
**HQ, First days:** new centres, who looked, who booked, who needs a call and why, how far people come, per day. Six kinds of trouble, each with what to do.
**The live system asks the doors:** no centre before the first yes, one centre before the second.
**For everybody:** `/get-the-app`. **Help** on the website and in the apps begins with "About this page". Seven new answers. In the patient app the help answers now follow the language, like on the website.
**Delivery app:** the button to look around with made-up people. It was missing for the stores.

**Database, only added:** `launch_signs` (the program can only add, not change), `booking_counts`. **API v1, added:** `delivery` at `/look-around`. **Setting:** `PLATFORM_LAUNCH_GATE`, on by itself in production. **Demo:** `demo:launch`.

**Limits:** we do not see how many people start the app, only the page of a centre. A person who gives up while typing is not seen. A fault before the page of a centre is not counted. "Failed" is a fault of the program, not of the phone network. The numbers of visits and messages are up to one hour old. A stop does not take an app out of a store: the stores have their own button.

**Not proven:** no real booking, no real yes, no real phone. The levels for "needs a call" (for example fewer than 1 in 5 books) are our guess until there are real days.

## The day itself, for HQ
1. The list of the first door is true. Two super admins say yes. Open the pilot centre.
2. Each morning: Launch, First days. Call who needs it. A failed booking goes to the technical team first.
3. After the pilot: second door. Then centre by centre, not all in one day.
4. Three days later: third door. In App Store Connect choose the release over 7 days for each **update**, in Google Play a small percentage first. **A first release has no such steps**, so the first app goes to few people by telling few people.
5. Something is wrong: Stop on the page. In the stores: pause or halt. **Who has the new app keeps it**, so a repair needs a new version, or "too old" under Settings, Phone apps.

## The law and the rules, for part 1
Read on 26 December 2026. A lawyer has to check our reading.

| Rule | Where | What we did |
|---|---|---|
| A written contract between the centre and us about keeping data safe (POPIA, section 21) | [Michalsons](https://www.michalsons.com/focus-areas/privacy-and-data-protection/does-someone-else-process-your-personal-information), [Fasken](https://www.fasken.com/en/knowledge/2023/09/beware-of-the-operator-contract-a-necessity-for-popia-compliance) | A point on the first list. **The contract itself has to be written by a lawyer** |
| England: health software needs a list of dangers, a safety report and a named clinician who signs. Not a law here, a good rule | [NHS England](https://england.nhs.uk/long-read/digital-clinical-safety-assurance) | We have the list of threats. **The clinician is missing** |

## Leaders, part 1
From public pages, 26 December 2026. We have not used these products ourselves.

| Leader | What they do | Compared with us |
|---|---|---|
| [RecoMed](https://recomed.co.za), South Africa | Says more than 100,000 bookings online each month | **Far ahead: real patients, real centres** |
| [Healthbridge with RecoMed](https://healthbridge.co.za/vas-recomed/) | Bookings go into the calendar of the practice | Ahead in use. We found nothing public about how they watch new practices |
| [App Store](https://www.developer.apple.com/help/app-store-connect/update-your-app/release-a-version-update-in-phases), [Google Play](https://support.google.com/googleplay/android-developer/answer/6346149?hl=en) | Updates in steps, with pause or halt | We use theirs, and add what they do not know: does booking work? |
| [Go-live lists of HealthIT.gov](https://healthit.gov/faq/how-do-i-best-plan-system-go-live), USA | Lists on paper for the days before | Ours checks 11 points by itself, and holds the door |

**Our score, own judgement, minimum 9:** nobody goes live alone or by mistake 9.5, first days with a reason for a call 9, privacy of the counting 9.5, help on the page 9, look 9. **Below our minimum:** apps in the stores **0**, live system **0**, real bookings **0**, clinician who signs for safety **0**, contract **0**.

## What we need from others, for part 1
Hosting account. Expo, Apple and Google accounts in the name of the joint venture. SMS and WhatsApp service. Lawyer (contract, privacy page). Doctor. Outside security test. Pilot centre. **A second super admin**: one person cannot open a door.
