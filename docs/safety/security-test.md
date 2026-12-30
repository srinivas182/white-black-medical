# Security test of our own program

Made by us, against our own program on our own machine. **It does not take the place of a test by an outside company.** Who builds something does not see what he did not think of.

## What runs with every change
`tests/Feature/SecurityTest.php` goes through every address of the program:

| Test | What it says |
|---|---|
| Every address has a door, or stands on a list with the reason why it is open | A new page without a door stops the build |
| Nobody gets in without signing in | |
| A patient gets into no page of a centre, vendor or HQ | |
| The role with the fewest rights sees only what is for the whole team | |
| Every action of a centre asks for a right | Read from the program text itself |
| Numbers of another centre open nothing | More than 30 kinds, by guessing the address. The data are the same afterwards |
| Safety headers, cookies, own address, load balancer | |
| No passwords or keys in the files | |

Known weak spots in the parts of others are looked for with each change too (`composer audit`, `pnpm audit`). On 26 December 2026: none.

## Mistakes that we found and repaired
| Nr | What was wrong | Now |
|---|---|---|
| 1 | On a shared computer the back button could show the last patient after signing out | What the browser remembers is locked, and the key is thrown away |
| 2 | Somebody could send a made-up address along, and a link in a message would lead there | Only our own addresses are answered |
| 3 | Behind the load balancer of the hosting all visitors would have had one address: one bad visitor could lock out all | The load balancer is written into the settings |
| 4 | "Use another number" could be pressed without end | 60 times a minute |
| 5 | **Nobody could take away the access of somebody who left HQ** | A button, and it ends all sessions at once |
| 6 | After putting back a backup, people who had their account erased were there again | A list beside the backups, and one command |
| 7 | Browsers and stations in between were not told to keep no copy of pages behind the sign-in | They are told |
| 8 | Private files had an address, though no page used it | It has none |

## Not done, and who can do it
- A test by an outside company, on the real hosting. Before the first real patient.
- The hosting itself: firewall, who may sign in to the servers, warnings at night. There is no hosting account yet.
- The three phone apps on real phones.
- People: a call from somebody who says he is from support.

## Second security test, 30 December 2026
Again made by us, on our own machine, with made-up patients. The first test asks who gets in. This one asks **what somebody can break who is already in**. The main part now runs with every change: `tests/Feature/SecondSecurityTest.php`. Of the six kinds it sends one to all addresses of a centre, and four to all others, so that it stays short.

| What we did | Result |
|---|---|
| Opened all 366 pages of a centre as somebody with every role, and compared every table before and after | Looking changes nothing, except the log of who has looked and the first day of a centre |
| Sent six kinds of senseless things into every field of every writing address of a centre, over 5,000 times | **About 40 error pages.** No data of another person came out. All repaired |
| The same for patients, vendors, HQ, the phone apps and people without an account | Two more error pages for patients, repaired |
| Looked at the rights of the program in the database | It cannot pass the wall between centres, and cannot make or change tables |
| Read the program text for known weak places: words sent into the database, files of strangers, addresses of strangers, tables for Excel | Nothing found |

### Found and repaired
| Nr | What was wrong | Now |
|---|---|---|
| 9 | A hidden zero sign, as it can come along when somebody pastes from a file, led to an error page on more than 20 forms | It is taken out before the program sees it |
| 10 | Broken letters led to an error page, and deep inside to the database | Refused at the door |
| 11 | A list where one word belongs led to an error page on 16 addresses | Answered as a mistake of the sender |
| 12 | The money page of the bank could take a very long time when the database did not know its numbers yet | It only looks at payments that were taken back |
| 13 | After putting back a backup the database would have been very slow, because it had not counted its tables yet | One more step in the restore test and in the plan for the bad day |

None of these let anybody see something that is not his. But an error page at the desk stops work, and a program that breaks on strange words is a program that somebody will look at more closely.

### What this test cannot say
- It sends senseless things. A person who thinks finds other ways.
- It tried one centre with made-up data on one computer, not the real hosting.
- We wrote the program **and** the test.

