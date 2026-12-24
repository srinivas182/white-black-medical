# What can go wrong, and our answer

Reviewed every sprint. "Built" means in the code with a test.

| # | Danger | Answer | State |
|---|---|---|---|
| 1 | One centre sees records of another | Row security in the database, release check, tests | Built, on test tables |
| 2 | A developer forgets to protect a new table | `separation:check` stops the release | Built |
| 3 | A page runs foreign code | Strict content policy without inline code, security headers | Built |
| 4 | Test screens open on the live system | Off unless turned on, and tested | Built |
| 5 | Known holes in packages | Checked on every change | Built |
| 6 | Stolen password of staff | Second step at sign-in, new device warning, lost laptop button | Sprint 1 |
| 7 | Lost or sold phone number of a patient | New phone asks for more than a code; family members stay separate | Sprint 1 |
| 8 | Staff look at records without a reason | Log of every opening, patient can see it, alerts | Sprints 1 and 6 |
| 9 | Someone else gives consent | One-time code and photo match, or ID with a staff witness | Sprint 6, lawyer checks |
| 10 | Bank details changed by a cheat | Two people, waiting time, message to the owner | Sprint 3 |
| 11 | False payment message | Signed messages, amount checked, each handled once | Sprint 3 |
| 12 | Health details in SMS, WhatsApp or notifications | Templates without health words | Sprint 3 |
| 13 | Dangerous file upload | Type check, virus scan, private storage, links that end | Sprint 5 |
| 14 | Prescription copied or changed | Accredited signature, code used once | Sprint 7 |
| 15 | AI writes something wrong | Draft only, doctor signs, source shown, works without AI | Sprint 8 |
| 16 | Data lost or locked by criminals | Backups that cannot be deleted, restore practised | Sprints 6 and 12 |
| 17 | Power or internet failure | Reception keeps working, sync without doubles | Sprint 10 |
| 18 | Our own staff misuse access | Timed access with a yes from the centre, all logged | Sprint 5 |
