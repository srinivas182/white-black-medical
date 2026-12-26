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
