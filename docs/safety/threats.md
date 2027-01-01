# What can go wrong, and our answer

Reviewed every sprint. "Built" means in the code with a test.

| # | Danger | Answer | State |
|---|---|---|---|
| 1 | One centre sees records of another | Row security in the database, release check, tests | Built. Team and activity use it |
| 2 | A developer forgets to protect a new table | `separation:check` stops the release | Built |
| 3 | A page runs foreign code | Strict content policy without inline code, security headers | Built |
| 4 | Test screens open on the live system | Off unless turned on, and tested | Built |
| 5 | Known holes in packages | Checked on every change | Built |
| 6 | Stolen password of staff | Authenticator app for all staff and HQ, asked again after 30 quiet minutes. No passwords to steal. "Sign out everywhere else" ends a lost laptop or phone | Built, tested. **Open: no warning about a new device** |
| 7 | Lost or sold phone number of a patient | Each new sign-in types a birth date before any page of the family opens. Five tries a day, wrong ones are in the history of the account | Built, tested. Somebody who knows the birth date gets in |
| 8 | Staff look at records without a reason | Log that the app can only add to. Each opened record is written down, unusual looks are asked about, and on wards only the own ward is open | Built, tested. **Open: a person has to read what is found** |
| 9 | Someone else gives consent | A code on the phone together with the birth date. There is no photo match and no witness | Built, tested. **Open: a health lawyer. Who has the phone and knows the birth date gets in** |
| 10 | Bank details changed by a cheat | Two people, waiting time, message to the owner | Built, tested. **Open: two people cannot help when both are fooled. Call the known number** |
| 11 | False payment message | Signed messages, amount checked, each handled once | Built, tested with a test service. No real one is connected |
| 12 | Health details in SMS, WhatsApp or notifications | Templates without health words | Built, tested |
| 13 | Dangerous file upload | Only pictures, drawn again by us, so nothing hidden stays. Private and locked. PDF is refused until there is a virus scan | Built, tested. Logos: see 73 |
| 14 | Prescription copied or changed | Signed ones never change, the pharmacy opens it with a code and writes down what it gave | Built, tested. **Open: no accredited signature service is connected** |
| 15 | AI writes something wrong | Draft only, doctor signs, source shown, works without AI | Built, tested with a test service. **Open: no real AI service. A doctor can still sign without reading** |
| 16 | Data lost or locked by criminals | Locked backup each night that the server itself cannot open, and a restore that is really practised (`docs/safety/backup.md`) | Built, tested. Storage that cannot be deleted needs the hosting account |
| 17 | Power or internet failure | Reception keeps working, sync without doubles | Built, tested for the desk, and lists on paper for wards. Not tried in a real power cut |
| 19 | Someone takes over a staff phone number before the first sign-in | The first sign-in sets up the second step, so it must happen soon after the invitation. Invitations end after 7 days | Built |
| 20 | Guessing codes | 5 tries per code, 5 codes per hour per number, limit per address | Built |
| 21 | A lost or stolen phone with the app | Token in the safe of the phone, not in its backup; second step per shift; sign out everywhere from the website | Built |
| 22 | Data used for something the person did not agree to | One question per purpose, no answer means no, answers cannot be changed | Built, each use must ask |
| 23 | Someone at an open computer downloads the data of a family | Fresh sign-in, five downloads a day, a line in the history | Built |
| 18 | Our own staff misuse access | Timed access with a yes from the centre, all logged | Built, tested |
| 24 | Two files for one person, so an allergy is missed | Same ID number is stopped, a look-alike needs an answer that is logged | Built |
| 25 | Staff look at files out of curiosity | Only roles that need it, each opening is logged and shown on the file | Built, alerts later |
| 26 | A centre finds out that a person uses the platform elsewhere | No hint at registration, marks of two centres cannot be compared | Built |
| 27 | Staff take cash and hide it by changing a bill | Bills and payments cannot be changed in the database, undo needs a manager and a reason, all in the log, cash of today on the screen | Built, cash-up per person later |
| 28 | Discounts for friends | Limit set by the owner, above it a yes from a manager, reason on the bill | Built |
| 29 | Somebody changes the bank account on the bills | Only the owner, second step, and a second person or a waiting time | Built, tested |
| 30 | A second tap or a slow line makes a bill or payment twice | Each has a key that works once | Built |
| 31 | A false doctor opens a centre | Three checks before a yes, the person is called on a number found by HQ, every tick in the log | Built, automatic check of the register later |
| 32 | The public page is flooded | 10 requests per hour per address, one open request per phone | Built, a human check can follow |
| 33 | Keys of a service are stolen from the screen, log or a copy | Locked per centre, never shown again, answers of a service are never copied into messages or logs | Built |
| 34 | A centre types a server inside our own network as mailbox | Only outside addresses, ports 465 and 587, encrypted line | Built |
| 35 | Somebody pretends to be Meta and says messages failed | Each call must carry the signature of the app secret | Built |
| 36 | Strangers ask for thousands of sign-in codes and we pay | 5 per hour per number, 60 per minute per address | Partly: a limit per day for the whole platform is still to build |
| 37 | A message tells others about an illness | Fixed texts with few blanks, a test refuses new ones that could name a treatment | Built |
| 38 | Two people book the same time in the same second | The database itself refuses an overlap for the doctor, the room and the patient | Built, tested with a direct insert |
| 39 | The reason for a visit is read from a copy of the database | Locked with the key of the centre. Messages carry centre, day and time only | Built |
| 40 | A role without a need reads the diary | Only the front desk, the care team and managers. Hours and rooms: owner and practice manager | Built |
| 41 | Somebody takes cash and hides it | Own drawer per person, count without knowing the amount, every count kept, yes by somebody else | Built. On the page Bills the cash of today can still be seen |
| 42 | A finished drawer or a count is changed later | The database refuses it, also for the app | Built, tested |
| 43 | A person says yes to the own difference | Refused, unless nobody else in the centre can | Built |
| 44 | Somebody tells us "paid" without paying | Signature is checked, and then we ask the service ourselves with the keys of the centre | Built, tested |
| 45 | A payment is written twice, or not at all | One number per payment, one line per number, and a watch every five minutes | Built, tested |
| 46 | A link to pay is guessed or read by others | 24 random letters, 60 days, only a fingerprint is kept, limit per address. The page names no patient and no service | Built |
| 47 | Card numbers are stolen from us | They never reach us. The patient types them on the page of the service | Built |
| 48 | Staff send money back to themselves | It can only go back to the card it came from, needs the owner or practice manager, never more than was paid | Built |
| 49 | Money of patients goes to HQ or to a wrong page | HQ has no card for it. Only pages of the service itself are opened | Built, tested |
| 50 | Somebody with the sign-in of the owner changes the payment account, and the money goes to a stranger | A second person says yes, then 24 hours. Alone 72 hours. A message to everybody who can stop it | Built, tested. The very first account starts at once |
| 51 | A centre uses a module it has not paid for | The server checks the package at every request, not only the menu | Built, tested |
| 52 | HQ learns who works in a centre through billing | Only the number of doctors leaves the centre | Built, tested |
| 53 | A centre reads the invoice of another centre | Found only together with the own centre. Names and lines are locked | Built, tested |
| 54 | An HQ person changes the bank details of HQ | Only the super admin, and it is in the log | Partly: a second person is still to build |
| 55 | Somebody types the name and ID number of a patient, to see the file | A booking makes a new file. The screen never tells that another one exists | Built, tested |
| 56 | Somebody books in the name of a partner and waits for the desk to put both files together | The account still sees only its own bookings. More needs a code given by hand | Built, tested |
| 57 | A code from the desk is guessed | 8 numbers, 15 minutes, once, birth date must fit, 10 tries an hour, only a fingerprint is kept | Built, tested |
| 58 | Made-up names fill the diary | One visit per person before the ID check, 30 bookings an hour per account | Partly: one account can still add 12 people |
| 59 | The desk reads what a patient wrote about an illness | Only the care team, and each reading is in the log | Built, tested. The reason typed at booking is seen by the desk, and the form says so |
| 60 | Two files of different people are put together by mistake | The screen shows birth date and why, and asks twice | Built. It cannot be taken back |
| 61 | The waiting room learns who is a patient, or who is urgent | Only numbers and rooms on the television, no order of who waits | Built, tested |
| 62 | A stranger connects a television to a centre | 6 letters, 30 minutes, once, typed by the desk. The centre sees and ends each screen | Built, tested |
| 63 | A patient checks in from home | 4 numbers of today from the waiting room, 10 tries an hour | Partly: a friend in the waiting room can pass them on. The desk calls and taps Not there |
| 64 | Somebody who needs help at once waits in the row | Red line on top of every queue screen, goes before everybody, and the form says: tell a doctor or nurse now | Built, tested. It depends on the desk asking |
| 65 | Staff put friends first | A reason is needed and stands in the log with the name of who did it | Built, tested |
| 66 | Two doctors call the same person, or into the same room | The place and the room are locked while calling | Built, tested one after the other, not at the same second |
| 67 | The network is down and nobody is called | The television says so and asks to listen | Partly: the queue itself needs internet |
| 68 | Cash leaves the safe and never reaches the bank | Slip number, somebody else looks at the statement, warning after 3 days | Built, tested. Whoever works alone checks alone |
| 69 | Somebody hides a deposit or a count | Only new lines. The database refuses a change, also from the app | Built, tested |
| 70 | Small amounts are taken again and again under the limit | 3 times in 30 days, then it needs a yes. The owner sees all of them | Built, tested |
| 71 | The desk learns what the centre earns | Income, safe and paper are only for owner, practice manager and finance | Built, tested |
| 72 | The owner decides on a wrong number | Same days compared, received and billed apart, cancelled bills taken out | Built, tested. An accountant has not looked at it |
| 73 | A logo file holds a program or a giant picture | PNG, JPG or WebP only, 2 MB, size looked at before opening, drawn again. No SVG | Built, tested |
| 74 | A centre uses the name of somebody else to collect money | The registered name stands on the payment page and on bills. Changes are in the log | Built, tested. HQ is not told when a name changes |
| 75 | One centre changes the look of another | The database refuses it | Built, tested |
| 76 | An SMS tells why somebody goes to a centre | Words are checked in five languages, also in the name for messages. A warning when the name itself says it | Partly: no list knows every word. Speakers must read it |
| 77 | An own text sends people to a false page | No web address in own texts, only our link | Built, tested |
| 78 | An own text weakens a warning about money or a sign-in code | These texts cannot be changed | Built, tested |
| 79 | Nobody can read the page in the colour of the centre | 4.5 to 1, checked on the page and on the server. Other tones are made from it and tested with 400 colours | Built, tested |
| 80 | A warning sign is wrong, and somebody trusts it | Off until a named doctor approved exactly these numbers. One change ends the approval. Never a diagnosis, never a total | Built, tested. **No doctor has approved anything yet** |
| 81 | No sign is read as "all is well" | The page says that it is not so, and says when signs are off or do not fit: children, pregnancy, no answer | Built, tested |
| 82 | HQ approves without a doctor | Name, HPCSA number and place of the signed paper are kept with the name of who typed it | Partly: the system cannot check the paper |
| 83 | A wrong key or the wrong patient | Impossible values are stopped, a jump in weight is asked again, name, age and birth date stand on top, a line can be taken out | Built, tested. A possible but wrong value is not found |
| 84 | Somebody hides a mistake in care | Only new lines, with name and reason. The database refuses a change | Built, tested |
| 85 | The desk learns values or treatments | Page and API are closed for them, the log names no values. Services on a bill can be seen | Built, tested |
| 86 | Values get lost when two files are put together | They are found through the old file | Built, tested |
| 87 | We use a medical scale without the right to | Source and licence are looked at before use. The South African Triage Scale is not in the code | A lawyer must confirm NEWS2 |
| 88 | A parent reads what a child of 12 or older told a nurse in trust | From 12 years on, lines of a centre are not shown to another account. Counted each time from the birth date | Built, tested. **A health lawyer must confirm the age** |
| 89 | Somebody makes a child younger to read more | A changed birth date or relation closes the lines of centres again until the desk gives a new code | Built, tested |
| 90 | A photo tells where somebody lives | The hidden notes of the camera go on the phone, and again on our side | Built, tested |
| 91 | Someone steals the disk with the papers | Each paper is locked with the key of the platform before it is written | Built, tested. The key itself: hosting |
| 92 | A patient trusts the list of medicines too much | Page says that we do not check if they fit together, and that an empty list of allergies does not mean none | Built |
| 93 | A nurse writes something that hurts the patient to read | Notes are not shown. The page tells the nurse what the patient can read | Built |
| 94 | A vendor without a licence sells a dangerous device | Class and licence per product. Hidden the day after the last day. HQ looks up each number | Built, tested. HQ can be deceived by a good forgery |
| 95 | Good words get a yes, then other words come | A change needs a new yes, and the yes belongs to the words that were read | Built, tested |
| 96 | Somebody at HQ helps their own company | Own companies are refused, each answer is in the log with a name | Built, tested. A cousin is not found |
| 97 | A vendor sees drafts, prices or licences of another vendor | Each page asks only for things of the own shop | Built, tested |
| 98 | A product photo hides a file or a place | Drawn again, like all pictures | Built, tested |
| 99 | A checked vendor becomes another company | Name and numbers are fixed after the yes | Built, tested |
| 100 | A vendor learns what centres look for | Only a number per day | Built, tested |
| 101 | Late payment closes something that a patient needs | Only add-ons close, never the package, files or bills. Always after a warning with a date | Built, tested |
| 102 | Test levels are used for real patients | Work only on test systems. In production the yes of a tester counts for nothing | Built, tested |
| 103 | Someone at HQ looks into a centre out of curiosity | Only after a yes, for hours, chosen parts, read only. Each page is a line in the log of the centre, with the name | Built, tested |
| 104 | A yes opens patient files | They are not in the list. What HQ sees is written line by line in one file, without patients, phone numbers and keys | Built, tested |
| 105 | A yes is used by somebody else at HQ, or later | It belongs to one person and ends by itself. Stop works at once | Built, tested |
| 106 | A question to HQ holds health data | ID numbers are sent back, a note on the form, words are locked. Names in free text are not found | Partly |
| 107 | Ask me gives bad advice about health | Fixed texts only. Words about health bring emergency numbers. It judges nothing | Built, tested. No list knows every word, and it is only English |
| 108 | The new owner of a number reads the old family | Never: an empty page after 7 days, the old one stays closed | Built, tested |
| 109 | A thief of a SIM card closes the page of somebody | 7 days, stopped by any use of the pages or the right birth date. Not possible for a number that works at a centre, a shop or HQ. Nothing is deleted | Partly: who does not look for a week needs HQ |
| 110 | A code of the desk opens the page of somebody with the same name | The birth date must be nearly right too | Built, tested |
| 111 | Somebody reads a passport without a yes | Only with a code that the patient made, once, for 15 minutes, and a birth date that fits | Built, tested |
| 112 | Someone tricks a patient into telling the code | The page says who may have it and that we never ask. A message tells the patient which centre opened it, with a way to stop | Partly: a message can come too late |
| 113 | A centre keeps reading for ever | Every yes ends, after 30 days at the latest, and the patient can stop it | Built, tested |
| 114 | A doctor thinks that the list is complete | "This may not be all" on every page, a question mark in place of 0 for what is not shared, "no allergies written down" is not "none" | Built, tested |
| 115 | Sharing shows that a patient hides a centre | The doctor never learns that a centre was left out | Built, tested |
| 116 | One centre gets into the tables of another | The story is read outside the centre, with the same separation as for the patient | Built, tested |
| 117 | A parent shares secrets of a child of 12 or older | A share holds only what the parent sees, counted at each look | Built, tested. A lawyer must confirm the age |
| 118 | A question tells a stranger that somebody is a patient | Asked only when the patient has connected the centre in the app | Built, tested |
| 119 | The desk reads a passport | Only roles that give care | Built, tested |
| 120 | Somebody changes a note after a complaint | The database refuses it. A correction is a new version with name, time and reason | Built, tested |
| 121 | The desk or a manager reads notes | Only roles that give care, on page and API. The log names no words | Built, tested |
| 122 | Notes of a counsellor are read by the whole team | Private notes, and this is the start for counsellors | Built, tested. A rule is needed for when the writer leaves |
| 123 | A private note hides something that colleagues need | They see that it exists and who wrote it. The page warns the writer | Partly: a person decides |
| 124 | A patient reads something hard without anybody next to them | Only the part for the patient, until the writer opens the note | Built, tested |
| 125 | A half note is lost, or counts as finished | Kept while typing, only for the writer. It stands on the first page until it is signed | Built, tested |
| 126 | An empty line about allergies is read as "none" | "Allergies are not known here. Ask before you give anything" | Built, tested |
| 127 | We use a list of diagnosis codes without the right to | Not in the code. Licence first | Waits for an answer of WHO |
| 128 | An unattended desk stays open, because the queue page loads itself every eight seconds and counted as work | A page that loads itself does not count. After 30 quiet minutes the second step is asked again | Built, tested. The fault was in the code since the queue was built |
| 129 | A page that loads itself swallows the message "done" or "stopped", so a person does the work twice | Such a reload keeps nothing in the session | Built, tested |
| 130 | A centre reads what another one buys, or a vendor the orders of another one | Orders are read only through their two sides. Tried from outside in tests | Built, tested |
| 131 | Somebody changes the bank account of a vendor and centres pay a thief | A second admin and 24 hours, alone 72. A message to all admins. A warning at each payment for 30 days, with the phone number that HQ checked | Built, tested. Two dishonest admins together can still do it |
| 132 | Staff buy without the owner, or for more than allowed | Only the owner, or the practice manager up to the limit. Checked again at the yes | Built, tested. Many small orders under the limit are possible: the owner sees them all |
| 133 | A price goes up between asking and the yes | The yes counts for the total on the screen, or not at all | Built, tested |
| 134 | Two taps order twice | The second finds an answered request or an empty basket | Built, tested |
| 135 | A patient is named in an order or a return | The field says never to do it. Nothing of a patient file is offered | Partly: a person can still type it |
| 136 | A vendor says "sent" and never sends | Late: the centre cancels free, HQ decides, HQ closes the shop. We cannot give money back | Partly |
| 137 | HQ helps a vendor it knows | Nobody decides about a company they work for. Opening an order is written down | Built, tested. A friendship is not seen |
| 138 | A dangerous batch is called back and nobody finds the buyers | Vendor or HQ calls it back. Every buyer gets a message and must answer how many it put aside. Nobody can send that batch any more. The centre sees its patients who got it | Built, tested. A batch that nobody wrote down can only be a "maybe" |
| 139 | A colleague reads the file of a neighbour, a relative or another colleague | Each night the log is read and unusual looks are put before the lead, who asks first. Nobody checks the own look | Built, tested. It finds the same last name, not a neighbour |
| 140 | A wrong suspicion hurts somebody | It is a question, not a verdict. The answer is kept with a name. Nobody is locked out by the computer | Built. The words need a look by a real team |
| 141 | People do not report, because they fear the boss | A report without a name keeps nothing about the person, also not in the log | Built, tested. The words of a report can still tell who it was |
| 142 | A breach is kept quiet, or told too late | All steps with dates, late ones in red, the portal of the Regulator one tap away | Built, tested. A lawyer has not read the steps |
| 143 | HQ has a breach and does not tell the centres | A notice to all, and a list of who has not answered | Built, tested. HQ still has to press the button |
| 144 | A vendor does not call back a dangerous product | HQ can do it | Built, tested |
| 145 | A vendor or HQ learns which patients got a product | Only the centre sees them. The others get numbers | Built, tested |
| 146 | A backup is stolen | Locked with a public key. The private key is never on the live server | Built, tested. Where the private key is kept has to be decided with the hosting |
| 147 | The backup is empty or broken and nobody knows | The rows are counted when it is made and again after the restore. HQ sees red without a good test in 31 days | Built, tested, also with a spoiled backup |
| 148 | The account that makes the backup reads all centres | It can only read, and its password is not given to the website process on the live server | Partly: this has to be done with the hosting |
| 149 | A doctor works with a registration that has ended | Reminders 60, 30 and 7 days before, then red | Built, tested. The date is typed by a person, we do not ask the HPCSA |
| 150 | A stranger comes into a call | Nobody gets in before the doctor opens the room, and only the account of the patient and the care team can ask for a ticket. It works for 5 minutes, for one side of one room | Built, tested |
| 151 | The company that carries the call listens or records | Picture and sound are locked on the phone and opened on the other side. The service gets a number, never a name | Built. Tested with a real server in our checks. It is as safe as the browsers of both sides |
| 152 | A child or a partner hears the visit | The page says: look who is near you. After the visit the chat of somebody with own secrets is closed on the phone | Partly: nobody can see who is in the room |
| 153 | Somebody else sits in front of the camera | The doctor has to say how the person was known, or the visit cannot be finished | Built, tested. The doctor can tap the wrong one |
| 154 | An emergency, and nobody knows where the person is | The place is asked before each visit and stands next to the picture. The emergency numbers are always on top | Built, tested. The person can type a wrong place |
| 155 | The line breaks in the middle of something important | Pictures go off first, then the chat and the phone are offered. The number stands there from the start | Built, tested with a weak line that we played |
| 156 | The link from the app is copied | It works once, for two minutes, and opens this one call only: no file and no chat | Built, tested |
| 157 | A page of ours is misused to open camera or microphone | Both are shut on all pages, except the three with a call | Built, tested |
| 158 | Photos of a body come into wrong hands | Drawn again without place and time, locked, on the disk of papers, only for the care team and this patient | Built, tested |
| 159 | The doctor says "online was enough" too fast | Each end is counted, and the owner sees how many had to come in | Partly: numbers do not say who was right |
| 160 | A false prescription | The pharmacist opens the code and sees what the doctor really wrote. A changed paper does not fit the page | Built, tested. A pharmacist who does not look is not stopped |
| 161 | One prescription is used in many pharmacies | Every time is counted at one place, two at the same moment wait for each other | Built, tested. A pharmacy that takes only the paper and writes nothing down is not counted |
| 162 | Somebody finds or steals the code | It needs the birth date too, five tries an hour. The patient gets a message each time it is used | Built, tested. Family members know both |
| 163 | Somebody tries codes until one fits | 800 million million codes, a limit for each address and each code, the same answer for all mistakes | Built, tested |
| 164 | A signed prescription is changed | The database refuses it. With an electronic signature we check each letter again whenever somebody looks | Built, tested |
| 165 | Somebody signs in the name of the doctor | The key is at the signature service, the doctor types the PIN each time, we never keep it. On paper: the pen | Built, tested with a test service. No real service has been tried |
| 166 | A doctor trusts "no warning" too much | The page says each time that we only compare words. When the licensed service is silent, this is a red warning | Built, tested. The words need a look by doctors |
| 167 | A warning is tapped away | A reason has to be written, and the pharmacist reads it | Built, tested. Anybody can type "ok" |
| 168 | The medicine service learns who takes what | It gets no name, birth date or number, and a new number for the patient each time | Built, tested |
| 169 | A test signature reaches a real pharmacy | Red on top: practice only, give nothing. The test service does not exist on the live server | Built, tested |
| 170 | A wrong prescription goes on being used | The doctor stops it, and the next pharmacy sees it at once, also with the page open | Built, tested. A pharmacist with only the paper does not see it |
| 171 | A false pharmacist writes "given", so the patient gets nothing | Name and number are asked and stand in the log, the patient gets a message | Partly: we do not check the number at the Pharmacy Council. Accounts for pharmacies come later |
| 172 | A centre types an address that leads into our own network | Only locked lines to a public address, and the line is held to the address we looked at | Built, tested for signature and medicine service. The call service has no such check yet |
| 173 | The doctor is not registered | Without a number nothing can be signed, and not after the date under Safety | Partly: the number is typed by the doctor, we do not ask the HPCSA |
| 174 | An order is late and nobody sees it | Each branch has its hours, then the next one, then head office. HQ sees what is over the promised time | Built, tested. The task must run every 5 minutes: watch it on the live server |
| 175 | HQ gives orders to a friend | Only the centre can say yes to another vendor. The lowest total stands first, who works for a vendor cannot offer it, all is written down | Built, tested. HQ can still choose another one than the first |
| 176 | The centre pays twice for one thing | The page says who owes what, and asks for a tick. The first vendor stays in debt until the money is back | Built, tested. We cannot make a vendor pay |
| 177 | Goods come twice, from both vendors | No offer while the goods are on the way. The late order is cancelled in the same moment as the new one goes out | Built, tested |
| 178 | People of a branch look at the whole company | They only have their own branch and its orders. Everything else is closed on the server too | Built, tested |
| 179 | Goods that end soon, or are called back, go out | The computer picks the batch, and picks again when one is called back while the order waits | Built, tested. The hand can take the wrong box: no scanner yet |
| 180 | Somebody steals from the shelf | Each piece has a line with name, time and reason, that nobody can change | Partly: a wrong reason can be typed |
| 181 | Two orders take the last box | The shelf is locked while it is taken, and the database allows nothing below zero | Built, tested one after the other, not under heavy load |
| 182 | HQ learns where and to whom goods go | No address and no contact on its pages, and opening is written down | Built, tested |
| 183 | The late vendor learns which rival got the order, and at what price | The offer stands only on the page of the centre and of HQ. History and log say "another vendor" | Built, tested. The centre can of course tell them |
| 184 | A bad update reaches all centres at once | Functions go to 1 to 10 centres, then 10%, 50%, all. The program goes from cell to cell | Functions: built, tested. Program: the order is tested, never on real servers |
| 185 | An update makes errors at night | Each minute the numbers are read. What makes errors goes back by itself, and HQ gets a message | Built, tested. The timer must run: the health check looks at it |
| 186 | The old program does not work with the new tables | Changes that remove or rename are refused. CI runs the tests of the old program on the new tables | Built, tested |
| 187 | Going back loses what people typed | Tables are never undone. Each update says what happens to its data | Partly: a person writes it, a person must read it |
| 188 | The numbers are good, but the function is wrong | Centres can say so. Two of them stop it. Functions that change care need a doctor who tried it | Partly: the tick for this cannot be checked |
| 189 | The counting tells something about patients | Only the name of the page, the hour and numbers. Never an address, a name or a person | Built, tested |
| 190 | Somebody of HQ gives an update to all at once | There is no such button. Each step needs a day, 200 pages and good numbers | Built, tested |
| 191 | A small centre is always the one that tries things | Only who said yes comes first. In the waves the order is another one for each update | Built, tested |
| 192 | The list on paper lies open at the desk | It says so on the paper, and who printed it stands in the log | Partly: paper cannot be locked |
| 193 | Counting makes every page slow | It happens after the answer, in memory. If it breaks, the page does not | Built, tested. Not measured with thousands of people |
| 194 | A patient goes in and no doctor is there | "Available now" ends by itself: chosen time, 10 silent minutes, nobody came in 15 minutes. Then free of charge, with a message | Built, tested |
| 195 | Online hours open the closed building | Own table, used only for online services | Built, tested |
| 196 | Two patients get the same doctor at the same second | One lock per doctor, asked again inside it | Built, tested one after the other |
| 197 | A practice spends money that belongs to patients | Shown apart as "not income yet" | Partly: we cannot see the bank account |
| 198 | A visit is taken twice, or for a visit that never was | One use per visit, only when done and paid, not after a broken line. Putting back needs a reason and stays in the log | Built, tested |
| 199 | Packages break the law on medical schemes | Counted, normal price, rest given back. Closed until HQ ticks the written yes of a lawyer | Partly: nobody can check the tick, and the lawyer has not been asked |
| 200 | Somebody of the family sees visits of another person through a package | One named patient, and only with a file that is fully open | Built, tested |
| 201 | A clerk writes down money given back and keeps it | Stands with name in the log and in the cash-up of the drawer | Partly: the patient is not told by itself |
| 202 | More goes back than was paid | Never more than what is left at the price paid, to the cent, with VAT | Built, tested |
| 203 | The microphone listens without a yes | It opens only after a tap on who said yes, on a page loaded for it. The browser shows it too | Built, tested. Whether the patient was really asked, only the people in the room know |
| 204 | Sound of a visit is stolen | Never on the disk of the device, locked on our side for seconds, deleted after the first try, also when it fails. Leftovers after one hour | Built, tested |
| 205 | The service learns who the patient is | No name or number from us. Typed names, ID and phone numbers are taken out | Partly: a voice, and a name that is spoken, stay in the sound |
| 206 | The computer invents, and nobody notices | Each line needs a source. Without one, or with another number or "no", it is not ticked | Built, tested for English |
| 207 | The computer leaves out an allergy | Said and not used stands in red above the draft | Partly: only for words we know |
| 208 | A doctor signs without reading | Signing is a step of its own. Few changes are shown as a question, not as success | Partly: nobody can force reading |
| 209 | The computer makes a diagnosis | Lines about "what I think" only from the words of the care team | Built, tested |
| 210 | Health data goes abroad without a decision | No real service can be connected. The switch needs three written answers | Built, tested. The ticks cannot be checked |
| 211 | A clinical associate treats without a doctor | No signing without a doctor. The doctor signs too or sends back | Built, tested. Before the signature the patient may be gone: "It cannot wait" and the phone |
| 212 | Somebody signs the own note a second time | Refused, also with both roles | Built, tested |
| 213 | A driver sees prices, accounts or other routes | Own list next to the team, no page on the website, only the own stops. One amount: what to collect | Built, tested |
| 214 | A driver says "handed over", but it was not | Code that only the centre has. Without it the centre is asked, and can say "it is not here" | Built, tested |
| 215 | Somebody calls the centre and asks for the code | The message says: only with the goods in your hands, never by phone | Partly: people can be talked into it |
| 216 | A code is guessed | Six numbers, five tries, a new one for each trip, gone after use | Built, tested |
| 217 | A step without internet counts twice, or is lost | Each step has a key and is written once in a list that nobody can change. The phone says so when it cannot keep it. Signing out waits | Built, tested on the server and in a browser. Not on a phone |
| 218 | A driver sets the clock of the phone back | Never before the van left, never in the future, and the time when we heard of it stands next to it | Built, tested |
| 219 | A batch that was called back reaches a patient | Checked at the scan, when loaded, when leaving and at the door. Handed over without internet: the vendor has to call, and the centre has the safety notice | Built, tested |
| 220 | The wrong product with the right batch number | Photo and code of the product on the screen | Partly: product numbers (GTIN) are not in the store yet |
| 221 | The boss follows drivers all day | No tracking. One point after a tap, deleted after 90 days | Built, tested |
| 222 | A photo shows a patient or a file | The app says: only goods. Photos are drawn again and locked. Goods: deleted after a year | Partly: nobody checks the photos |
| 223 | Cash disappears | It stands with the name of the driver until the office says "I have it", with the exact sum | Built, tested |
| 224 | A lost phone shows addresses | Stopped access ends at once on the server | Partly: what the phone kept for the road without internet stays on it until the app opens again. It has the lock of the phone only |
| 225 | A machine is used before it is safe | "Do not use it" on the order until it is set up. One "no" gives no certificate | Built, tested. Nobody can stop a hand on a switch |
| 226 | The certificate belongs to another machine | Serial number at packing and at setting up have to be the same | Built, tested |
| 227 | Somebody takes the certificate for a radiation or calibration paper | It says on the paper that it is not. With radiation the technician must confirm the inspection | Built. Nobody reads the inspection paper |
| 228 | A driver is robbed for the goods | The label does not say what is inside. "It was not safe there" is a reason like any other, and the help says: go away first | Partly |
| 229 | A centre takes out a step that keeps people safe | Four steps are locked, on the screen and on the server | Built, tested |
| 230 | A step holds up somebody who cannot wait | Urgent people pass every step, also payment | Built, tested. Only if somebody sets them to urgent |
| 231 | People tap "done" without doing it | Note, values and bill cannot be tapped. Times are shown per step, never per person, so nobody has to hurry | Partly: nobody can force it |
| 232 | A safety step is left out every day | Only care can do it, with a reason. Counted for the owner, and in the log | Built, tested |
| 233 | A change in the middle of the day breaks running visits | They keep the version with which they began | Built, tested |
| 234 | Somebody changes afterwards who did what | Lines are only added. The database refuses changes | Built, tested |
| 235 | A signature for something that was never explained | For a treatment the words have to be written first, and they are kept with the signature | Partly: nobody can prove what was said |
| 236 | A child signs | Under 12 refused. From 12 to 17 a hint about parents and operations | Partly: a lawyer has to check it |
| 237 | Photos of faces or children | Never of anybody under 18. Of adults only with a yes, else a witness | Partly: nobody checks the photos |
| 238 | The desk reads what somebody is allergic to | The desk sees that it was asked, not the answer | Built, tested |
| 239 | The place shows where a patient lives | One point after a tap, deleted after 90 days. The page only says that it was written down | Built, tested |
| 240 | An allergy stands in the steps and not in the note | The page asks to write it in the note too | **Open:** should go there by itself |
| 241 | A doctor pastes the name into a question without a name | The server refuses name, numbers, e-mail, birth date and the centre | Built, tested |
| 242 | The story itself tells who it is, in a small town | Dates, places, jobs and rare things have to be read again, with a tick | Partly: no rule finds everything |
| 243 | Somebody pretends to be a doctor | Link, own registration number and a code. Who asks says how the number was checked | Partly: the council is not asked by machine |
| 244 | The link goes on to others | It opens nothing without number and code. Five tries an hour. A new link ends the old one | Built, tested. Not against somebody with the same phone |
| 245 | The other doctor reads for months | 7 days, half an hour each time, closed by stop and finish | Built, tested |
| 246 | The patient takes the yes back | "Stop" closes the page that is open now | Built, tested. What was read, was read |
| 247 | Advice is changed after something went wrong | Signed lines can only be added. What the doctor saw is kept as a copy | Built, tested |
| 248 | Nobody feels responsible | Both read who decides. It ends only with what is done | Built, tested. In real life not proven |
| 249 | Somebody waits here in an emergency | "Not for an emergency, call" on each page, and the phone of who asks | Partly: people have to read it |
| 250 | An interpreter hears more than the patient wants | Yes first, then the link. Both sides send out at once, also out of the call service | Built, tested |
| 251 | A child or a neighbour translates | 18 or older has to be ticked by who asks and by who translates | Partly: nobody sees a birth date |
| 252 | An interpreter records the call | A promise before, no name of the patient, only the voice: the service does not send pictures to an interpreter | Partly: nobody can prevent it |
| 253 | Phone numbers of outsiders stay forever | Deleted after 90 days, each night | Built, tested |
| 254 | One screen in a building uses up the tries of all others there | Each page counts for itself | Built, tested |
| 255 | Somebody gets a batch that was pulled back | Closed for giving, using and goods in, and looked at again when it is handed out | Built, tested |
| 256 | A patient who got the batch is forgotten | Found by batch, stays on the list until somebody has spoken with them | Built, tested. What was not written down is not found |
| 257 | The message tells the family about an illness | It says only: please call us | Built, tested |
| 258 | Somebody pulls back the wrong batch | A person sends the messages, not the computer. The batch stays closed | Partly: it cannot be opened again, the goods have to be bought anew |
| 259 | Wrong medicine or strength is given | Strength, unit and schedule must fit. A second look at each point | Partly: nobody sees which box is in the hand |
| 260 | Medicine is given twice, here and in a pharmacy | One line for both, one after the other | Built, tested |
| 261 | Somebody without a licence gives out medicine | The own licence must stand under Safety and not have ended | Partly: nobody asks the authority if the number is true |
| 262 | Controlled medicine is taken | Balance, two names, blind count, differences in the log | Built, tested. Two people together can still cheat |
| 263 | Somebody changes the book afterwards | Lines are only added. The database refuses changes | Built, tested |
| 264 | A doctor alone gives a controlled medicine without a second look | Only when nobody else works there, with a reason in the book | Built, tested |
| 265 | The owner reads which patient got which medicine | Names only for people who give care or medicine | Built, tested |
| 266 | The dispensing fee is too high | Not calculated. The page and the plan say so | **Open** |
| 267 | A broken machine is used, because only the manager may close it | Everybody who gives care stops it at once, on the phone too | Built, tested. Who does not look at the list can still use it. A note on the machine is needed |
| 268 | A centre opens a machine again that a technician called unsafe | Closed until a new visit is written down. Also after the work was planned again or cancelled | Built, tested. A false visit can be typed, with the name of the person beside it |
| 269 | X-ray machine is used without a test | A word is not enough, a visit has to be written down. Never lent or carried away in the app | Partly: we do not see the paper of the inspection body |
| 270 | Patient data leaves with a machine | A repair away, a loan going back and a sale stop until somebody saw that it was deleted | Built, tested. We cannot look into the machine |
| 271 | Blood on a machine that goes to a workshop | It has to be clean, asked before it is taken | Built, tested. A word, not a proof |
| 272 | The wrong machine is repaired or lent | The number on the plate has to fit. Without internet it goes on with a mark for the office | Built, tested |
| 273 | Two sides argue who broke a loan machine | State, photo, name and code, out and back. Terms and value as on the day of the yes | Built, tested. A lawyer has to read the terms |
| 274 | A price rises after the yes | The yes counts for one version and one total | Built, tested |
| 275 | A sales agent sells too cheap, or reads orders and accounts | Limit per product, head office says yes. Closed pages by role on the server | Built, tested |
| 276 | The person who asked inside the centre is known to the vendor | Never sent. In quotes the name and phone at the door only after the order | Built, tested. In a repair the vendor needs the person at the door |
| 277 | The returns officer says that money went back, and it did not | Only the person with the bank says it. The centre checks, HQ decides | Built, tested. In a company of one nobody checks inside |
| 278 | Opened or warm goods are sold again | Never back on the shelf by the program | Built, tested. A person can still count them in by hand |
| 279 | A step from a phone without internet is sent twice | Each step has a key and counts once | Built, tested |
| 280 | A service date is forgotten | 30 and 7 days before and on the day, and first on the page Machines | Built, tested. A machine that nobody wrote down is not known |
| 281 | Vendors agree on prices with each other | Nobody hears who else was asked | Partly: they can talk outside |
| 282 | Somebody finds one patient in a small group | No group under 10 patients is shown. Its size is counted in patients, not in visits | Built, tested |
| 283 | The hidden group is worked out from the sum | One more group is hidden, until the hidden ones together are 10 patients | Built, tested with a thousand made-up tables |
| 284 | Two answers, with and without a filter, show who is missing | Whom a filter leaves out is counted too. Under 10: hidden | Built, tested |
| 285 | Two answers about nearly the same days | Only whole weeks and months, no free dates, people and money rounded | Built, tested. Many answers side by side can still narrow a number down: rounding makes it unsure, not impossible |
| 286 | The name of a rare service says that somebody had it | Small groups without an order lose their name too | Built, tested |
| 287 | A report opens money or colleagues to somebody who may not see them | Each block asks the ability of the person again, also for shared reports and files | Built, tested |
| 288 | A file with numbers leaves the centre | It holds the same hidden and rounded numbers. Who took or printed it stands in the activity | Built, tested. What happens to the file later we do not see |
| 289 | A name in the file starts a formula in Excel | A quote is put in front | Built, tested |
| 290 | Somebody writes a query through the page | Only keys from a fixed list. The text of the query never comes from outside | Built, tested |
| 291 | HQ looks into one centre through the trends | The owner has to say yes. At least 5 centres, none more than half, rounded to 10, and the numbers of the single centre are deleted | Built, tested. A yes and a no of a large centre can be guessed from the number of centres in a month |
| 292 | A centre says no, and old months change by exactly its numbers | A month is written once. The database refuses changes | Built, tested |
| 293 | A heavy question slows down the desk | Stops after 20 seconds, the answer is kept for 10 minutes | Built. Measured with 22 000 patients, not with many centres at once |
| 294 | Wrong numbers lead to wrong decisions | One sentence under each number says what it counts. Tests count the same by hand | Built, tested |
| 295 | A number about a colleague is used against that person | Only owner and practice manager see it. No list of best and worst | Partly: it can be misused |
| 296 | Somebody types a patient into the name of a report | The field says never to. The name is locked, and never in a message | Built, tested. It can be typed |
| 297 | A reminder goes out after a pregnancy was lost, or after a death | Ending it stops every message at once, also for visits that are booked. No message ever congratulates | Built, tested. It needs a person who ends the programme |
| 298 | A message on the family phone gives a pregnancy away | The words name no programme and no reason. For pregnancy, reminders and the app are off until somebody turns them on | Built, tested. The name of the centre can say something too |
| 299 | A parent reads the programme of a teenager | From 12 years on nothing stands in the app of somebody else | Built, tested |
| 300 | A vaccine too early, too late, or two that do not go together | The day is worked out from the paper of the department. Too old: stopped. Too early: only with a reason of the nurse | Built, tested. The rules are a draft until an adviser has read them |
| 301 | Wrong birth date, so all days are wrong | When the date in the file changes, reminders and vaccines stop until somebody counts again | Built, tested. A wrong date that nobody notices stays wrong |
| 302 | We remind of vaccines that the child had long ago | First the booklet is copied. No reminder before that | Built, tested |
| 303 | A vaccine was not given and is forgotten | Ill or no stock: a new step a week later | Built, tested |
| 304 | A called back vaccine, and nobody knows who got it | No vaccine without a batch, and it is in the treatments, where a call-back looks | Built, tested |
| 305 | Draft rules are used for real patients | On the live system no programme can start before an approval stands in the file | Built, tested |
| 306 | Which programme somebody is on is read in the database | Programme, step, reason and first day are locked with the key of the centre | Built, tested |
| 307 | Who helps at home sees more than the list | Only this list, a first name, and whom to call. Before the yes not even the list | Built, tested |
| 308 | Who helps goes on looking after a quarrel | The patient closes it at once. It ends by itself after 90 days at most | Built, tested. What was read before cannot be taken back |
| 309 | A tap without internet is lost, counts twice, or comes after the end | Kept on the phone first, one key per tap, and the time of the tap decides | Built, tested in a browser, not on a real phone |
| 310 | The next user of the phone finds the list | It is deleted when somebody signs out | Built. Not tested on a real phone |
| 311 | A wrong dose stands on the list, and who helps gives it | The words are those of the patient, and the page says that nobody checks them | **Open: nobody checks it** |
| 312 | Who helps ticks "done" and it is not true | The patient sees each tap with its time | Open: a tick proves nothing |
| 313 | The wrong tooth is treated | The chart names each tooth in words too. Before "done" the dentist types the number again, and a wrong number stops it | Built, tested. It cannot see the mouth |
| 314 | Three ways to number teeth, and a letter from elsewhere is read wrong | One way (FDI) everywhere, with the two others beside it for reading only | Built, tested |
| 315 | Somebody deletes a finding after a mistake | The database lets nobody change or delete a line. A mistake is taken back with a second line and a reason | Built, tested |
| 316 | The patient says yes to one price and pays another | The price stands still when the plan is shown. A yes counts only for the total on the screen | Built, tested. The bill takes the price of the plan since sprint 10, part 3 |
| 317 | A yes in the app is taken for everything the law asks | The page has other ways, risks and price, and says "ask first". The dentist still has to explain | **Open: a lawyer has to say if it is enough** |
| 318 | A parent says yes for a child who can decide alone, or reads the plan | From 12 years on it stands in no account of somebody else. At the desk a reason is needed | Built, tested |
| 319 | Plus and minus change places in a prescription for glasses | The sign is a button of its own, a number without a sign is refused, and the page asks when it looks strange | Built, tested. Our limits are a draft |
| 320 | An axis without a cylinder, a lost point, both eyes in one distance | Refused with words that say what to do | Built, tested |
| 321 | An old prescription is used | At most 12 months from the test, less one day. No order with an old or stopped one | Built, tested. Paper that is out there cannot be stopped |
| 322 | A prescription for glasses is used for contact lenses | The paper says no | Built |
| 323 | Wrong glasses from the laboratory reach the patient | No message "ready" before somebody ticks that both lenses were measured | Built, tested. A tick proves nothing |
| 324 | An exercise makes the pain worse, and the patient goes on | The therapist sets the limit. At that number the app closes the exercises at once, also without internet, and says whom to call | Built, tested in a browser, not on a real phone |
| 325 | The patient thinks that somebody watches the pain | The page says: call. The centre sees a number in its menu, and the therapist gets a message at once | Built, tested. **Nobody promises that it is read** |
| 326 | A message on the phone tells what is treated | "A plan", "what we ordered". No teeth, no glasses, no price | Built, tested |
| 327 | Prices, plans or glasses stay on a phone | Only exercises are kept for use without internet, and they go when somebody signs out | Built. Not tested on a real phone |
| 328 | A yes or no without internet is lost, and the patient thinks it was sent | It is never kept for later. The page says that it did not arrive | Built, tested |
| 329 | A hygienist does work that only a dentist may do | The name stands at each line. Both have the same role in our program | **Open: the centre has to look after it** |
| 330 | A colleague or manager sees what a doctor earns | Own right for shares: owner and finance only. A doctor sees the own one. The activity names no amounts | Built, tested |
| 331 | Somebody writes a cost and says yes to it alone | Another person says yes, with a limit. Only the owner may do both | Built, tested. **In a practice with one owner nobody checks the owner** |
| 332 | A finished month changes later | The database refuses new lines with a day in it, whatever program tries. Amounts and days cannot be changed | Built, tested |
| 333 | A payment slips in while the month closes | Bills, payments and closing wait for each other | Built. Not tested with real load |
| 334 | The same bank file twice, or OFX and CSV of the same days | A mark for each line. Two equal amounts of one day are counted | Built, tested |
| 335 | The file of a private or wrong account | A new account needs a tick. Without a number in the file we cannot know | **Partly open** |
| 336 | Names and numbers of patients in bank files | The file is not kept, words are locked, long numbers cut to four digits | Built, tested |
| 337 | A wrong match hides missing money | "Sure" needs one single fit. A person taps. Undo stays in the list. A fee is limited to 6% | Built, tested. The Money check shows what is left over (12C). **A person can still accept a wrong fee** |
| 338 | Own deposit confirmed by the same person | The rule of the safe counts here too | Built, tested |
| 339 | A name or a cost runs as a sum in Excel | A quote in front, also for wide signs. Excel can still differ | Built, tested |
| 340 | Shares that break the rules on fees | Words on the page, and the switch asks for a lawyer first | **Open: a lawyer has to read it** |
| 341 | Someone takes our sheet for a tax return | Each page and paper says what it is not | Built. **An accountant has to read it** |
| 342 | A stolen computer shows the patients of today | Only today, locked with a code of the person, slow to guess, gone after the day. The page asks for a lock of the whole disk | Built, tested. **With much computing a weak code can be guessed** |
| 343 | Somebody else at the same computer | Locks after 15 minutes, a code for each person, sign-out deletes the list | Built, tested. **Within the 15 minutes it is open** |
| 344 | A tap counts twice, or two windows send it together | One key per tap, a lock in the database, bill and payment have keys that come from it | Built. Twice after each other is tested, at the same moment is not |
| 345 | Two files for one person hide an allergy | The server compares, a person decides. A file number counts only with the birth date | Built, tested. **A person can still choose wrong** |
| 346 | Cash taken without internet is kept back | Papers with running numbers, no quiet take back, "solved by hand" needs words and stays for ever | Built, tested. **Cash without a paper is not seen by any program** |
| 347 | Clearing the browser, or a broken computer, loses what waits | A warning on the page and the number that waits. We ask the browser to keep it | **Open: it cannot be prevented** |
| 348 | The code is lost while something waits | It can only be thrown away, with a line in the list. The papers help | Built, tested |
| 349 | Somebody lost the right, or left, in the meantime | The server asks for the right again at each tap, and for the same person | Built, tested |
| 350 | A wrong clock changes the order or the day | Corrected with the time of the server, never later than now, never before the step in front | Built, tested |
| 351 | An old program stays in the browser after an update | A new mark with each build. The server still takes the old taps | Built. Update over a real break not tested |
| 352 | A sign-in page of another network is taken for ours | Our page carries a mark, anything else is not kept | Built |
| 353 | The helper in the browser keeps pages with patient data | It works for `/desk` only and keeps only its own files | Built, tested |
| 354 | Cash of yesterday lands in today or in the next month | Written on the page of limits, the line shows both times | **Open: ask the accountant** |
| 355 | A hostile script in the open desk reads the list | No outside scripts on this page, names are shown as text only, one day of data | Built. **A lock does not help while the desk is open.** Not tested by an outsider |
| 356 | The blood of one patient in the tube of another | No label before name and birth date fit, one patient at a time, 30 minutes, the label on the tube is read. How the person was known is written down, and if the file was open here just before | Built, tested, more in 11E. **Whoever has the file open can still type the birth date without asking** |
| 357 | Two labels with the same code | A new label ends the old one. A code can be on one tube only, the database refuses a second | Built, tested |
| 358 | Labels of two tubes of one patient are swapped | The page says which tube the label belongs to | Built, tested. **Blood in the wrong colour is not seen** |
| 359 | A tube gets lost and nobody notices | Every tube needs an answer. Late ones come up by themselves | Built, tested |
| 360 | The laboratory taps "all received" without looking | It has to type the number that it counted | Built, tested. **It can still count wrong** |
| 361 | A wrong tube, time or temperature in the list | Only from the handbook, with a tick and a name | **Open: a laboratory has to read the list of each centre** |
| 362 | Somebody finds a bag and opens the page with the code | The page shows one bag, without tests and reason, for 14 days. The paper itself shows more | **Partly open: the paper is readable. Use a closed pocket** |
| 363 | Somebody with the code says "received" or "refused" and it is not true | Name of who says it, each step in a list, the centre can call | **Partly open: we do not know who it is** |
| 364 | Guessing codes of bags | Ten signs, limit for each address, an end after 14 days | Built |
| 365 | Test names tell reception or family about an illness | Reception does not see them, not in the log, not on the label, in the app only with a tick, not kept on the phone | Built, tested |
| 366 | An HIV test is ordered like any other | A mark for tests with rules of their own: a talk alone and a yes before, never in the app list, told in person before it is shown | Built, tested, 11E. **The age and who says yes for a child are not checked. A lawyer has to read it** |
| 367 | A refused sample is known, and nobody calls the patient | It stays on top of the list until somebody decides. A message "please call us" goes out with one tick | Built, tested, 11E |
| 368 | The sticker of a laboratory has a number that is used again after years | The page refuses it, and a new sticker is taken | Built, tested |
| 369 | A phone in another time zone gives a wrong time for the bag | The app says in how many hours, the server counts. The website starts from the time of the centre | Built, tested in three time zones. Found by our own checks |
| 370 | Somebody reads a locked phone and learns of an illness | Six fixed sentences without name, centre, day or kind. A test looks for forbidden words | Built, tested |
| 371 | Apple, Google or Expo see who is a patient | Neutral words, a random number, no page. They still see that our app sent something, and when | **Partly open: a lawyer has to say if this is allowed** |
| 372 | A notification is swiped away and a visit is missed | Reminders and cancelled visits go by SMS too | Built, tested |
| 373 | The phone is off or the app is gone, and nobody knows | We ask for the receipt after 15 minutes. No good news for 2 hours: SMS | Built, tested with the made-up service only |
| 374 | The next person on a phone gets notifications of the one before | One phone, one person, the last who signed in. The address goes with the sign-in | Built, tested |
| 375 | Signed out without internet, notifications go on | The phone takes itself off at Apple or Google | Built. **Not proven on a phone** |
| 376 | A thief deletes the account | Birth date again, an SMS, 7 days to come back | Built, tested. **Who has the phone and knows the birth date can do it** |
| 377 | A mistake in the program erases somebody | Only a function of the database can erase, and only an account that asked, after the time | Built, tested |
| 378 | The account goes and a centre has no owner | Not possible for the only owner | Built, tested |
| 379 | People think that the file at the centre is gone too | Said before the last tap, on the open page and in the privacy text | Built |
| 380 | A backup is put back and brings erased people back | A list of the erased accounts lies beside the backups. `accounts:erase-again` erases them again, without a second message | Built, tested. **Somebody has to run it: it stands in the plan for the bad day** |
| 381 | HQ stops an app that people still need | The page says how many phones it stops, asks for a tick, and signing out always works | Built, tested |
| 382 | A false store link leads to a false app | Only pages of the App Store and Google Play | Built, tested |
| 383 | A fixed code for the people of the stores becomes a back door | There is none. They look around on a system of its own with made-up people. The address needs two settings and never works in production | Built, tested, 11D. **The system has no server yet** |
| 384 | The privacy page says something that is not true or not allowed | It says that it is a draft | **Open: a lawyer** |
| 385 | Somebody sends a foreign address as the address of a phone | Only the form that Expo uses. The service refuses others | Built, tested |
| 386 | The key for notifications gets out, and somebody writes to all patients | Kept locked in HQ, never in an app or a file. Addresses are locked too | Built, tested. **Turn the key in Expo if in doubt** |
| 387 | A colleague or the owner reads what somebody told the counsellor | A new code for 10 quiet minutes, and a rule in the database that asks who reads | Built, tested, also against the table itself |
| 388 | Somebody who runs the server reads the notes | The words are locked, but with the key of the centre | **Partly open: an own key per counsellor would help, and then a lost key is a lost file** |
| 389 | The counsellor goes away from an open screen | It closes after 10 quiet minutes, and with one tap | Built, tested. **10 minutes are long in an open office** |
| 390 | A long note is lost because the lock closed | Typing keeps it open, saving has half an hour more | Built, tested |
| 391 | The log or a message says that somebody has a problem | The log says that there was a talk, never what. No message is sent at all | Built, tested. **That there are talks is known to the care team and the owner** |
| 392 | Somebody is in danger, and nobody calls | With a safety plan there is always a next day, and it comes up | Built, tested. **Nobody is told when the counsellor is ill: comes with 11C, leave with cover** |
| 393 | A plan is shared, taken back, and still read | Only the plan that counts now is open, by a rule in the database | Built, tested |
| 394 | A counsellor has gone and a patient in danger is not found | Nothing yet but the hand-over before | **Open: lawyer and owner** |
| 395 | A partner reads the safety plan on the phone of the patient | It is not in the app | Built. **Paper can be found too** |
| 396 | A help number is wrong or old | Taken from two public pages on 26 December 2026 | **Open: call each one before going live** |
| 397 | Baby and mother are mixed up, or twins | Own files, names in every line, one answer for each | Built, tested |
| 398 | A sign of danger is ticked and nobody acts | Stays on top, with numbers to call, until somebody writes what was done. For a sign that cannot wait, the midwives and doctors get a message | Built, tested |
| 399 | The list of signs is too short or wrong | From a paper of the Department, shortened. Marked as a draft | **Open: a midwife or doctor** |
| 400 | Parents get a message about vaccines after their baby has died | Messages stop, programmes end, visits send no reminder | Built, tested. **The programme of the pregnancy is ended by a person** |
| 401 | The phone of a health worker is stolen | One day of visits, locked, key in the safe of the phone, gone at midnight | Built. **Not proven on a phone. Whoever knows the PIN of the phone can read it** |
| 402 | A cry for help stays on a phone without internet | The numbers to call stand on the screen at once, and it says that nobody has it yet | Built, tested |
| 403 | An answer is sent twice, or by the next person on that phone | A key for each answer, and only the same person sends it | Built, tested |
| 404 | The clock of the phone is wrong | The list ends all the same, and a time in the future becomes now | Built, tested |
| 405 | A health worker goes to somebody who is dangerous, or alone | A line "careful", shown on top | **Open: no alarm button, nobody sees that somebody did not come back** |
| 406 | Colleagues learn why somebody is away | The diary and the log say only "away". The kind is for the person and whoever looks after people | Built, tested |
| 407 | An illness of a colleague is written down | Never asked, health words are refused, a sick note is not kept | Built, tested. **No list knows every word** |
| 408 | Somebody says yes to the own days off | Another person has to answer, unless there is nobody else | Built, tested |
| 409 | A patient comes, and the doctor is away | Every line without anybody is counted and stays on top until somebody takes it | Built, tested |
| 410 | A visit goes to a person who may not do it | Only the same role in the care team, at work and free then | Built, tested. **Two doctors can still have different skills: a person chooses** |
| 411 | Who sees a counsellor becomes known through the hand-over | HR and owner see a line without a name. Only the new counsellor sees the call | Built, tested |
| 412 | A patient in danger waits while the counsellor is ill (392) | The contact goes to another counsellor and can never be closed as "not reached" | Built, tested. **If nobody enters that the counsellor is ill, nobody knows** |
| 413 | Somebody who has left still gets in | Access stops the morning after the last day, by itself | Built, tested. Until that morning it is open: for a bad ending use Stop in Team |
| 414 | A stranger calls and asks about a patient | Name, birth date and one more fact, never a word on what was wrong, 3 tries for a call | Built, tested. **An ex-partner can know all of it** |
| 415 | An agent tries out names | 15 wrong checks in a day, then stop. Each stands in the log of the call | Built, tested |
| 416 | An agent learns why a patient comes | Only day, time and person. No service, no reason, no file | Built, tested. **The name of a counsellor can tell something** |
| 417 | Health words land on the list of calls | Refused, with the way to the care team | Built, tested, see 407 |
| 418 | An emergency becomes a line on a list | Emergency numbers on top of every call | Built. **An agent has to hear it** |
| 419 | False missed calls fill the list | Signature with a secret, one number is one line, a limit for each minute | Built, tested |
| 420 | "It is about health", and nobody of the care team looks | A chosen colleague gets a message. The number stands in the menu | **Open: with nobody chosen, no message goes out** |
| 421 | Voicemail is heard by the family | The page tells what to say: first name and number | Text only |

## Easy start, sprint 11D
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 422 | Day and month are changed, and hundreds have a wrong birth date | The list has to prove how it is written, or a person says it. Examples stand next to the question | Built, tested |
| 423 | One person gets two files, or two people get one | Same ID number is left out, almost the same name is for a person. Nothing is joined by itself | Built, tested |
| 424 | A list with illnesses lies around | The file is not kept. Lines are locked, columns that were left out are gone at the next step, the rest after 72 hours | Built, tested |
| 425 | Somebody brings in the list of another practice | Owner and practice manager only, a tick, the log says who, take back for 14 days | Built. **The program cannot know it** |
| 426 | Taking back deletes a patient who has had a visit | Each table that names a patient is asked, also new ones. A changed file stays | Built, tested |
| 427 | A formula in the list runs in Excel later | The list of mistakes has only line numbers and our own words | Built, tested |
| 428 | A made-up patient gets a real bill or message | A centre of its own with another status. Messages are written down and not sent | Built, tested |
| 429 | Somebody writes real care into practice | Yellow bar on each page, a sign on each paper, the name of the centre says it | Built. **A person can still do it. It cannot be moved over** |
| 430 | A new function reaches real people from practice | What is allowed stands on a list. New is closed | Built, tested |
| 431 | Somebody has left and still opens practice | The real team is asked at every request | Built, tested |
| 432 | HQ learns about patients from the board | Only steps, a number of patients and an own note | Built, tested. **HQ people have to keep names out of the note** |
| 433 | The app of a real patient lands on the system for looking around | Own address, yellow line on the screen, forgotten after a restart | Built, tested in a browser |
| 434 | The system for looking around is filled up by strangers | 10 a minute for one address, a new database each night | **The nightly reset has to be set up with the server** |

## Results of the laboratory, sprint 11E
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 435 | A wrong number is typed and goes out | A second person compares and releases. Hardly possible values need a second look | Built, tested. **Two people can make the same mistake** |
| 436 | One person does both under two names | The account decides, each phone number is one person | Built. **Shared phones are not seen** |
| 437 | The range of another age, sex or machine | Own ranges of the laboratory, never two for one person, "No range" is said | Built, tested. **A wrong copy is not seen** |
| 438 | A result that cannot wait is not heard | On top until somebody has said it back, other colleagues after 30 minutes | Built, tested. **At night nobody may be there** |
| 439 | "Told" is tapped without a call | Name, way and time are written down for ever | **Partly open: we cannot hear the call** |
| 440 | A corrected number is not noticed, and the old one is used | The doctor gets a message, it is unread again, the old version stays visible | Built, tested |
| 441 | The patient keeps a wrong result on the phone | The value goes away at the next look. Results do not stay on the phone | Built, tested. **A picture of the screen stays** |
| 442 | A machine is wrong since yesterday and nobody knows | No result without a good check. A failed one brings back everything since the last good one | Built, tested. **A slow drift inside the limits is not seen** |
| 443 | Somebody types what the control should show | The page asks for what the machine shows | Text only. **Open until machines are connected** |
| 444 | A patient reads a hard result alone | A doctor writes the words. Could not wait, or rules of its own: told in person first | Built, tested |
| 445 | A child or partner reads the result in the app | Only a file that is connected and may see all. Children from 12 years not in the account of a parent | As before. **Whoever holds the phone can read it** |
| 446 | The switch goes off and results are gone | They can still be read | Built, tested |
| 447 | A tube is refused after its result is out | Not possible, the result has to be corrected | Built, tested |
| 448 | Reception or a collector reads results | They have no page and no number for it | Built, tested |
| 449 | A patient reads a wrong translation about health or consent | Two different native speakers have to read it. Until then it stays English. Drafts are shown on test systems only | Built, tested. **The page trusts the names that HQ types** |
| 450 | A name, day or number gets lost in a translation | The blanks have to be the same as in the English, on the page and in the table | Built, tested |
| 451 | The English changes and the old translation says something else | Another English is another text. The old one is shown to HQ as a help, never to a patient | Built, tested |
| 452 | Somebody approves a thousand texts with one tap | One text at a time, with a name and a tick. A table that comes back is always a draft | Built, tested |
| 453 | Somebody says later that they never checked it | A list that the database does not let anybody change or delete | Built, tested |
| 454 | A page half in isiZulu is read aloud with a wrong voice | The page says that it is isiZulu only when 90% of all texts are | Built, tested. **A mixed page is still read with an English voice** |
| 455 | Somebody gets stuck in a language and finds no way back | English stands first in the choice, in its own word, on the sign-in page and at home | Built, tested |
| 456 | A translated text brings code into the page | Marks of a page are taken out, and texts are only ever shown as text | Built, tested |
| 457 | A message does not go out because of a language | Any trouble with the language sends the English text | Built. WhatsApp stays English until Meta has approved the text |
| 458 | The language tells others who somebody is | It is kept with the account only. A centre and HQ do not see it | Built. **Whoever reads the SMS sees the language** |
| 459 | Somebody is blamed, and the team stops telling | Reasons are about the work, never about a person. A round has no field for who was watched | Built, tested. **A free line can still name somebody** |
| 460 | A lesson gives away a patient or colleague | Names of the team and of this patient are found and refused. The lead ticks that nobody can guess | Built, tested. **A story can be known without a name** |
| 461 | Everybody in the centre sees who has which infection | Names only for the care team. The quality lead sees numbers of files, owner and manager only sums, the desk nothing | Built, tested |
| 462 | The illness of a colleague is on the list | No name is asked, and the page says not to write it | Built. **In a small team everybody can guess** |
| 463 | A notifiable condition is not reported | A time, a warning in the menu, late in red. We never say that it was sent | Built, tested. **The centre has to copy the official list right and keep it up to date** |
| 464 | People think that we find outbreaks | The page says: we count what is written down, a sum is no proof | Built. **A small number jumps easily, and an empty list proves nothing** |
| 465 | The warning comes ten times | One open warning for each infection, until somebody writes what was found | Built, tested |
| 466 | A round is made nicer later | The database lets nobody change or delete it. The lines stand in it as they were that day | Built, tested. **Nobody can prove that somebody really looked** |
| 467 | A change is written down and never done | A person, a day, red when late. The report cannot be closed before | Built, tested |
| 468 | A change is done and does not help | After 30 days the lead is asked. No means: a new task | Built, tested |
| 469 | Our examples are taken for the inspection list of the OHSC | The page says that they are not | Built. **A quality lead has to read them** |
| 470 | Money goes back twice, once by hand and once online | Never more than the centre holds for the bill, what is on its way counts already | Built, tested |
| 471 | Paid by card, taken out in cash by a colleague | Needs a reason. It stands in the Money check until somebody else has looked | Built, tested. **Two people together can still do it** |
| 472 | Somebody ticks off the own mistake | Not possible for money that this person wrote down. Name, words and amount stay | Built, tested. **A practice of one person is alone** |
| 473 | A line is ticked off and the amount changes later | The answer counts for this amount only | Built, tested |
| 474 | Cash for change gets less every day | A smaller amount than the day before is shown with the name | Built, tested |
| 475 | A vendor is paid twice | Same amount and name within 10 days is shown. A finished bill takes no second line | Built, tested. **Seen after it happened: we are not in the bank** |
| 476 | A payment is undone to hide it, although the money came | Not possible while the bank shows it. Undone later than the same day, both lines have to be found | Built, tested. **Cash without a bill is not found** |
| 477 | Goods went back and the costs and VAT stay too high | Shown until the money back is in the costs | Built, tested. **VAT is shared out evenly, the credit note counts** |
| 478 | The list for the accountant holds names of patients | Only numbers of bills. The words of the bank stay on the page of the bank | Built, tested. **What somebody types as an answer can hold a name** |
| 479 | People trust the green sign too much | The page says what it compares, and until which day | Built. **Two mistakes that cancel each other stay hidden** |
| 480 | HQ keeps money of a centre that paid too much | It is written down, stays open and is shown until it went back | Built, tested |
| 481 | An invoice of HQ is missing and nobody notices | Centres without an invoice for this month are listed | Built, tested. **HQ makes no invoices for vendors yet** |
| 482 | The back button shows the last patient on a shared computer | What the browser remembers is locked. Signing out throws the key away | Built, tested in a browser |
| 483 | A made-up address leads a link in a message to a criminal | Only addresses in the settings are answered | Built, tested. **Has to be set on the hosting, the page Protection says if it is not** |
| 484 | Behind a load balancer one bad visitor locks out all | The address range of the load balancer stands in the settings | Built, tested. The page Protection sees it |
| 485 | A new page is made and somebody forgets the door | A test goes through all addresses and stops the build | Built |
| 486 | Somebody who left HQ still comes in | A super admin ends the access, all sessions end at once | Built, tested. **Adding a person is still done on the server** |
| 487 | Two super admins end each other and nobody is left | Nobody can end the own access, and both are locked while it happens | Built, tested for the own access |
| 488 | A super admin becomes a criminal | Every step is in the log, nobody can delete a line | **Partly: no second person has to say yes** |
| 489 | A breach is found and nobody knows what to do | Steps with a time and a person, the first one is stop | Built. **A lawyer has to read the steps** |
| 490 | Centres hear too late of a breach at HQ | The step has a limit of 24 hours and leads to "Tell centres" | Built |
| 491 | The words about a breach help the next criminal | Locked in the database, only two roles of HQ read them | Built, tested |
| 492 | A breach is made smaller afterwards | Lines are only added, the program has no right to change them | Built, tested |
| 493 | "The backup works", and the amounts are other ones | All amounts are added up before and after | Built, tested with 44 columns |
| 494 | Practices are written down and were never done | Name, time and what was seen stand there. Putting back a backup cannot be written down by hand | **Partly: we believe people** |
| 495 | A setting of the live server is not safe | Eleven settings are read from the server itself | Built, tested. **It does not see the hosting around it** |
| 496 | The page Protection tells a criminal where the hole is | Only two roles, and it never says what a setting is | Built, tested |
| 497 | Many centres at once make the program slow | Measured with 300 centres. Four slow places are repaired | **Small machine, only reading. Not measured on the hosting** |
| 498 | One very big centre makes it slow for its neighbours | 30 000 patients: every page under half a second | Built, measured |
| 499 | We test our own work and miss what we did not think of | Written down as a practice that is due | **Open: an outside company, before the first real patient** |
| 500 | A dangerous value is signed together with usual ones | Twelve reasons keep it out, and the server looks at each one again when somebody signs | Built, tested, also with a page that lies |
| 501 | Somebody ticks twenty lines without reading | No "select all", at most 20, every value stands there | Built. **We cannot see if somebody reads** |
| 502 | A tube was mixed up and the value is inside the range | The value before stands beside it. The laboratory can set how far is too far | Built, tested. **Nothing is found when nobody sets it, or when there is no value before** |
| 503 | A result that cannot wait waits for a signature | A second person releases it, and the signature comes later | Built, tested |
| 504 | The doctor believes that an unsigned result is signed | "The pathologist has not signed it yet" stands on top | Built, tested |
| 505 | Nobody confirms a result that cannot wait | After 30 minutes all doctors and pathologists get a message | Built, tested. **Needs a real SMS service. Once only: after that people have to look** |
| 506 | Too many alarms, and nobody listens | Once for each result, at most ten people | Built, tested |
| 507 | Somebody signs the own typing | Not possible in a group and not later. Alone only when typed twice blind | Built, tested |
| 508 | Words of the pathologist are changed later | The program has no right to change a signature. More words are a new line | Built, tested |
| 509 | New words, and the doctor has read the result already | It stands on the list of the doctor as new | Built, tested. **No message goes out for that** |
| 510 | A ready sentence is put under the wrong result | It can be read and changed before signing | Built. **A person has to read it** |
| 511 | Somebody signs whose registration has ended | The number is missing, and the page says so. Nobody is locked out | Built, tested. **We do not ask the HPCSA** |
| 512 | The last pathologist leaves, and tests wait for a signature | Results that cannot wait still go out. The laboratory can change who signs | Built. **Nobody gets a warning about it** |
| 513 | "Compared with the machine" is ticked and not true | A second person, and the check of the machine | **Open until machines are connected** |
| 514 | An app asks the server without end, and stops it for everybody | A test counts what each app asks on its first page | Built, tested. **It happened: from part 1 of sprint 12 until now, on test systems only** |
| 515 | The phone of a helper stands in another time zone, and the list shows the wrong day | The day of the phone counts | **Open: somebody who helps from abroad sees another day** |
| 516 | Somebody opens the live system too early or by mistake | Three doors, a list, and two different people | Built, tested |
| 517 | One person signs twice, or with a second account | The same person cannot say yes twice | Built, tested. **Two accounts of one person are not found** |
| 518 | Points are ticked and are not true | Name, day and words stand there. 11 points are checked by the platform | **Partly: we believe people for 12 points** |
| 519 | A yes or a stop is changed later | The program has no right to change or delete it | Built, tested |
| 520 | Something on the list breaks after going live | The page says it in red | Built, tested. **No message goes out, somebody has to look** |
| 521 | A stop leaves patients without their centre | Centres that are open go on | Built, tested |
| 522 | Booking does not work in a new centre and nobody notices | Counted, and the centre stands on top with the reason | Built, tested. **Faults before the page of the centre are not seen** |
| 523 | Counting becomes watching people | Only numbers per centre and day. The mark against counting twice is scrambled and ends after a day | Built, tested |
| 524 | A false app with our name | The page says: only from the stores, never a file | Built. **Nobody searches the stores for copies yet** |
| 525 | A bad version of an app is on many phones | Steps of the stores, and "too old" in HQ | Written down. **Not tried with a real store** |
| 526 | HQ learns who is unhappy, and the owner hears it | Only how many. The mark against answering twice is scrambled, and for days it is gone after two days | Built, tested. **In a very small centre the number says who it was** |
| 527 | A training shows real patients to a trainer | The sheet says: practise with made-up patients | **Partly: nobody can stop a trainer from looking at a screen** |
| 528 | People work with patients before they can | "No training yet", "few have practised" and "need more help" stand on top at HQ | Built, tested. **It is a warning, not a lock** |
| 529 | A repair is promised and forgotten | Late ones have a number in the menu | Built, tested. **No message goes out at night** |
| 530 | Words on the list tell other centres something about one centre | The form says "no names" | **Partly: a person writes it, nobody checks it** |
| 531 | A danger for patients is put on the list as "small" | Help and Safety stay apart: a danger is written under Safety | **Partly: HQ has to see the difference** |
| 532 | Finishing one line sends hundreds of messages by mistake | The form says how many people get it before the tap | Built, tested. **A message cannot be taken back** |
| 533 | A vendor gets an invoice that belongs to somebody else | Exactly one owner, checked by the database. Each vendor finds only its own | Built, tested |
| 534 | Two invoices with one number, or a hole | One lock and one row for centres and vendors | Built, tested |
| 535 | A shop closes because of an invoice, and centres get no goods | Nothing closes by itself | Built, tested. **The owner has to decide if it stays so** |
| 536 | HQ learns who buys what | Numbers per vendor. A test looks that no name of a centre is on the page | Built, tested. **With one centre only, the number says who it was** |
| 537 | A vendor is judged by bad luck | Nobody is judged under 5 orders, and nothing happens by itself | Built, tested |
| 538 | A vendor says the goods were in time, and they were not | The centre says when they came, not the vendor | Built. **With a code at the door both agree** |
| 539 | The trial is ticked and was never done | Name, day and words stand there, nobody can delete them | **Partly: we believe people** |
| 540 | Somebody of HQ writes well about the own company | Not possible with the same phone number | Built, tested |
| 541 | It is broken at night and nobody knows | A look each minute, first person, second person, all super admins | Built, tested. **Nobody is on call yet** |
| 542 | The watcher itself stands still | Other cells raise an alarm, and `/pulse` says no to a service outside | Built, tested between three cells. **The service outside is missing** |
| 543 | The alarm cannot go out, because the workers or the memory are broken | It does not use the queue. When a message fails, the next person is called | Built, tested for workers. **When the memory is down, the timer stands still too: then only the outside sees it** |
| 544 | Too many alarms, and nobody looks any more | Two bad minutes in a row, what can wait comes in the daytime, once an hour at most after the third call | Built, tested. **The levels are a guess** |
| 545 | A person is woken again and again and makes mistakes | Nights are counted on the page | **Partly: it stops nobody** |
| 546 | The numbers of the watch show who opened what | Only how many. No person, no centre, no address of a page | Built, tested |
| 547 | Somebody pretends to be another cell | Signed with a secret of 64 letters, two minutes, only from the list, the same answer for each reason | Built, tested |
| 548 | An old message of a cell is sent again and hides that it is silent | The time inside has to be newer than the last one | Built, tested |
| 549 | A stolen cell asks which phone numbers work with us | It can ask only yes or no, for a number it has already, 600 times a minute | **Partly: with many cells use a lower limit and an alarm** |
| 550 | Another cell sends our people to a wrong address | The address comes from our own list, never from the answer | Built, tested |
| 551 | The secret of a cell gets known | Shown once, stored locked, not in the log | Built, tested. **To change it: take the cell off the list and add it again** |
| 552 | A cell takes too many centres and gets slow for all | Full means full, counted under a lock | Built, tested. **1 000 was never measured on real hosting** |
| 553 | A patient has two accounts in two cells, and a doctor sees half of the story | No real people in the second cell before there is one list of people | **Open. Written in sprint 13, part 4** |
| 554 | A broken program reaches all centres | Test cell first, ten questions, the old one comes back, the others keep theirs | Built, tried with three cells on one computer. **Never on real servers** |
| 555 | The practice script is started on a live server | It uses its own databases, its own small server, and says so on top | **Partly: a person can still do it** |
| 556 | Somebody with a pacemaker goes into the magnet | Six questions, "does not know" stops too, asked twice, a doctor decides | Built, tested. **We believe that the questions were really asked** |
| 557 | A child that nobody knew of gets radiation | The question comes by age and region, and cannot be left out | Built, tested. **It depends on the tick "between knees and diaphragm" of each picture** |
| 558 | Our questions are wrong or too few | A registered person of the centre reads them before the first patient, and again after each change | Built, tested. **No radiographer has read them yet** |
| 559 | A picture of the wrong person | Birth date typed, not shown before it. The file of the machine is compared | Built, tested. **At the machine itself somebody types the name** |
| 560 | The wrong side | Asked for in the order, said by the patient, compared with the file | Built, tested |
| 561 | Somebody finds an illness on our simple picture, or misses one | It says what it is for. No measuring, no zoom, no contrast | **Partly: a person can still do it** |
| 562 | The same picture is made twice for nothing | A second look within 30 days | Built, tested. **Only pictures of this centre are known** |
| 563 | A dose is typed wrong by ten or a hundred | Unit of the machine, one unit inside, a second look at 5 times the usual | Built, tested. **Before the tenth picture nothing is compared** |
| 564 | A dose is held against one patient | The level is compared with the middle of many | Built, tested |
| 565 | A file is made to break the server | Each length is checked, a limit for values and points, broken files in the tests | Built, tested |
| 566 | A file brings a program with it | It is never run, goes out as a download, and the browser may not guess what it is | Built, tested. **There is no virus scan** |
| 567 | Names stand in the file of a machine | Locked on the disk. Only doctors and the people at the machine open it, and that stands in the log | Built, tested |
| 568 | The register leaves as a file for Excel | Few people may, and it stands in the log | Built, tested. **After that it is on their computer** |
| 569 | Someone deletes a bad picture from the register | Nobody can: not the program, not the owner | Built, tested |
| 570 | Pictures get lost and nobody notices | The disk keeps copies | **Open: the night check does not count these files yet** |
| 571 | Someone without a licence works with the beam | Only two roles may | Built, tested. **The owner gives the roles, and we do not ask the HPCSA** |

## Sprint 14, part 1: results in plain words
| No. | What can go wrong | What we do | State |
|---|---|---|---|
| 572 | A patient reads something bad alone at night | Results that cannot wait and tests with own rules, such as HIV, need the tick "I have told the patient myself" | Built, tested. **The program believes the doctor** |
| 573 | "As it should be" stands beside a value that is not | The server refuses this head when a value is not as usual | Built, tested |
| 574 | Our program explains what a value means | It never does. Words about a test come from the centre, and count only after a doctor has read exactly these words | Built, tested |
| 575 | Somebody changes the words while a doctor reads them | The yes belongs to these words. Changed: read again | Built, tested |
| 576 | A message on a locked phone tells about a test | It says only that something is new. The address in it leads to the first page | Built, tested |
| 577 | Health words go to a voice service on the internet | Only voices that live in the device. None there: no button | Built. Rule tested. **On Android we go by the name of the voice. Not tried on a real phone** |
| 578 | The voice of a doctor leaks | Locked on the disk, never in the browser cache, only for this patient and doctors of the centre | Built, tested. **The night check of backups does not count these files yet** |
| 579 | A file that is no sound is uploaded | At most 2 MB, the first bytes are checked, served with a fixed kind | Built, tested |
| 580 | The microphone is open on other pages | Only the page of one result, only for doctors, and the browser asks. Never the camera | Built, tested |
| 581 | A patient writes about an emergency and waits | Emergency numbers stand above the question. The page says that 24 hours is no promise | Built, tested. **We do not read questions for danger signs** |
| 582 | Nobody answers | After 24 hours every doctor sees it. Same when the doctor has left | Built, tested. **At night and on holidays nobody is warned** |
| 583 | A question is lost when the result is corrected or taken back | It goes along to the new result, or stays on the list for a call | Built, tested |
| 584 | A patient never opens a result that needs something | After 2 days it stands on the list to call, others after 5 | Built, tested |
| 585 | A result is never told to anybody | After 7 days it stands on the page of the doctors, not as usual on top. Older than 90 days it leaves the list | Built, tested. **Nobody gets a message about it** |
| 586 | A stranger opens a result by its address | Every address looks for the account, the connection and the file | Built, tested |
| 587 | A parent reads the result of a child of 12 or more | Not shown, as everywhere | Built, tested. **A lawyer has to confirm the age** |
| 588 | One tap sent twice becomes two questions | Each question has a key | Built, tested |
| 589 | A patient sends hundreds of questions | 3 without an answer, 40 lines for one result, and a limit per minute | Built, tested |

## Orders from the note, results in the story and follow-up (sprint 14, part 2)
| No. | What can go wrong | What we do | State |
|---|---|---|---|
| 590 | An urgent result goes to everybody, and everybody thinks that somebody else does it | It stands with one person by name. After 15 minutes without a yes, with the next one | Built, tested. **The 15 minutes are our own choice. A doctor has to confirm them** |
| 591 | The person who ordered it is away | The stand-in of the day off, then the list of the centre, then the doctors from A to Z | Built, tested |
| 592 | Nobody answers at all | It goes round, at most 8 times, and stays in red on the page and in the laboratory, which has to call | Built, tested. **After 8 it is only the call of the laboratory** |
| 593 | The one who has it now has no signal or the phone is off | The next one gets it after 15 minutes. The laboratory calls as before | Built, tested. **No real phone has received one** |
| 594 | The name of an HIV test stands in the story, on a list or in a note | "A test with rules of its own" everywhere outside the page of the result | Built, tested |
| 595 | A role that may not see results reads them in the story | The story asks the same right as the page of the result | Built, tested |
| 596 | A doctor taps "I have read it" on a result that was corrected a moment ago | The tap carries the version. An old one is refused | Built, tested |
| 597 | The note is lost while tests are ordered | The order is sent quietly, the text stays, and is kept as a draft | Built, tested |
| 598 | One tap sent twice orders twice | Each order and each follow-up has a key | Built, tested |
| 599 | The note says "ordered", but the order failed | The line is written only after the server has said yes | Built, tested |
| 600 | The note is thrown away, the order stays | The order counts at once and stands under Tests with who ordered it. The screen says "Order" | **Known. A doctor has to say if this is right** |
| 601 | A follow-up belongs to somebody who has left | Every doctor sees it. A handover gives all of them to a colleague | Built, tested |
| 602 | A follow-up is late and nobody looks | After 3 days every doctor sees it. In the morning one message for what is due that day | Built, tested. **Late ones send no second message** |
| 603 | Somebody moves a follow-up again and again | Each move needs a reason and stays in the history. Nobody can change a line | Built, tested |
| 604 | "Test again" stays open although it was done | Ordering the same test ends it by itself | Built, tested |
| 605 | An outside laboratory never sends the paper | A follow-up "Has the result come?" after 3 days | Built, tested. **Results of outside laboratories do not come in by themselves** |
| 606 | The message in the morning tells something about a patient | It says only that something is due | Built, tested |
| 607 | One card on the page of a patient breaks the whole page | Happened: with imaging switched on, the file of a patient stayed white, since sprint 13. Repaired, with a picture for unknown cards and a browser test | **Repaired** |

## Claims for the medical aid (sprint 14, part 3)
| No. | What can go wrong | What we do | State |
|---|---|---|---|
| 608 | The program chooses an illness | It offers what was typed or used before. Only the person who treated confirms, with name and time | Built, tested |
| 609 | A clerk writes a code that pays more | A clerk can only ask. The program never says which code pays more. A change of codes stands in the history, with the old ones | Built, tested |
| 610 | The medical aid learns an illness that the patient wanted to keep private | No claim without a yes of the patient. A no stops a finished claim at once | Built, tested. **What was sent before cannot be called back** |
| 611 | More goes out than is needed | Only what the regulation lists. Never a note | Built, tested |
| 612 | The clerk reads notes of patients | Only the person who wrote the note sees it beside the claim | Built, tested |
| 613 | The desk sees codes of illnesses | The desk sees the medical aid of a patient, not the claims | Built, tested. **In a centre where the owner does the claims, the owner sees codes** |
| 614 | We deliver a list of codes that is not ours | None in the program. Each centre loads its own and writes why it may. The demo has invented codes | Built, tested. **WHO has not answered us yet, because nobody has asked** |
| 615 | A centre loads a list that it may not use | It has to say yes and write its source. We cannot check it | Known |
| 616 | An old list says yes to a code that ended | The name, day and source of the list stand on the page | Built. **Nobody is told about a new list** |
| 617 | "The medical aid said yes" is taken as a promise | It says each time that it is no promise, and that our share is a guess | Built |
| 618 | The answer was about another membership | An answer counts only for the same scheme, member and dependant, and from 7 days before the visit | Built, tested |
| 619 | A claim goes out twice | One claim for each bill. The same service on the same day, and money that came already, have to be looked at | Built, tested |
| 620 | A claim is too late | The day stands on each claim, the soonest first, red in the last 30 days. We count 4 months from the day of the treatment, the careful reading | Built, tested. **A lawyer has to confirm how to count** |
| 621 | Somebody changes a claim after it was finished | It is locked, with a copy of everything. Opening it again needs a reason | Built, tested |
| 622 | The bill is cancelled, the claim goes on | It ends with the bill. When it was sent, the line says: tell the medical aid | Built, tested |
| 623 | People think that "ready" means sent | Each page says that nothing has left the program | Built. **Not tried with real people** |
| 624 | A huge or broken file stops the program | At most 12 MB and 60,000 codes, read line by line. 45,000 made-up codes: 0.3 seconds, a search 17 ms on our computer | Built, tested |
| 625 | A child of 12 or more has an own say about private things | The page asks for one yes for the patient | **Not built. A lawyer has to say how** |

## Link to the medical aids, test side (sprint 14, part 4)
| No. | What can go wrong | What we do | State |
|---|---|---|---|
| 626 | The same claim goes out twice after a broken line | Each one has one key. After a try without an answer we first ask what became of it | Built, tested with our own switch. **A real switch has to know the key too** |
| 627 | The program stops between sending and writing it down | "It leaves now" is saved before it leaves, so the next try asks first | Built, tested |
| 628 | A claim waits for ever and nobody knows | 6 tries in about 6 hours, then a person decides. The page and the board say so | Built, tested. **No message goes out about it** |
| 629 | Somebody sends by hand while it is still on its way | Locked until there is an answer or we gave up. Then a person writes what the medical aid said on the phone | Built, tested |
| 630 | Wrong keys use up the tries | They are not counted. Everything waits until the keys work | Built, tested |
| 631 | A question tells more than is needed | Scheme, plan, member number, dependant, birth date, practice number. No name, no illness | Built, tested. **A real switch may ask for more** |
| 632 | An illness stands in a log | The log says only: asked or sent, the answer, how long it took. What came back is locked | Built, tested |
| 633 | A name or number of a patient stands in an error of the service | Words of a service are never copied into a note | Built, tested |
| 634 | HQ sees patients through the link | HQ reads one line for each centre: works or not, and how many wait | Built, tested |
| 635 | The test switch answers on the live system | It exists only when the system says that it is a test system | Built, tested |
| 636 | Practice sends something out | Nothing goes out of practice | Built, tested |
| 637 | The patient says no while a claim is waiting | It stops, if it has not arrived. If it has, the history says so | Built, tested. **What has arrived cannot be called back** |
| 638 | We ask about somebody who only says who he is | Nobody is asked about before the desk has seen who it is | Built, tested |
| 639 | A thousand questions at once at half past six in the morning | One after the other for each centre, 500 at most | Built. **Not measured with many centres** |
| 640 | A person with the keys of a centre reads memberships | Keys are locked with the key of the centre, and never shown again | Built, as with all services |
| 641 | A refused claim is lost | It opens again by itself, with the reason and 60 days | Built, tested |
| 642 | Somebody finds an illness on our small picture, or misses one | Each picture says that it is not for a diagnosis. No tool to measure. The report says where it was read | Built. **People can still do it** |
| 643 | A finding that cannot wait lies on a list | One doctor by name, the next one after 15 minutes, red for the radiologist until somebody confirms | Built, tested. **No real message has gone out** |
| 644 | The order was typed by the desk, so the finding goes to a receptionist | Only people who may act on it are asked | Built, tested |
| 645 | The radiologist confirms the own finding | Only who looks after the patient can, or a call with a name | Built, tested |
| 646 | Left and right are mixed up | The words are compared with the order, and above with below | Built, tested. **Only in English** |
| 647 | An older picture is forgotten | It stands beside the new one, and signing without it asks once more | Built, tested |
| 648 | A signed report is changed quietly | The database allows no change. A mistake is a new version with a reason | Built, tested |
| 649 | The doctor acts on a report that was corrected | It is unread again, the doctor gets a message, and while it is looked at the page says so | Built, tested |
| 650 | A patient reads something bad alone on a phone | Nothing is shown without a doctor. When it is serious, the doctor has to have told it | Built, tested |
| 651 | The patient keeps old words after a correction | They go away with the new version | Built, tested |
| 652 | A draft of the computer loses a "no" | Marked, each line is ticked by a person, and the report says that there was a draft | Built, tested with invented mistakes |
| 653 | Half a report is read by others | Only the reader sees it. Whoever takes the picture over starts empty | Built, tested |
| 654 | A name goes to the maker of a viewer | It gets the number of the order only | Built, tested. **A real viewer has names in its own archive** |
| 655 | The test viewer opens on the live system | It exists only on a test system | Built, tested |
| 656 | Pictures from before the switch are never read | The page counts those of 30 days, one tap brings them on the list | Built, tested. **Older ones are not counted** |
| 657 | Turning the switch off loses an urgent finding | It goes on from doctor to doctor, and can be confirmed | Built, tested |
| 658 | A picture that loads swallows the answer to a tap | Pictures and sounds do not write into the session | Repaired, tested |
| 659 | An urgent result came out before the switch was on, and has no name | The watch gives it its first name within 5 minutes | Repaired, tested |
| 660 | A patient reads the likely cost as a promise | "Likely, not promised" stands on every one, with the most it can be and the day of the answer. What was shown is kept and nobody can change it | Built, tested. **A lawyer has to read the words** |
| 661 | The likely cost uses an old answer of the medical aid | An answer counts 7 days, and only for the membership that stands in the file now | Built, tested |
| 662 | A patient pays for something that the medical aid has to pay in full | The desk has to tick that it thought of this before it writes an own part. While the claim runs, nothing is asked for | Built, tested. **The program does not know which illnesses these are** |
| 663 | A patient pays the whole bill while the claim runs | The link, the message and the account all ask one place how much is due. Then it is nothing | Built, tested |
| 664 | A link from before asks for the old amount | The page looks at the moment it opens | Built, tested |
| 665 | A bill shows where a child from 12 years on has been | These bills never stand in the account of a parent | Built, tested. **A bill by phone message still goes to whoever pays, without a name and without what was done** |
| 666 | A bill tells what the illness is | The account shows the names of the services, never the code or its words | Built, tested. **The name of a service can say something too: the centre chooses it** |
| 667 | Somebody opens bills of another person by changing the address | Only the own link, opened with a code from the desk, and only bills of that file | Built, tested |
| 668 | A question about a bill is forgotten | It stands on top for the desk, the oldest first, and counts on the page of bills | Built, tested. **Nobody is called when it waits long** |
| 669 | Two people write an own part at the same moment | One after the other, and the database allows one for each bill | Built, tested |
| 670 | Turning the switch off asks patients for the whole bill again | The page of HQ says it before the tap | Built, tested. **Open links ask for all that is open then** |
| 671 | Somebody opens an emergency card without a reason | Only a crew with an open trip, with the number of the card and a reason. The patient gets a message and sees name and reason. Nobody can change that line | Built, tested |
| 672 | Somebody guesses the number of a card | 12 numbers, 5 wrong tries in 10 minutes for a person and 30 for a centre | Built, tested |
| 673 | A lost card is read by a stranger | The number opens nothing without a workplace here. The patient gives the card a new number, and the old one stops at once | Built, tested. **Words that are printed on paper can be read by whoever finds it: the patient chooses, and the page says so** |
| 674 | The card shows HIV or mental health without the patient wanting it | Nothing goes on it by itself. What stands in the passport is only offered, line by line. The page warns that the name of a medicine can say it too | Built, tested. **A lawyer and patients have to read the words** |
| 675 | A crew trusts an old or wrong card | "Nobody has checked these words", with name and birth date to compare. Nothing written does not mean that there is nothing | Built. **We do not remind the patient to look at it again** |
| 676 | Somebody opens a file in an emergency without a yes | It is not possible. **It stays closed until a health lawyer has confirmed the rule** | Closed on purpose |
| 677 | A parent learns where a child from 12 years on was treated | The parent sees that the card was opened, not where and why | Built, tested. **A lawyer has to say if even that is too much** |
| 678 | Taps get lost without internet | First kept on the phone, locked, then sent. Each counts once, with the time of the tap | Built, tested in the browser preview. **Not on a real phone in a car** |
| 679 | A lost phone shows patients | The file is locked with a key in the safe of the phone. What the server has goes when somebody signs out | Built. **Not tested on a real phone** |
| 680 | Somebody takes over, and a tap from before arrives later | It is taken, marked "Later", and stands on top of the page in yellow | Built, tested. **Nobody is called: a hospital outside does not hear of it** |
| 681 | Something new comes while somebody reads the handover | Then the yes is refused: read the new line first | Built, tested |
| 682 | Two people take over, or the crew itself | It works once, and only for somebody else | Built, tested |
| 683 | The code for the hospital is photographed | The first device that opens it wins, and says who it is. The crew can make a new code, then the old one stops | Built, tested. **Somebody can type a wrong name: the crew stands beside it** |
| 684 | The page for hospitals closes because many use it | The first limit counted everybody together, 10 in an hour. Now 120 a minute for each address | Repaired, tested |
| 685 | A trip lands in the file of somebody else | The number of the file and the birth date both have to fit, and it goes into one file only | Built, tested |
| 686 | The buttons are not what a crew needs | They are plain words, without a sorting system, a dose or a warning level | **Nobody who drives ambulances has read them** |
| 687 | Turning the switch off leaves a patient without a handover | An open trip can still be written and handed over. A patient can still delete the card | Built, tested |

## Answers of medical aids (sprint 15, part 3)
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 688 | An answer books money that never came | An answer only proposes. A person types what is in the account and ticks that it was seen | Built, tested |
| 689 | A patient is asked for the rest by itself | Nothing is set. Until somebody decides, the patient reads "you pay nothing before the centre tells you" | Built, tested |
| 690 | A tap on "send" twice, or two people at once, sends a claim twice | Each claim is locked and has to be "ready". The second tap finds nothing | Built, tested |
| 691 | A claim that is not right any more goes out in a group | Each one is checked again. What came up is named and stays here | Built, tested |
| 692 | The same answer is counted twice | Each answer has a number that can exist once. Only the newest sending of a claim is asked about | Built, tested |
| 693 | Somebody changes what the medical aid said | The program has no right to change it, only to add who has read it. The words are locked | Built, tested |
| 694 | We give a code a wrong meaning | Our title comes from the amounts. Codes and reasons stand there as they came | Built. **No real answer seen** |
| 695 | A last day is counted wrongly | We take the earlier reading everywhere | **A lawyer has not confirmed it** |
| 696 | The warning tells somebody on the way about a patient | Only a number of claims and a link stand in it | Built |
| 697 | A reason tells about an illness | It is stored locked, and only who works with claims sees it | Built, tested |
| 698 | Turning the switch off loses answers | They stay, and nothing is fetched. Payments stay on the bill | Built, tested |

## Other systems that read (sprint 15, part 4)
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 699 | A system reads patients who never agreed | A yes for each system and patient, looked up at each question. Without it the answer is the same as for somebody who does not exist | Built, tested |
| 700 | A key is stolen | Only its fingerprint is kept. It gives a short key for 5 minutes. A new key ends the old one and all short ones at once | Built, tested. **A signed key pair is safer and still missing** |
| 701 | A system asks for more than it may | Checked when it gets the short key and at each question. Parts of a question that we do not know are refused, not left out | Built, tested |
| 702 | HIV, the mind, abuse or birth goes out | Tests with rules of their own never. Lines with such words stay here. Medicines and notes need a tick of their own | Built, tested. **A list of words can miss something, and the name of a medicine can tell it** |
| 703 | An allergy is missing on the other side | No word holds an allergy back. "None" is not sent as an allergy, and a missing line never means "none" | Built, tested. **Only from prescriptions** |
| 704 | A child of 12 to 17 | Nothing goes out, also when somebody becomes 12 after the yes | Built, tested. **The right rule has to come from a lawyer** |
| 705 | Two systems put their lists together | Each gets other numbers for the same patient. **Name and birth date can still be compared** | Built, tested |
| 706 | Somebody changes the list of what was read | The program has no right to change or delete a line | Built, tested |
| 707 | HQ learns which patients or partners a centre has | HQ has numbers of one day, in a table without names | Built, tested |
| 708 | One centre opens the data of another | The address, the key and the short key belong to one centre, and the database separates | Built, tested |
| 709 | Too many questions make the centre slow | At most 600 a minute for each key, pages of 50, slow answers are counted | Built. **Not tested under load** |
| 710 | What was read is misused on the other side | Agreement, a last day, and a warning before the yes: what they have read stays with them | **We cannot prevent it** |
| 711 | Data leave South Africa | The owner has to confirm that they do not | Built. **Nobody checks it** |
| 712 | A yes of an account that lost the file | It stops as soon as the account does not see the file | Built, tested |
| 713 | Somebody closes the repair of his own mistake | Program and database want a second person | Built, tested |
| 714 | Numbers look better than they are | Never 100% with one late, tests without a time are named, few cases are called few | Built, tested |
| 715 | A method is changed between reading and approving | The approval counts only for the text that was open | Built, tested |
| 716 | Work goes on with an old method | Shown beside the test and to the manager. Nobody is stopped | Built. **A person has to act** |
| 717 | Somebody ticks "read" without reading | Name and time stand there, nothing more | **We cannot prevent it** |
| 718 | A bad file comes in as a method | Only PDF, at most 10 MB, stored locked, given only as a download | Built, tested. **No virus check** |
| 719 | The paper is taken for a certificate | It says that it is none, and no mark of SANAS or ISO stands on it | Built |
| 720 | A name of a patient gets into a repair | Codes of tubes only, and a note beside the field | Built. **Typed words are not checked** |
| 721 | A changed name or list of tests of a method counts without approval | Written down as a limit | **Open** |
| 722 | An employer learns the illness | No field for it. Known words are refused, and the doctor sees what the employer will read | Built, tested. **A list can miss a word** |
| 723 | An employer sees a paper before the yes | Program and list are read each time, also with the right number | Built, tested |
| 724 | A worker is pressed to say yes | "No paper" looks the same for every reason, and a no is not told | Built. **The employer can guess. Open for a lawyer** |
| 725 | Somebody unfit works on, because there is no yes | Nothing goes out by itself | **Open: a lawyer has to say when the employer must be told** |
| 726 | An employer sees people of another one, or of the centre | One employer in one centre, separated by the database | Built, tested |
| 727 | Access stays after the end | Person, employer and last day are read with every click | Built, tested |
| 728 | The paper of the wrong person | File number and birth date from the ID | Built, tested. **A person has to look** |
| 729 | A signed paper is changed | The database refuses it. A new one takes its place | Built, tested |
| 730 | An invoice tells who was checked | Only how many on each day | Built, tested. **With one person on a day the employer knows** |
| 731 | A printed paper is made up | Number and centre stand on it, to call | Built. **No code to check it online** |
| 732 | Messages go to people who never asked | Only day, time and place. The employer is asked to tell them first | Built. **We do not check it** |
| 733 | A wrong code is proposed and taken without looking | Words that fit and words that are missing stand beside it, nothing is taken before, the doctor confirms | Built, tested. **Doctors may still tap too quickly** |
| 734 | A code that pays more is pushed | The program does not read prices there. Order only by words | Built |
| 735 | A suspicion becomes an illness on the claim | Warning at "maybe", "suspected" and the like | Built, tested. **Only words that we know** |
| 736 | "No fever" is read as fever | What the note denies takes the line out | Built, tested. **Difficult sentences can be read wrongly** |
| 737 | Words of a closed note get into the learning | Of a closed note no word is kept. The rest is locked with the key of the centre | Built, tested |
| 738 | An example holds the note of a real patient | The doctor ticks that it is made up | Built. **Typed words are not checked** |
| 739 | One mistake is repeated by all doctors | Own choices are shown only to the same doctor. An example has a name and can be taken out | Built, tested |
| 740 | The numbers are used to press doctors | Names only for the owner, no ranking, few cases are no percentage | Built, tested. **What an owner does with it is not ours** |
| 741 | An old list says that a code is valid | Days are read from the list, and each choice of before is checked again | Built, tested. **The centre has to load new lists** |
| 742 | A medical aid gets more than it asked for | Only chosen kinds. The person who treated releases each one, and sees the question beside it | Built, tested. **A person can choose too much** |
| 743 | Health papers leave without the patient | No way out before a yes to exactly these papers. A new text needs a new yes | Built, tested |
| 744 | The link gets into wrong hands | It opens nothing without the code, and the code is told by phone. 5 wrong codes close it | Built, tested. **The desk can put both into one email** |
| 745 | The page shows other claims or files | Copies only, listed by number. The door is asked again with each click | Built, tested |
| 746 | Access stays open too long | A day at the end, half an hour for each opening, stop by desk, patient, switch or closed centre | Built, tested |
| 747 | Somebody looked, and nobody knows | A line for each opening, paper and wrong code. The database lets nobody change it | Built, tested |
| 748 | A reader takes photos or prints | The page says that it is secret, and whose name stands there | **Cannot be prevented** |
| 749 | A letter says something untrue | Sentences only with facts of this claim. Signed is what was read | Built, tested. **Own words are not checked for truth** |
| 750 | Something very private stands in a letter, a report or an answer | Known words are stopped. In a report the doctor can say that they are needed | Built, tested. **A list can miss a word** |
| 751 | Money is counted that never came | Two numbers: promised, and seen in the account | Built, tested |
| 752 | A patient says yes because of fear to pay | The page says that a no is allowed, and what can follow | Built. **Open for a lawyer: is this yes free?** |
| 753 | Without a yes the centre breaks a duty to the medical aid | Written down, nothing goes out by itself | **Open: a lawyer has to say what then** |
| 754 | Somebody plays an inspector | Card or certificate first, who checked is written down, and the page says to call the office with an own number | Built, tested. **Open: the program cannot see if a card is real** |
| 755 | An inspector sees more than needed | Chosen lists and days, files one by one, never all. A list that was not chosen does not exist | Built, tested |
| 756 | The name of a patient stands in a list or a note | Lists have none. In notes known names and long numbers are taken out, and a person reads it before | Built, tested. **A story can still tell who it is** |
| 757 | A centre hides something from the inspector | Notes with an extra lock are counted and shown as missing. Log lines cannot be changed | Built, tested |
| 758 | Link or code reach somebody else | Two ways, one hour, five tries, stop at once, a new link closes the old one | Built, tested |
| 759 | A centre thinks that closing the page stops the inspection | The page says no, and to ask a lawyer first | Built |
| 760 | The words or the last day of a finding are changed | Words stay for ever. Only the inspector moves an own day | Built, tested |
| 761 | A repair is only said, not done | Proof in words, and somebody else looks at it | Built, tested. **No photo yet** |
| 762 | The patient is never told | It stands in the account. Later only with a written reason | Built, tested. **Open for a lawyer: what may be told, and when** |
| 763 | An answer comes too late | Last day in working days on the page | Built. **Public holidays are not counted** |
| 764 | Very private words go out with a file | Known words need an extra tick | Built, tested. **A list can miss a word** |
| 765 | A stranger rings and says that he takes blood | Message with the name of who comes, and "ask for the card" | Built, tested. **Open: a message can be missed** |
| 766 | Somebody without a registration takes blood | Warning when no paper is written down | Built, tested. **It does not block, and the register is not asked** |
| 767 | The address of a patient is seen by the wrong people | Locked with the key of the centre. Only who plans, and who goes | Built, tested |
| 768 | A message tells the family about a test | No word about samples in it | Built, tested |
| 769 | A courier, or whoever finds the bag, learns names | Own code and label for the outside, without patient and test | Built, tested. **Open: a centre can put the wrong paper outside** |
| 770 | A bag gets too warm and nobody sees it | Asked at each hand, stays on top until a person decides | Built, tested. **Between two hands nobody knows** |
| 771 | Somebody types a nice number | Two names and a time, lines cannot be changed | Built. **No sensor proves it** |
| 772 | Wrong limits for temperature | The centre copies them from the handbook and ticks that it compared. The limits of that day stay with each line | Built, tested. **Open: a wrong copy** |
| 773 | A result of another person is typed | Name and birth date on the paper, number, day after the sample, second person | Built, tested. **Open: without a photo we cannot look again** |
| 774 | A result never comes back | Promised time, late, phone number. The task of the doctor since sprint 14 stays | Built, tested. **Without a promised time it is never called late** |
| 775 | A visit is called done and nothing was taken | Only with a tube that was read after the arrival | Built, tested |
| 776 | Codes are guessed on /carry | Ten signs, few tries in a minute, two weeks, half an hour open | Built, tested |
| 777 | A prescription goes on for ever because nobody looks | Yes is only a new signature, with what has changed on top of the form | Built, tested. **Open: a doctor can sign without looking** |
| 778 | The patient hides that something has changed | Has to choose yes or no, nothing is chosen before | Built, tested. **Open: a wrong answer** |
| 779 | A question waits and the patient has nothing left | Two working days, then red and first. The patient reads: call now | Built, tested. **Holidays are not counted** |
| 780 | A patient asks for the file of somebody else | Only through the own link, asked again at each step | Built, tested |
| 781 | Two pharmacies give the same pack | What is ready is held. Both wait at the same row | Built, tested |
| 782 | Medicine is given to the wrong person | Six numbers that only the patient has, or a person whom the patient named | Built, tested. **Open: a stolen phone, or a family that presses** |
| 783 | Somebody guesses the six numbers | Five tries, also when the page is opened again. Then only the ID at the counter | Built, tested |
| 784 | Somebody of the pharmacy or the centre reads the code | On no page of theirs, and hidden in the list of messages | Built, tested |
| 785 | Whoever brings it, or finds it, learns who is ill | Own code outside, page without patient and medicine | Built, tested. **Open: the address stands on the paper, and the page says a name when somebody else may take it** |
| 786 | The label is printed together with the name | Only the label is printed | Built, tested in four sizes |
| 787 | It is left at the door or with a neighbour | Not possible without the code. The page says: leave it with nobody | Built. **Cannot be prevented** |
| 788 | Medicine was too warm on the way | Extra tick for cold, and a reason to bring it back | Built, tested. **Nobody measures** |
| 789 | The doctor stops it while it is on the way | The page at the door refuses | Built, tested. **Open: the pharmacy is not told before** |
| 790 | A message tells the family about medicine | No word about medicine in it, but the name of the pharmacy | Built, tested. **Open: a pharmacy is a hint** |
| 791 | Too much Schedule 5 too early | The days of the doctor. Earlier only with a reason that the doctor sees | Built, tested. **Open: nobody is stopped who goes to two doctors** |
| 792 | A page with a code tells another site its address | No address is passed on, for all pages with a code | Repaired, tested |
| 793 | A patient, a name or a file is on a photo of a walk | Asked each time, drawn again without place and time, locked, and the lead can erase it | Built, tested. **Open: a person can tick without looking** |
| 794 | A photo is erased to hide something | Who and why stays for ever, with the point of the walk | Built, tested |
| 795 | A file that is no photo is sent | Opened and drawn again before anything is written | Built, tested |
| 796 | Somebody else in the team opens photos | Only who walks, who has the task, and who leads | Built, tested |
| 797 | A repair is only said to be done | A photo when it is asked for, and somebody else looks | Built, tested. **Open: an old photo** |
| 798 | Somebody judges the own repair or policy | Refused while a second person is there. Alone: allowed, and shown | Built, tested |
| 799 | A point that is not fine is forgotten | Stands under Without a person until there is a task or the next walk is fine | Built, tested. **Only the last 60 days** |
| 800 | People confirm a policy without reading | A tick, each version again | Built. **Cannot be prevented** |
| 801 | A colleague is shamed for not reading | Names only for who leads quality | Built, tested |
| 802 | A reminder tells what somebody has to read | No name of the policy in the message, at most one in three days | Built, tested |
| 803 | A policy is changed after it was approved | A version has a print, each change is a new version | Built, tested |
| 804 | Policies and methods of the laboratory are mixed | Each side opens only its own | Built, tested |
| 805 | The program judges a risk | A person chooses both numbers, the program multiplies | Built, tested. **Open: a wrong judgement** |
| 806 | Numbers look good because nobody walks | A list that waits counts as late | Built, tested |
| 807 | The folder is taken for a certificate | It says that it is none, and shows what is late | Built, tested |
| 808 | A lost phone shows a walk | Locked with a key in the safe of the phone, lists go at sign-out | Built, tested in a browser. **Open: a real phone** |
| 809 | A walk gets a false day | Without internet at most 14 days back, never ahead, and the folder says when it was sent | Built, tested. **Open: a clock that was changed by a day** |
| 810 | Text of a standard is pasted that belongs to somebody | The page says so. We deliver none | Built. **Open: we do not see it** |
| 811 | Photos fill the store, or are missing in a backup | At most 12 for a walk, made small | **Open: time to keep, and counting in the backup check** |
| 812 | A payment lands on the wrong bill | Sure only when number and medical aid fit and one more thing agrees, and nothing speaks against it. Else a person | Built, tested. **Real files not proven** |
| 813 | A list of a medical aid says money that never came | Nothing is written down before the bank shows it | Built, tested |
| 814 | The same list or line twice counts twice | A mark for each file and line, equal lines counted | Built, tested |
| 815 | Somebody lets money go for a friend, or hides money | Reason, second person, credit note, on the page for everybody who works with it. Alone: allowed and shown | Built, tested. **Alone nobody checks: the owner has to look** |
| 816 | A message tells others that somebody owes money | No amount, no word about debt, and a centre cannot change these texts | Built, tested. **Wording: lawyer** |
| 817 | A plan becomes a credit by law | No interest, no fee, and no field for them | Built. **Lawyer** |
| 818 | A patient agrees to a plan without understanding it | All days and amounts before the yes, no is as easy, nothing extra | Built. **Effect on the 3 years: lawyer** |
| 819 | Names and member numbers in lists of medical aids | The file is not kept, names and numbers are locked | Built, tested. **Time to keep the lines open** |
| 820 | A person chooses the wrong columns, and it is kept | Examples stand next to each name, sure needs more than one thing that fits | Built. **Changing a kept choice: later** |
| 821 | The percent looks good and is not | Open claims and lines of the bank count too. Payments that are not at the bank do not count, and stand apart | Built, tested |
| 822 | One line of the bank for two payments | Not split. It stays in the list of money nobody knows | **Open** |
| 823 | A payment is taken back after the day was closed | The day opens again by itself | Built, tested |
| 824 | A rule of South Africa is used in another country | Rules in one file, functions with own rules stay closed, each page opened in a made-up country | Built, tested. **Consent, ages and time to keep files: open** |
| 825 | Somebody writes a made-up rule for a real country | A new country begins empty. Who has checked it, when and from where has to be written | Built. **Whether the person is real: HQ** |
| 826 | An old check covers a new answer | The check belongs to the exact words. After a change it does not count | Built, tested |
| 827 | A centre opens in the made-up country on the live system | Refused, and the country is not on the list there | Built, tested |
| 828 | Data of one country lies in another | One cell, one country. The place stands on the page | Built. **The place is typed by a person: look at the contract of the hosting** |
| 829 | Patients see the wrong emergency number | From the country, on all pages and apps | Built, tested. **Each number called once: a doctor** |
| 830 | An app shows the money of another country before the first answer | The server says the country with each answer | Built. **Before that it is South Africa** |
| 831 | A person has files in two countries | No people in a second real cell before one central list exists | **Open since sprint 13** |
| 832 | Amounts without cents do not add up | Rounded where a percent is taken, parts are whole and add up | Built, tested |
| 833 | A free day is missing or wrong, and a deadline moves | Tested against the list of the government for 2026 and 2027 | Built, tested. **Days that are given once: by hand** |
| 834 | A result of one patient lands with another | Only the whole number of the tube counts. Unknown, old or not received: to a person | Built, tested. **Wrong label on the tube: compare the name** |
| 835 | The machine releases a result by itself | It only proposes. One person confirms, another one releases | Built, tested |
| 836 | A wrong unit makes a wrong value | The unit has to be the one that a person compared. Nothing is converted | Built, tested. **A person can compare badly: side by side with the screen** |
| 837 | A code is set to the wrong test | A person chooses, has to say that it was compared, never two codes for one value | Built, tested. **The day side by side is the real protection** |
| 838 | A comma means a thousand and becomes a point | Any comma goes to a person | Built, tested |
| 839 | A control outside is passed over by measuring again | The one outside stays until somebody looked, results wait, a newer one waits too | Built, tested. **Put away with a reason is possible, and stands in the activity** |
| 840 | A message gets lost on the way | On the disc before the machine hears yes, away only when the server has it | Built, tested. **A broken disc in the laboratory: measure again** |
| 841 | A message arrives twice and becomes two results | Kept once by its fingerprint. A new one for the same tube goes to a person | Built, tested |
| 842 | The machine writes over a typed result | Never. Both values stand side by side | Built, tested |
| 843 | Somebody steals the key and sends false values | One key for each machine, ended at once, only putting in. A person still confirms | Built, tested. **The key lies on a computer in the laboratory: lock the room** |
| 844 | Somebody in the network of the laboratory pretends to be the machine | A person compares with the screen | **Open: the network of machines has to be separate** |
| 845 | Somebody gets into the laboratory through our program | It opens nothing to the internet, only calls https, follows no other address | Built, tested. **It listens inside the laboratory: firewall** |
| 846 | Names of patients stand in a message of a machine | Locked with the key of the centre, shown only to the laboratory, never in the log | Built, tested. **How long to keep messages: open** |
| 847 | A machine is silent and nobody sees it | Sign of life each 5 minutes, the page says since when | Built, tested. **No message to a phone** |
| 848 | Rubbish or a huge message stops the server | At most 1 MB, a limit per minute, reading never breaks | Built, tested |
| 849 | People tick without looking | The reason stands above the tick, whoever confirmed is written down, a second person releases | Built. **Look at how often after the pilot** |
| 850 | The program is an unlicensed medical device | Nobody connects a real machine before the answer | **Open: ask the office for medical devices** |
| 851 | The program in the laboratory gets old | The meaning is read on the server, the program does little | **Open: no update by itself** |
| 852 | A patient reads a wrong medical text of ours | Drafts never on the live system. A doctor signs exactly these words, one change ends it | Built, tested. **No real doctor has signed one** |
| 853 | Somebody who is no doctor signs | HQ looks up the number and says so, link and code go two ways | Built, tested. **HQ can be careless: a second person should look** |
| 854 | A yes from a test system counts for real patients | Each yes knows where it was given, and does not count on the live one | Built, tested |
| 855 | Somebody guesses the link or the code of a reader | 40 signs and a code, five tries, 21 days, closed at once. Only texts are behind it | Built, tested |
| 856 | The text stands under the wrong test | The name is only a proposal, a doctor of the centre says yes | Built, tested. **People tap fast: look at it in the pilot** |
| 857 | A translation says something else | Two different native speakers, only for the words of now | Built, tested. **Nobody has read one** |
| 858 | "I did not understand" tells something about a person | No name, no centre, no free words. A locked mark stops a second tap | Built, tested. **A lawyer looks at the mark** |
| 859 | A signed text gets old | Nothing reminds HQ | **Open: look again every three years** |
| 860 | A patient takes the text for the word of the doctor | The words of the doctor stand on top, and the page says that these are the same for everybody | Built. **Ask five patients** |
| 861 | A set orders a test that this patient does not need | A set only picks. Each test stands there with its name, the reason and "ordered already" are asked | Built, tested. **People tap fast: look at the sets in the pilot** |
| 862 | An HIV test is ordered without a talk, because it is in a set | It cannot be in one, also when it gets its rules later | Built, tested |
| 863 | A second order gets lost | A new mark for each order, and the server refuses other tests with an old mark | **It was so since sprint 10. Repaired, tested** |
| 864 | Results of an absent doctor lie there | Stand-in, else the next one, and after 3 days all doctors | Built, tested. **New ones that can wait are not in the care app** |
| 865 | Both think that the other one reads | The name stands in the list, each result has one reader | Built. **The page says: ask your colleague first** |
| 866 | Somebody stands in only to see results | Only who may read results anyway, only on those days, each look is written down | Built, tested |
| 867 | Somebody taps "I have read it" without looking | One by one, the value has to be opened first, no button for all | Built, tested. **Fast tapping is possible: look at the times after the pilot** |
| 868 | The menu counts a result twice, or not at all | One count under Results. The care app counts as before | Built, tested |
| 869 | A real patient is in a training film | Taken by a program from a made-up centre only | Built. **Look at each picture before it goes out** |

## Claims approval (sprint 18, part 3)
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 870 | A claim of a real patient goes through a switch that never approved us | Closed without a certificate, asked again at each step, also for claims that wait | Built, tested |
| 871 | Somebody writes down a certificate that does not exist | Super admin only, with person, number and day, the newest trial has to be complete, and the name of who typed it stays. **A lie by a super admin is still possible: two people should look at the paper** | Built, tested |
| 872 | A good trial of an old program is used for a new one | Each trial has the version of the program. **The program does not end a certificate after an update. HQ has to run the trial after each update that touches claims** | Open |
| 873 | A medical aid is open by mistake because its name looks like another one | Whole name, not a part of it | Built, tested |
| 874 | Both systems send the same claim, and it is paid twice | The page says: compare. **It cannot stop the old system from sending. Agree on one sender before the trial** | Open, needs a rule |
| 875 | People copy our answer instead of looking | Ours is shown only after theirs is typed | Built, tested |
| 876 | A difference is explained away | Each reason has a name and a time and cannot be changed. "Ours is wrong" needs words | Built, tested. **Read them each week during the trial** |
| 877 | Real patients in a trial or on its paper | The people of a trial are fixed in the program, and nobody can type one | Built, tested |
| 878 | A cancelled bill is still paid | It stands on top of the page until it is taken back, and asking twice counts once | Built, tested with the test switch only |
| 879 | One cent is lost on the way and nobody sees it | Whole cents only, two ways to count, random test | Built, tested |

## Load test and cost (sprint 18, part 4)
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 880 | One large centre makes the pages slow for all others | Every page was opened with a centre of 30 000 patients. The slowest took 0.3 s | Built, tested on a small machine |
| 881 | A person sees numbers in the menu that belong to somebody else | Kept for each person, centre, roles, package and functions apart | Built, tested |
| 882 | The menu says that nothing waits, and a result cannot wait | Anything written in the centre throws the numbers away at once. The doctor is called by message as before, not by the menu | Built, tested |
| 883 | A number of the menu from another centre comes up to a minute late | Accepted: the page itself is fresh | Known |
| 884 | HQ sees how big one centre is | Sums by package, hidden under 5 centres | Built, tested |
| 885 | The load test runs against a real system | `load:fill` needs a database that ends in `_load`, `tools/load.mjs` only this machine | Built |
| 886 | A cell gets full and nobody has prepared the next one | Room and cost says it 12 weeks before. The person on call gets a message at the same time, or at 80 percent | Built, tested |
| 887 | Somebody types a wrong price and packages get a wrong price | Each number has a name, a day and where it comes from, and the old one stays. It changes no package | Built, tested |
| 888 | A new function brings a slow question back | The test of 12D counts questions on every page. **It cannot see a plan that is bad only with many rows. Run the load test before each big release** | Open, a habit |

## Laboratory pilot (sprint 18, part 5)
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 889 | A result that nobody has compared reaches a doctor or a patient | Ours cannot release it before quality has signed, also when HQ switches the page off | Built, tested |
| 890 | A value that cannot wait stands only in ours, and nobody calls | It says so at once to the person who typed, and stands on top. **Our program calls nobody then: the old system leads** | Built, tested. **Tell the team before the first day** |
| 891 | The old system gave a wrong result, and we only write that down | The reason counts only after a tick that the doctor knows. **A tick is not a call** | Built, tested |
| 892 | Two tubes are taken for one | Number of the tube and test, never a name. A code that is no tube number is refused | Built, tested |
| 893 | An old name is matched with the wrong test, once and for all | The person sees an example beside it. A wrong one makes many differences at once. **It cannot be changed on the page yet: stop and begin again** | Open |
| 894 | People widen what may differ until all is green | Each limit has a source, a name and a time, and stays on the paper. Who changed it after the start cannot sign | Built, tested |
| 895 | A small difference hides that one says high and the other does not | The flags are compared too, and this stands on top although it is allowed | Built, tested |
| 896 | A test is changed after the signature | The signature is gone by itself. After the old system is off, results go on and quality signs again. **Until then a changed test is in use** | Built, tested. **Look at it the same day** |
| 897 | The old system is switched off, and its results are lost | A person ticks that old results are kept. **We do not check it** | Open, needs a rule |
| 898 | The page or its file shows a patient | Tube numbers only. The file is not kept, a column with names is not read | Built, tested |
| 899 | A doctor waits for a result here that comes from the old system | It stands under Tests, under Results, and in the care app | Built, tested |

## Results for everyone (sprint 19, part 1)
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 900 | Results go to more centres while patients wait too long | Five numbers are looked at before each step, and it pauses by itself | Built, tested |
| 901 | A function goes away, and with it a result that somebody waits for | A bad number of results only pauses. **Errors of pages still take a new function back, as before** | Built, tested |
| 902 | HQ writes a very high limit, and everything is good | Name, source and day stand beside it, and old ones stay. **Nobody checks if it is a wise one** | Open, a second person should look |
| 903 | HQ finds out how one centre or one patient fares | Sums only, hidden under 5 centres or 10 cases. The answer good or too much stays, so with one centre HQ can guess a little | Built, tested |
| 904 | The count at night fails, and old numbers look good | Older than two days stops the next step. Since part 3 the person on call gets a message after 30 hours | Built, tested |
| 905 | Wrong words stay, because new ones wait for a doctor | HQ has to say if the old ones are wrong. Then they are gone at once | Built, tested |
| 906 | "Better" is only luck | From 100 people on each side, and only when chance is unlikely | Built, tested |
| 907 | A value stands in the list on a phone that others see | Only after a tap, and the look is written down | Built, tested |

## Short lessons, answers and champions (sprint 19, part 2)
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 908 | The lessons become a control of people | Done or not. No wrong answers, no time, no number of tries, not even in the database. The day is there only for the person | Built, tested |
| 909 | HQ sees who has not learned | HQ gets one word for each centre. **In a centre with one person that word is about this person** | Built, tested. Known |
| 910 | Somebody is made champion without wanting it | Only the own yes counts, and nobody can give it for somebody else | Built, tested |
| 911 | HQ keeps the name of somebody who stopped or left | It goes at once with "I stop", with a new champion, and when the access ends | Built, tested |
| 912 | A search holds the name of a patient, and HQ reads it | Sent only with a tap, letters only, kept scrambled, readable only when 5 people in 3 centres miss the same. **A very common name could pass that** | Built, tested |
| 913 | Somebody guesses the scrambled words with a list of names | They are scrambled with the key of the system. Who has the key and the database could still try. Gone after 90 days | Known |
| 914 | An answer names a button that has a new name | A test fails | Built, tested |
| 915 | A lesson teaches something that has changed | The version of the step goes up by hand. **Nothing reminds us** | Open, a habit |
| 916 | Somebody passes the lesson and still does it wrong | The page says that it is no medical training. The safety checks of the pages stay the same for everybody | Known |
| 917 | News for champions holds something about a patient | Only people of HQ who open centres write it, and HQ has no patients. **Nothing checks the words** | Known |

## Claims live (sprint 19, part 3)
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 918 | A centre sends real claims before anybody has talked to it | Nothing new goes to a real switch without a yes of HQ, for each centre. Certificate and medical aid alone are not enough | Built, tested |
| 919 | HQ opens a centre where something important is missing | It is looked at again in the same moment. Seven things cannot be left out, two only with a reason | Built, tested |
| 920 | A stop by HQ leaves claims on the way without an answer | A stop is only for new ones. Questions what became of a claim, and answers, go on | Built, tested |
| 921 | "Paid at the first try" looks better than it is | A part, a question, a no and silence are not paid. A claim repaired later stays not paid at the first try. Percent are rounded down | Built, tested |
| 922 | An own check warns so often that nobody reads it | It shows how often it would have warned for nothing. One for every claim is not possible. At most 20. **A bad one can still be turned on** | Built, tested |
| 923 | A check is used to choose a code that pays more | It knows no code and no illness, only how many codes. It changes nothing | Built, tested |
| 924 | The name of a patient stands in an own check or in the reason of a medical aid | Both are locked, and only the centre reads them. **The page asks not to write a name, and nothing checks it** | Known |
| 925 | A medical aid's name typed by a centre brings something private to HQ | Only names that HQ wrote itself. All others are "Other medical aids" | Built, tested |
| 926 | HQ writes a very high limit, and everything is good | Name, source and day stand beside it. Nobody checks if it is a wise one, as in 902 | Open |
| 927 | The count of last night broke and nobody sees it | On call gets a message after 30 hours, for results and for claims. **Not for the count of lessons** | Built, tested |

## More cells (sprint 19, part 4)
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 928 | Keys of a new cell are seen by somebody | Made on that server, in one file for its owner only. Taken out of every message. The database gets a lock, not the password | Built, tested |
| 929 | A new cell gets a new key for phone numbers, and people are not found | It stops without the key from the safe, and never makes one up. Cells also compare a mark of it each minute | Built, tested |
| 930 | The setup runs on a server that belongs to another cell | It stops when the name in the file is another one | Built, tested |
| 931 | Something of one cell comes into another | The last step counts every table. Tried with each change. **When both use one database machine, its administrator can still reach both** | Built, tested. Known |
| 932 | A try-out destroys something real | It never runs on the live system, and only removes a database whose name begins with `bwm_try_` | Built, tested |
| 933 | The key of a new cell is lost, and no backup can be read | A step of two people: `APP_KEY` into the safe, before the restore. **The program cannot see if they did it** | Open, a habit |
| 934 | A real centre goes into a second cell before there is one list of people | It stands beside every advice and on the setup page. **A super admin could still do it** | Known |
| 935 | A bill is typed in twice, wrong or not at all | One bill for each form, wrong ones are taken back. As counted warns also without a bill. **Nothing notices a missing one** | Built, tested. Open |
| 936 | Somebody reads what the hosting costs who may not | Messages have percent only. Amounts are for super admin and finance | Built, tested |
| 937 | A cell is turned off because it costs too much | The program never does that | By design |
| 938 | A cost message stays open for weeks and nobody reads the others | Once taken it calls nobody again. **It stays on the page until the month is over or the limit is changed** | Known |

## Wards, beds and stays (sprint 19, part 5)
| Nr | What can go wrong | What we do | State |
|---|---|---|---|
| 939 | Two people get the same bed in the same second | One after the other in each hospital, and the database refuses it by itself | Built, tested |
| 940 | A visitor reads on the screen who lies where | No names without a tap, and the server does not send them before. They hide after 2 minutes. **Whoever taps can still leave the screen open for that time** | Built, tested. Known |
| 941 | A cleaner learns who lies in a bed, or why | Gets only the state of the bed, also with the address of the names | Built, tested |
| 942 | Paperwork keeps a sick person from a bed | A visit with an open step does not stop it | Built, tested |
| 943 | A dirty bed is given | Only a bed that somebody called clean can be given. **Whether it is clean nobody can see from here** | Built, tested |
| 944 | Somebody is sent home without the word of a doctor | The page says it, and asks why. It does not stop it | Built, tested. The hospital decides |
| 945 | The board says something else than the ward | Every step has a name and a time. **When people do not write moves down, it is wrong.** A look around the ward each shift stays necessary | Known |
| 946 | The program is off and nobody knows who lies where | A list of each ward for paper, printed before and kept on the computer of the ward | Built, tested. **Open: not tried in a real failure** |
| 947 | Somebody works two shifts without rest | The planner reads how many hours lie between. It is not stopped | Built, tested. To ask |
| 948 | Messages go on to the family of somebody who has died in a stay | Every message is refused in one place once it is written that somebody has died. See 1301 | Built, tested |
| 949 | A wrong stay is written, for example for somebody else | "Was never here, a mistake" ends it. The line stays, and the bed was taken in between | Built, tested |
| 950 | Somebody taps yes at home, and it is taken for consent to an operation | Both sides read that it is not. Consent for an operation is not built here | Built. A hospital can still write a wrong paper: to teach |
| 951 | A paper changes after somebody said yes | New words are a new paper and are asked again. The old answer stays with the old words | Built, tested |
| 952 | An answer is changed later by staff or by the program | The database lets nobody change or delete a line | Built, tested |
| 953 | Another person reads or answers for the patient | Only the own account with a code from the desk, and a parent for a young child | Built, tested |
| 954 | The desk reads medicines or the reason for the stay | Hidden for everybody who does not treat, and each look is written down | Built, tested |
| 955 | A message shows that somebody goes to hospital for an illness | Fixed texts without reason, ward or doctor | Built, tested |
| 956 | An estimate is taken for a price | Called an estimate on each page, with what is not in it. Old ones stay | Built, tested. The words need a lawyer |
| 957 | Old or wrong medicines from the patient are trusted | They stand as words of the patient, with "ask again", and do not go into the medicine list | Built |
| 958 | Somebody without a phone or app is not prepared | The list shows "not in the app" and why no message went out | Built, tested. Typing at the desk comes in part 2 |
| 959 | A band is made for the wrong person | Two of three have to fit. The birth date is typed as it was said, and compared. The database refuses a band without a check | Built, tested |
| 960 | Staff read the name aloud, and a confused person nods | The page says how to ask, and does not show the birth date | Built. To teach |
| 961 | Two bands of one person work, or an old one stays on | A new one ends the old one. Scanning an old one warns and is written down | Built, tested |
| 962 | A band shows an illness | Only name, birth date, file, hospital, and numbers by chance. A test fixes the list | Built, tested |
| 963 | Somebody whom nobody knows is mixed up with another one | An own band "NOT KNOWN YET", with how to recognise the person | Built, tested |
| 964 | Emergency care waits for a deposit or a permission | Nothing blocks a bed. The page says so where the money stands | Built, tested. The rest is teaching |
| 965 | Deposits disappear, or come in by card and leave as cash | Lines cannot be changed. Back only the way it came, and never more. Cash lies in the drawer of a person and is counted | Built, tested |
| 966 | A deposit pays the bill of somebody else, or twice | Only bills of the same person, one after the other, and a tap twice counts once | Built, tested |
| 967 | A ring is lost, or goes to the wrong person | Two people at each step, once only, and the list shows who left without it | Built, tested. The second name is not confirmed in an own account |
| 968 | Staff write a yes that nobody said | Who said it and who wrote it stand beside each other | Built, tested |
| 969 | The desk writes medicines without knowing them | Only people who treat can write them. Until then the form stays open | Built, tested |
| 970 | One person changes prices for a friend, or by mistake | A list counts only after a second person said yes. Whoever changed a price cannot be this person. The database refuses it too | Built, tested |
| 971 | A price is changed after a patient was told | Agreed lists cannot change, and an estimate keeps its own prices | Built, tested |
| 972 | The list of another medical aid is used without anybody seeing it | The program takes only a list that fits, and else none | Built, tested. A person can still choose another one, and has to say so |
| 973 | A price is missing, and the patient is told too little | No sum with a hole in it | Built, tested |
| 974 | A file with prices is read wrongly | All lines or none, with the number of each wrong line. Then a second person looks | Built, tested |
| 975 | The patient takes an estimate of the medical aid's part for sure | The program guesses nothing. A person writes from and to, and the page says that the medical aid decides | Built. The words need a lawyer |
| 976 | The rule for deposits stops a sick person | It only proposes an amount on the page of a person who decides | Built, tested |
| 977 | Prices of a contract are seen by people who do not need them | Only people who work with prices and estimates. Patients see only their own estimate | Built, tested |
| 978 | Somebody who works on a ward reads patients of other wards out of curiosity | Own rule of the hospital by ward and shift, before file, story, stay, admission and planned day. The door says no name | Built, tested. Off until the hospital turns it on |
| 979 | The rule locks somebody out in an emergency | "I need it now" opens at once with a reason. Nobody has to say yes | Built, tested |
| 980 | "I need it now" becomes a habit | Another person looks at each one. The page shows who opens most | Built, tested. A person has to look |
| 981 | Somebody approves the own opening, or takes a reason back | Another person has to look, the database says so. Openings cannot be changed | Built, tested |
| 982 | The plan of the shifts is wrong, and a whole ward stands before closed doors | The page names people without a shift before the rule counts. At least one role sees all. The rule can be turned off at once | Built, tested |
| 983 | After the closed door somebody is sent to a wrong address | The way back is kept on our side, and only inside the centre | Built, tested |
| 984 | A foreign centre is opened in the cell of a group | The cell refuses, also with a yes. It can be promised only while it is empty | Built, tested |
| 985 | A band is printed in the wrong size, and the scanner does not read it | Page with the exact size, test band, and the state "nobody has scanned it yet" after each change | Built, tested on the screen. No printer was used |
| 986 | The test band is taken for a patient | It says TEST, and its number begins with 0, which no real band has | Built, tested |
| 987 | The board looks alive but is old, and somebody sends a patient to a taken bed | It says when it was fresh, and warns in red without internet. The bed is checked again when it is given | Built, tested |
| 988 | Somebody takes the order of the beds for a medical advice | The page says that a person decides. The words come from the hospital, and every free bed can be given | Built. A nursing lead has to read it |
| 989 | A held bed stops an emergency | It is never locked. A reason is enough | Built, tested |
| 990 | A held bed is given away unseen | The page and the program ask for a reason, also when the page was old | Built, tested |
| 991 | A cleaner learns who lay in a bed, or why | No name and no reason on the page. The field for words says: nothing about a patient | Built, tested. People can still type it |
| 992 | A bed counts as clean, and is not | A name and a time stand there. The hospital decides who says it | Built. Infection control has to agree |
| 993 | The minutes are used to press people who clean | Only the middle of a day is shown, no list by person | Built |
| 994 | News goes to somebody whom the patient does not want | No yes, no message. A tap in the own app or a signed paper with its place; the database refuses a yes without a ground | Built; lawyer to check |
| 995 | The outside page tells that somebody is a patient | One and the same page for a wrong link, no yes, a closed code and a stay that is over | Built and tested |
| 996 | Somebody reads the SMS on a locked screen | The text says only that there is news; no name of the patient, no ward, no code | Built and tested |
| 997 | The code is guessed | Six numbers, five tries for each person, then closed; a limit for each address too | Built and tested |
| 998 | A yes is taken back, but the page is still open | Each look checks the yes again; an old link and code never work again | Built and tested |
| 999 | A family learns of a death from a message | Nothing can be sent after the end of a stay, the page closes, and the form says: call or talk | Built; hospital to train it |
| 1000 | The ward writes an illness into its own words | A tick for a second look, a list of who wrote what, and the patient reads it all | Partly: a program cannot see it |
| 1001 | The ward writes down a yes that nobody gave | Who wrote it and where the paper lies stay for ever; the patient sees the person in the app and can stop it | Built; an audit has to look at papers |
| 1002 | The times for visits are wrong and a family stands at a closed door | The hospital writes them, with days that are different two weeks ahead | Hospital |
| 1003 | A ward calls, and nobody answers | Time of the hospital, red on the page, the next person with a phone number and one message | Built, tested. The hospital has to write its times |
| 1004 | People use the page instead of the emergency call | Every page with calls says that it is not the emergency call | Built. The hospital has to train it |
| 1005 | The message to the doctor is lost or late | The call stands on the page and in the app until somebody answers, and the menu counts it | Built, tested. In a hurry: phone |
| 1006 | A set of orders is ticked without reading | Nothing is ticked before, no button for all lines, the name of the doctor on each order | Built, tested |
| 1007 | One person writes a wrong set and uses it | Another doctor has to sign. The database refuses the own signature | Built, tested |
| 1008 | A signed set is changed unseen | The database refuses it. A change is a new version with a new signature | Built, tested |
| 1009 | A medicine is ordered as a task, without the checks of a prescription | Words with a dose are refused, and the page says so | Partly: a name without a dose gets through |
| 1010 | Ward staff open people who are no patients of a ward | Only with a stay, or 30 days after it, and the rule by ward stands in front | Built, tested |
| 1011 | The time to an answer is used to press doctors | Only the middle of all, no list by person | Built |
| 1012 | A patient is sent home because the medical aid says no | No answer changes the stay or the bed. The page says that doctors decide, and asks for a next step | Built, tested. People still decide |
| 1013 | Days run out and nobody asks | First on the list, in the menu and in the chart, one day before | Built, tested. No message to a phone yet |
| 1014 | A no to more days hides the yes from before | The earlier days still count | Built, tested |
| 1015 | More about health goes to a medical aid than it needs | Only what a person ticks, nothing ticked before, health stands apart, the patient has to know it. The program sends nothing | Built, tested |
| 1016 | A summary is changed after it was given | The database refuses it. Who made it stands on it | Built, tested |
| 1017 | A patient trusts a wrong sum | Only signed prices, no sum when a price is missing, never more to pay than the whole, called an estimate everywhere | Built, tested. The hospital has to check its lists |
| 1018 | The program guesses what a medical aid pays | It does not. A person writes from and to | Built, tested |
| 1019 | Somebody of the family reads the costs | Only the account of the patient, or of the parent of a young child | Built, tested |
| 1020 | People who only count costs read about health | They get no summaries, no number of the member and nothing about health | Built, tested |
| 1021 | The network is gone and nobody knows who lies where | A list to print, a locked list on a computer of the ward, a card with numbers | Built, tested. Printer and power are for the hospital |
| 1022 | Somebody reads the kept list on a computer | Locked with the own code of the person, no reason of the stay, gone after 12 hours or when signing out | Built, tested. A lawyer has to say if it may lie there |
| 1023 | An old list is taken for a new one | Time of the list on each page, and its age when it comes from the computer | Built, tested |
| 1024 | A list says nothing about allergies and people think there are none | It says "nobody wrote anything down. Ask the patient", and names the source of what is known | Built, tested |
| 1025 | A paper with names lies around | The paper names who printed it and asks who keeps it; each print stands in the log | Built, tested. The hospital has to collect them |
| 1026 | Lines from paper look like live ones, or have a wrong time | Marked as from paper, both times and names, the time starts empty, only times inside the failure | Built, tested |
| 1027 | A paper is forgotten | The number of missing patients stands in the menu until each one has an answer | Built, tested |
| 1028 | A mistake in typing | Another person compares, a wrong line stays readable | Built, tested. The second person can overlook it |
| 1029 | A medicine is given twice, because it stands on paper only | Words with a dose are refused in tasks. Medicines have an own round with two scans | Built, tested. Paper beside it stays a danger |
| 1030 | Nobody has practised it | Practice with day, people and what went wrong, and the next day by the rule of the hospital | Built, tested. Nobody is forced |
| 1031 | A patient gets worse and nobody notices | Hours for each measurement, late ones on top and in the menu, the score of the hospital | Built, tested. Somebody has to look at the list. No message on the phone yet |
| 1032 | Somebody notices and calls nobody | One tap from the score to the call, filled in. The page shows until then that nobody called | Built, tested. If it helps is not proven |
| 1033 | A wrong limit in the score | None from us. Written by one person, signed by another, a doctor. Never changed after that | Built, tested. The hospital answers for the numbers |
| 1034 | A sum with a hole looks better than the patient is | No score, what is missing is named, the task stays, an older sum says so | Built, tested |
| 1035 | A score for adults is used for a child or in pregnancy | Ages and pregnancy stand in the rule, a question before the first score, else silence with the reason | Built, tested |
| 1036 | "Score 0" and nobody looks any more | Each page says that it never replaces looking, and shows the emergency words | Built. Training of the hospital is needed |
| 1037 | A patient falls between two shifts | The first name stays until the other one takes over. Who has nobody stands on top | Built, tested |
| 1038 | A task disappears because nobody had time | A reason and a new hour, nobody can change them | Built, tested |
| 1039 | A wrong key makes a false score | Corrected with a reason, the old line stays crossed out, the score is counted again | Built, tested |
| 1040 | A medicine is planned as a task | Words with a dose are refused | Built, tested. The medicine round is the place for it |
| 1041 | A patient uses the phone in place of the bell | Every page says that it is not the bell. For pain and "I feel worse" that stands first | Built, tested. Every ward has to say it too |
| 1042 | A wish stands there and nobody looks | Pain on top, a number in the menu, everybody's when no nurse is there, the usual time until somebody comes | Built, tested. No sound and no message yet |
| 1043 | A patient reads something before a doctor has said it | Tasks never appear by themselves. A person writes each line and ticks that the patient knows about it | Built, tested. The person can be wrong |
| 1044 | A patient eats something with an allergy | The words of the allergy beside each tray, the same word stops the phone and warns the kitchen | Built, tested. It compares words, not food. A person has to look |
| 1045 | No allergy is written, and people think there is none | "Nobody wrote anything down", for patient, ward and kitchen | Built, tested |
| 1046 | Somebody eats before an operation | "Nothing by mouth" stops phone and kitchen at once, also water, and ends only by a person | Built, tested. A tray on its way needs a call |
| 1047 | A tray goes to the wrong person | Bed, name and birth date on each line | Built. The person with the tray has to ask for the name |
| 1048 | The kitchen cooks from an old list | Time of the list, loud words when nothing new comes in, late changes are marked | Built, tested. A paper list gets old |
| 1049 | People in the kitchen read about health | Only allergies, kind of food and words of the ward. Not why somebody is here | Built, tested. A lawyer has to say if names and allergies may stand there |
| 1050 | Somebody else asks or reads for the patient | Only with the code from the desk, for oneself or a young child, and only while the stay goes on | Built, tested |
| 1051 | Somebody takes the list of the program for a signed prescription | Each line says how it was signed. "Paper" says: look at the paper. A test service says: practice only. The print has a line for the pen | Built, tested. A lawyer has to say what counts for a stay |
| 1052 | Signed text is changed afterwards | Exactly this text is signed and kept, we check the signature each time, the database does not let us change a line | Built, tested |
| 1053 | The medicine of one person is written for another | Name, birth date, file and bed stand beside the button, and a tick is needed before each signature. A changed line takes the tick away | Built, tested. The program cannot know who was meant |
| 1054 | A medicine that somebody is allergic to | The same word is found, also when the doctor took it out of the form, a reason is needed, and it stands first for the pharmacist | Built, tested. **Only words: a medicine of the same family with another name is not found, without a licensed service** |
| 1055 | Points lull people: "no points, so it is fine" | Beside each number stand its reasons. The page says that points only help with the order. Whoever has no points stays on the list | Built, tested |
| 1056 | Points or doses that look as if they came from us | None is delivered. The hospital writes them, with a source, and another person signs. A proposed dose needs a source and a name | Built, tested |
| 1057 | A proposed dose slips into the prescription | It is never filled in. The doctor types and signs, or says no with a reason | Built, tested |
| 1058 | Two doctors sign at the same moment, the warnings were about an old list | The second one is stopped and has to look again | Built, tested |
| 1059 | Whoever signed looks at the own medicine | Refused. Another person has to look | Built, tested |
| 1060 | An empty list from home is taken for "takes nothing" | Somebody has to tick that they asked, and write whom | Built, tested |
| 1061 | The same words are put side by side, but it is not the same medicine | It is only a proposal. Each line needs an answer with the name of a doctor | Built, tested. People can still tap too fast |
| 1062 | The patient reads an old list at home or on the ward | The phone says loudly when the ward has changed something since, and the list can be taken back | Built, tested. A printed one gets old |
| 1063 | A line is missing on the list of the patient | It can only be released with every line of the two lists, and with nothing changed in between | Built, tested |
| 1064 | The family or a stranger reads the medicines | Only with the code from the desk, for oneself or a young child | Built, tested |
| 1065 | Nurses give medicines from this page although giving is not written here | The pages and the print say so. Giving comes in part 5 | Built. The hospital has to keep its own paper until then |
| 1066 | A medicine or thing disappears between shelf and ward | Two people, and the number is typed after counting. What is missing stays in sight until somebody writes what came out | Built, tested |
| 1067 | Somebody takes a controlled medicine and writes nothing down | Locked cupboard, second name, what is left after each line, counting without seeing the number | Built. **The program does not see an open door.** The hospital has to count |
| 1068 | One person signs for both | The program refuses the same person. For what is on the way the database does it too | Built, tested. Two people can still agree with each other |
| 1069 | A batch that was pulled back is used on a ward | One book for all places. It cannot be taken, and the cupboard turns red | Built, tested |
| 1070 | Somebody takes this for the record of giving a medicine | The pages say no, on the website and in the app | Built. Giving comes in part 5 |
| 1071 | Somebody takes the lines for the register that the law wants | We never call it that. The list of what is missing stands in the plan | **Open: health lawyer and pharmacist** |
| 1072 | A nurse of another ward counts or takes | Each step asks if this person may see the ward | Built, tested |
| 1073 | A patient is charged for something that was not used | Taken back with a reason, the sum changes at once, nothing is billed by itself | Built, tested. The wrong patient can still be chosen until bands are scanned, part 4 |
| 1074 | Something was used and nobody charges it | What has no price stands on top for the office, and each sum says that it is not complete | Built, tested |
| 1075 | The shelf gives out what lies on a ward | The shelf leaves out every place of the wards, also when somebody types its name | Built, tested |
| 1076 | Two people take the last one at the same moment | One change after the other in the whole centre. The second one reads how many are left | Built, tested |
| 1077 | A tap that is sent twice counts twice | Each step has a key of its own | Built, tested |
| 1078 | A nurse trusts the green card and does not look at dose and time | It says "This is not a yes", and never "right". The signed line stands beside it | Built, tested. Dose and time come in part 5 |
| 1079 | The medicine of the last patient is compared with the next one | The name stands on top all the time. Another band is a red stop and never changes the patient by itself | Built, tested. **A new patient without a scan of the band is not noticed** |
| 1080 | A copy of a band hangs at a door or a trolley | A new band ends the old one. The page says: at the wrist | **Open: the program cannot see it.** Rounds by the nursing lead |
| 1081 | A wrong figure becomes another thing | Own labels and numbers of makers prove themselves. Bands have ten figures by chance, and the name is asked too | Built, tested |
| 1082 | A scanner drops the invisible sign, and the batch is read wrong | Two codes of the test sheet find it, and the page says what to turn on | Built, tested. Not with a real scanner |
| 1083 | The code has no batch, and nobody notices that a pulled-back one was not found | "We could not check it", on the card | Built, tested |
| 1084 | A pair of names is wrong, and counts for every patient | Written with the source by a pharmacist, signed by a second person; the database refuses the same one. It can be taken away at once | Built, tested |
| 1085 | An own label sticks on another box | The label shows name, strength, batch and end, to compare with the eyes | Built. A person has to look |
| 1086 | Somebody scans bands to look at strangers | Only people who care on a ward, only their wards, no name for others, each patient stands in the activity | Built, tested |
| 1087 | Codes of patients stand in the history of the browser or in the tests | Scans go by POST. Real bands and boxes are refused on the test page | Built, tested |
| 1088 | A stop is not seen on a small phone | On top of the page, red, with sound, and the phone shakes. Read aloud by screen readers | Built, tested on four sizes. Sound can be off |
| 1089 | A second scan is lost because the line is slow | It waits for the first answer | Built, tested |
| 1090 | Somebody says that our 200 scans prove a scanner | They prove the program only. Each device has its own row, and the page says that we tested none | Built. **Open: real devices** |
| 1091 | Somebody writes "given" and has scanned nothing, or uses the scans of a colleague | The server looks itself: own scans, this patient, 30 minutes, a box that fits this line. Else it needs words, and it is counted | Built, tested |
| 1092 | Two nurses give the same time twice | One answer for each time, held by the database. The second one is told that a colleague was faster | Built, tested |
| 1093 | One person is both people | Refused by the program and by the database | Built, tested |
| 1094 | The doctor stops a medicine between preparing and giving | It is looked at again at the last step, and refused | Built, tested |
| 1095 | Somebody taps away an allergy | Words are needed: which doctor, and what was said. They stay | Built, tested. **Open: people can write nonsense** |
| 1096 | Too much of a medicine "only when needed" | The signed number and hours are counted, also over a changed line. The page says from when | Built, tested. What was given on paper counts only when it is typed in |
| 1097 | A medicine is left out, and nobody notices | It stays on the list, then on the page of the patient, and has its own colour in the chart | Built, tested. **Open: nobody is told by itself** |
| 1098 | Somebody wipes out a mistake | Lines cannot be changed or deleted. Taken back means one more line | Built, tested |
| 1099 | People believe that the page knows doses | It says what it does not know, and never "right" | Built, tested. **Open: training on the ward** |
| 1100 | The network is gone in the middle of the round | A paper for 12 hours, typed in afterwards with the real times | Built. **Open: practise it on a ward** |
| 1101 | A nurse of another ward gives or reads | Only wards where somebody works now, asked at each step | Built, tested |
| 1102 | Somebody uses the page in a real emergency and waits | The emergency numbers stand on top of each page of a centre, and a person ticks before sending | Built, tested. **Open: training** |
| 1103 | Nobody answers, and nobody notices | The number stands in the menu. "Nobody can come" is red, with the phone of each service | Built, tested |
| 1104 | Services learn who is ill without coming | No name, no illness and no typed address before the yes. Messages have none either | Built, tested |
| 1105 | A crew looks at a patient after the trip | Closed with the handover, on the server and not only on the page | Built, tested |
| 1106 | A crew looks at the patient of a colleague | Only trips of the own team. Each reading stands in the list of the centre | Built, tested |
| 1107 | One centre sees the trips of another one through a shared service | Everything about a trip lies inside the centre. The shared tables have only numbers | Built, tested |
| 1108 | Two services say yes at the same moment | One lock for each centre. The second one is told | Built, tested |
| 1109 | One car has two trips | The team is held until the handover | Built, tested |
| 1110 | A near team that cannot do it is sent | Able comes before near, and the server refuses the rest | Built, tested. **Open: the service ticks it itself** |
| 1111 | A place is old, and somebody trusts it | Its age stands beside each distance | Built, tested |
| 1112 | Somebody follows a crew after work | The place is forgotten when the team has finished, and only the newest one is kept | Built, tested |
| 1113 | A service without a licence drives | Nobody can ask it after the day that the centre has typed | Built, tested. **Open: we do not check the paper** |
| 1114 | Care waits for a name, a file or money | Two answers start the clock. No page asks for money | Built, tested |
| 1115 | Somebody believes that the list sorts by how ill people are | The list says the opposite, in its head and at the end | Built. **Open: colours of the hospital, part 5** |
| 1116 | A number of minutes from us is taken for a medical rule | None is delivered. Only signed minutes make a line late | Built, tested |
| 1117 | A nurse signs a set, or a person signs the own one | Only the role of a doctor signs, and the database refuses the own signature | Built, tested |
| 1118 | A dose slips in with a set | Words that look like a dose are refused in sets and single lines | Built, tested. **A dose in letters is not found** |
| 1119 | A card is opened out of curiosity | Number, reason and own words. The patient gets a message and reads them. Few tries, one hour, closed when the patient leaves | Built, tested |
| 1120 | One person has read an allergy on a card, and the next one sees nothing | The page says who has read it. One tap writes it on top for all | Built, tested |
| 1121 | The card of somebody else lies in the wallet | The page asks if this is the person. "This is wrong" takes the line away with a reason, and both stay | Built, tested |
| 1122 | Two people believe that the other one has the patient | One name at each time. A handover counts only when somebody else has read the newest line | Built, tested |
| 1123 | A patient lands in a wrong file | Number and birth date both have to fit, and a file is never changed for another one | Built, tested |
| 1124 | The page is used instead of the call of the resuscitation team | It says so on top of the list | Built. **Open: training** |
| 1125 | The network is gone in the first hour | Nothing is built for it | **Open: paper, and practise it** |
| 1126 | Somebody is asked for money before care has ended | The server refuses bills, payments, deposits, messages and questions to a medical aid for this file | Built, tested |
| 1127 | The stop ends too early, in theatre or on a ward | After a handover inside the house a nurse or a doctor has to write that it is over | Built, tested. **Open: a lawyer says when that is** |
| 1128 | The stop never ends | 30 days after the handover it lets go. The refusal says what to do | Built |
| 1129 | Somebody without a file is billed under a new one | The page for a new bill says that somebody without a file is here. The program cannot do more | Built. **Open: training** |
| 1130 | The desk learns why somebody came | Only services, times and name. Words of the team, the reason and the place after it are never sent to the desk | Built, tested |
| 1131 | The paper tells an employer about an illness | No illness on it. The page asks whom it is for before printing | Built. **Open: a lawyer reads the paper** |
| 1132 | Two sides are asked for the same money | One bill for one emergency, checked again when it is written. No bill while a fund is asked | Built, tested |
| 1133 | An emergency lands in the file of somebody else | Number and birth date have to fit, and it never moves to a second file | Built, tested |
| 1134 | Money is let go for a friend | A second person, checked in the database, and both names stay | Built, tested |
| 1135 | A last day of a fund is missed | The hospital types a day, and it comes on top. We deliver no list and say so | Built, tested. **Open: the hospital writes its last days** |
| 1136 | A message reaches a family after a death | The program sends none | Built, tested |
| 1137 | Two sites write at once, and two truths grow | A number for each switch, the first site stops in its database, a site that was away asks first | Built, practised with two database servers. **Open: a person can say wrongly that the first one is off** |
| 1138 | One person switches alone, by mistake or on purpose | A command on the server, no button. Two people of HQ with their codes, one of them a super admin | Built, tested. **Who owns the server can do anything: the hosting has to keep a log** |
| 1139 | Somebody plays the other site and stops us | Words between the sites are signed both ways, two minutes old at most, and only the next step counts | Built, tested |
| 1140 | The second site has another key, and nobody can read a file there | It opens a locked word each minute, and refuses to switch when it cannot | Built, tested |
| 1141 | The second site is dead for weeks, and nobody knows | An alarm in the daytime, and its own /pulse | Built, tested. **Open: a watch from outside** |
| 1142 | The first site is dead and can call nobody | The second one calls out of its copy, one person after the other, day and night | Built, tested with a made-up service |
| 1143 | The emergency page is broken, and hides between a thousand good pages | Counted alone. Two bad ones in 5 minutes wake somebody | Built, tested. **It is seen only when somebody opens the page** |
| 1144 | Nobody is planned, or the phone is silent at night | An alarm when two people are missing for the week, or no test alarm was answered for 31 days | Built, tested |
| 1145 | What was written in the last seconds is missing after a switch | The program says the time of the last line. Hospitals compare with their paper | Built. **Open: practise it with a hospital** |
| 1146 | The program says who is most ill, and is wrong | It never proposes a colour. A person gives it, with name and time | Built, tested |
| 1147 | Colours or minutes that nobody has checked | The hospital writes them, a doctor who did not write them signs, and the database keeps them. Without a signature the board has no colours | Built, tested |
| 1148 | Somebody without a colour is overlooked | Stands on top, in words and not only in red. The page never says that all is well | Built, tested |
| 1149 | Somebody gets worse while waiting | The hospital writes after how many minutes somebody looks again, and the board says when it is over | Built, tested. **It makes no sound and calls nobody. Eyes are needed** |
| 1150 | A patient is put back to save a time | A colour that lets somebody wait longer needs words, and each one stays with a name | Built, tested. **Open: somebody has to read them** |
| 1151 | Two people without a name are mixed up | A number that never changes, a band to print, a warning when two are here or two have the same name | Built, tested. **The band has no code to scan** |
| 1152 | The name is found, and half of the team uses the old words | The board says since when the name is known. The number stays the same | Built, tested |
| 1153 | Two patients in one bay | The database takes one | Built, tested |
| 1154 | A bay is used that nobody has cleaned | It says not ready until a person says so. It stops nobody in an emergency | Built, tested |
| 1155 | Visitors read the screen on the wall | No name, no reason and no words are sent to it | Built, tested. **The hospital chooses the place** |
| 1156 | The screen shows old news | It says so in words, and from when it is | Built. **Open: somebody has to look at it** |
| 1157 | People work for the minutes and not for the patient | The page says that a short time alone does not say that care was good | Built. **Open: how the hospital uses the numbers** |
| 1158 | A hospital trusts hours or risks that we have invented | The program holds none. The hospital writes, another doctor signs. Examples are marked as invented | Built, tested |
| 1159 | The operation is moved, and the patient keeps the old hours | The old "I know it" does not count, a message goes out, the page has the new times | Built, tested. **Open: somebody without a phone has to be called** |
| 1160 | A patient sees hours although nobody knows the time | No time, no hours. The page says so | Built, tested |
| 1161 | A tap on "I have read it" is taken for consent | Said before and after the tap, and on the page of the hospital. The yes has its own step in part 2 | Built, tested. **Open: training** |
| 1162 | A wrong translation says a wrong hour or hides a risk | Two people who speak it, every line beside the English, nothing shown before | Built, tested. **Open: nobody proves that both speak it** |
| 1163 | An important answer is read by nobody | It stands on top until somebody has written what was done. The person does not count as ready | Built, tested. **Open: who looks each day** |
| 1164 | A patient writes something urgent as a question | The page says to call when the day is near. It is no emergency line | Built. **Open: the hospital says how fast it answers** |
| 1165 | Somebody else sees on the phone that an operation is planned | The message says only that something has to be read before the day | Built, tested |
| 1166 | A child or somebody who cannot decide is asked alone | Children are marked for the staff. We decide nothing from the age | Built. **Open: a health lawyer** |
| 1167 | Another person answers for the patient | The same link and birth date as for the stay. By phone: who said it and who wrote it | Built, tested |
| 1168 | Words change after they were signed | Refused in the database too | Built, tested |
| 1169 | The clock of the phone is wrong | The time left is counted from the clock of the server | Built |
| 1170 | Operation on the wrong side | The side stands large on the page. The mark is compared with the plan, the yes belongs to one side, the note asks for it by hand | Built, tested. **It does not replace looking at the body** |
| 1171 | A yes for something else is used | Another operation or side takes yes and mark away. An open page of before is refused | Built, tested |
| 1172 | Somebody has said no at home, and nobody in the theatre knows | The yes is gone at once, and "Stop" stands on top | Built, tested. **Open: somebody has to look at the page** |
| 1173 | A no is gone around with "nobody can be asked" | Refused after a no | Built, tested |
| 1174 | The program holds up an emergency | Each step has a way on with a reason, also without a file or signed words | Built, tested. **The paper on the wall stays** |
| 1175 | A check is ticked and not done | One line at a time, no "all yes", at least two names | Built. **Open: only people in the room can see it** |
| 1176 | A check is typed in afterwards as if it was in time | The real time and the time of typing are both kept, and it counts as late | Built, tested. **Open: nobody proves the time that is typed** |
| 1177 | A message in green hides that something is wrong | A check with a "no" is shown as stopped | Built, tested |
| 1178 | We are blamed for lines of a check that are missing | The hospital writes, another doctor signs. The program holds none | Built, tested |
| 1179 | A young child signs | Refused under 12. From 12 a hint, and who was beside | Built, tested. **Open: a health lawyer** |
| 1180 | The drawing on the screen is not enough before a court | Paper is always possible | Built. **Open: a health lawyer** |
| 1181 | Somebody else signs the note | Only whoever is written down as operating | Built, tested |
| 1182 | A signed note is changed | Refused in the database too. Only additions with name and time | Built, tested |
| 1183 | An empty field is read as "no problem" | "None" and "nothing" have to be written | Built, tested |
| 1184 | The note is written days later | It stands on the menu of the surgeon until it is signed | Built, tested. **Open: who asks** |
| 1185 | Notes and consents are read by people who do not need them | Only roles of care, each opening is written down, locked in the database | Built, tested |
| 1186 | A batch is called back, and nobody knows who carries it | Every implant stands in the book with batch and person. Search by batch, number, name or label | Built, tested. **Open: operations from before** |
| 1187 | Somebody was operated without a name and is not called | The operation finds the file that came later | Built, tested. **Open: nobody ever puts the file there** |
| 1188 | A batch that was called back is put into a body | Loud stop, with sound. Used all the same: only with a reason | Built, tested. **It helps only when scanned before** |
| 1189 | The program refuses to write what is already in the body | It is written with a reason | Built, tested |
| 1190 | A wrong batch is typed | The page shows what was typed and what was scanned | Built, tested. **Open: stickers stay in the file too** |
| 1191 | The same implant stands on the list under two names | The same words are the same thing, and a label finds the thing by its number | Built, tested. **Open: two ways to write a name** |
| 1192 | A vendor learns who was operated | Only goods, day and hospital. No case, no patient, no surgeon | Built, tested. **Open: a health lawyer about serial numbers** |
| 1193 | Another vendor reads it | Each vendor sees only its own goods | Built, tested |
| 1194 | A patient reads first in the app that the own implant was called back | Shown only after a person of the hospital has told it | Built, tested |
| 1195 | The patient believes to be safe for a magnet because of this page | It says: show it, do not decide yourself | Built. **Open: a doctor reads the words** |
| 1196 | An implant that was taken out still stands on the list | The next operation shows what is carried, and takes it off the list | Built, tested. **Open: taken out in another hospital** |
| 1197 | A patient pays for something that was opened by mistake | It is counted by itself and is not in the costs | Built, tested |
| 1198 | Minutes are charged that nobody has agreed on | Only with a rule of the hospital and a price that two people have agreed on | Built, tested |
| 1199 | Somebody looks through who carries what out of curiosity | Only some roles, and each search is written down | Built, tested |
| 1200 | A controlled medicine leaves without a second name | Refused here | Built, tested |
| 1201 | Somebody looks at our page and not at the monitor | The page says on top that it has no alarm. Old numbers are a dash | Built, tested. **Open: watch people use it** |
| 1202 | Numbers of one patient go into the file of another | Nothing is kept without a connection by a person. Both screens are compared. It ends by itself, and a monitor has one patient at a time | Built, tested. **Open: a person taps yes without looking** |
| 1203 | The monitor moves to the next patient while the old operation is still open | Connecting it there ends the old one, after a question. After a pause of 10 minutes the page asks again | Built, tested. **Open: a change within less than 10 minutes, when nobody connects** |
| 1204 | Nothing comes, and nobody sees it | Large words after 3 minutes, a list of gaps, grey in the picture | Built, tested. **Only while the page is open** |
| 1205 | A gap looks like a quiet time | No line from dot to dot, and gaps are never filled | Built, tested |
| 1206 | One clip has fallen off while other numbers come | The page names the sign | Built, tested |
| 1207 | The browser has no internet, and the page looks alive | A red line says that the page is old | Built |
| 1208 | A wrong clock puts numbers at the wrong time | The clock of the device comes with each message, and the difference is taken out | Built, tested. **Open: a device that lies about its clock** |
| 1209 | The same message comes twice | Kept once | Built, tested |
| 1210 | A code or a unit is guessed | Only what a person has explained. Nothing is converted | Built, tested. **Open: that person is wrong** |
| 1211 | Somebody sends false numbers with a stolen key | One key for each monitor, only its print is kept, ended with one tap. It can only write, for its own hospital | Built, tested. **Open: nobody sees that a key was stolen** |
| 1212 | Our program steers a device | There is no way out to a device | Built |
| 1213 | Numbers are changed afterwards | Refused in the database too. Only crossed out, with name and reason | Built, tested |
| 1214 | A typed number hides what the monitor wrote | Both stand there, with another shape | Built, tested |
| 1215 | We sell a medical device without knowing it | Off until SAHPRA has answered in writing. HQ has to tick it | **Open: ask SAHPRA** |
| 1216 | Made-up numbers get into the live system | The program that plays a monitor refuses there | Built |
| 1217 | A swab is left behind | A wrong count stops loudly, and no note is signed without words about it | Built, tested. **Open: a right count is no proof** |
| 1218 | People type the number that they expect | It is not shown while they count | Built, tested. **Open: it stands on the page before** |
| 1219 | One person counts alone and types another name | The second one has to be somebody of the theatre, never the same person | Built, tested. **Open: the second person does not sign in** |
| 1220 | Something more goes in after the last count | Then the last count is missing again | Built, tested |
| 1221 | Whoever has an old page open leaves out the new thing | Refused: count that too | Built, tested |
| 1222 | The count holds up a patient who has to leave the room | It holds up only the signature. A reason is always possible | Built, tested |
| 1223 | Somebody writes a reason to get rid of the red page | It stays wrong in the record for ever, with the name of a doctor, and stands in the log | Built, tested. **Open: who reads it afterwards** |
| 1224 | The wrong side stands on a sample | It is compared with the operation, stops, and needs a reason | Built, tested |
| 1225 | Two samples are mixed up | One label each, before the next one is taken out, with number, what and side | Built. **Open: the label can be stuck on the wrong pot** |
| 1226 | A sample gets lost on the way | It stays on a list until the laboratory has it, red after 24 hours | Built, tested. **Open: somebody has to look at the list** |
| 1227 | Nobody thinks of a sample | Yes or no has to be said before the signature | Built, tested |
| 1228 | One surgeon stands in two rooms at the same time | Shown when planning, and again when something changes later | Built, tested |
| 1229 | An operation that takes longer, and the next patient is already asleep | Whoever is still in the room keeps it, and the next one turns red | Built, tested. **Open: no message to the other team** |
| 1230 | The program refuses an emergency because the room is taken | It always gets in, with a reason | Built, tested |
| 1231 | The plan is changed, and the patient at home fasts for the wrong time | The new time goes to the page and the message of the patient | Built, tested |
| 1232 | Somebody reads in the plan who is operated on another ward | "Another patient", only room and time | Built |
| 1233 | An implant for the right side goes into the left one | It stops when the thing is marked for one side | Built, tested. **Open: somebody has to mark it** |
| 1234 | A patient reads a page that no doctor has signed | Nobody at home sees it, and it cannot be printed | Built, tested |
| 1235 | A warning sign, a dose or a diet comes from the program | There is none in it. The hospital writes every line, and a new hospital begins with an empty list | Built |
| 1236 | Somebody writes into a box in an emergency and waits | Signs and numbers stand on top, the box says "Do not write here. Call" | Built. **Open: somebody can still do it** |
| 1237 | Questions from home that nobody reads | The box closes on the day that the hospital has written, open ones stand on top and in the menu, also after a new version | Built, tested. **Open: who looks on a weekend** |
| 1238 | A sign is wrong in another language | Written by one, compared by another who speaks it, shown only as a whole | Built, tested. **Open: the hospital has to have these two people** |
| 1239 | The English is changed, and the other language still says the old thing | Words count only while the English beside them is the same to the letter | Built, tested |
| 1240 | "Said back" becomes an exam, or keeps somebody in hospital | No points, no block. "I explain it once more" is about our words | Built, tested |
| 1241 | Two lists of medicines that say different things | The page writes none. It takes the list for home, and warns when something changed after it | Built, tested |
| 1242 | The family of somebody who has died reads "goes home soon" | The page is gone at once, and none can be written | Built, tested |
| 1243 | Somebody else reads the page | Own account and young children only, a page of another patient is not found | Built, tested |
| 1244 | A nurse signs for a ward where she does not work now | The rule for wards counts for reading and for writing | Built, tested |
| 1245 | A phone on the table shows that somebody is in hospital | The message says only "something to read" | Built, tested. The name of the hospital stands in it |
| 1246 | A signed page is changed afterwards | The database refuses it. Only a new version, signed again | Built, tested |
| 1247 | The phone number on the page is wrong, or nobody answers | It has to be a number. A person has to call it once | **Open: only the hospital can check it** |
| 1248 | A manager believes that a ward is safe because the page is green | The word is not used. The page says that it only counts, and that a person decides | Built, tested |
| 1249 | A number of nurses or a risk comes from the program | There is none in it. The hospital writes, somebody else signs, and before that nothing is shown | Built, tested |
| 1250 | No number is written, and the page looks good | It says "Some numbers are not written yet" | Built, tested |
| 1251 | A doctor or a cleaner in the plan is counted as a nurse | The hospital chooses which roles count | Built, tested |
| 1252 | People without a level make the need look small | They are counted on the card: "It can be more" | Built, tested |
| 1253 | The page tells why somebody is away | Nobody can write it. Who is away is only left out of the list | Built, tested. **Open: a free note could still say it** |
| 1254 | Nurses are ranked by who says yes most often | Alphabet only, no count of answers | Built, tested |
| 1255 | Somebody works too long because a page made it easy | Hours of rest and of the week stand beside each name. It stops nobody | Built, tested. **Open: a labour lawyer** |
| 1256 | A risk disappears when the hospital takes the rule away | It stays at the bed until a person ends it | Built, tested |
| 1257 | Nobody looks at a risk again | After the hours of the hospital the bed goes to the top | Built, tested |
| 1258 | "None written" is read as "no risk" | The page says that it does not mean that | Built |
| 1259 | Copied scales of others | We propose none, and the form warns | Built. **Open: what a hospital types in** |
| 1260 | Something used is left off the bill, and nobody notices | It stands apart, with a stop until somebody wrote what happens with it | Built, tested |
| 1261 | Something is charged twice | One bill for a stay, held by the database. Other bills of the days stand beside it, with a tick | Built, tested. **Open: a person can tick without looking** |
| 1262 | A number is changed in silence | Every number that differs needs a reason, and all drafts are kept | Built, tested |
| 1263 | A bill is closed on an old draft | The draft is compared again at closing | Built, tested |
| 1264 | A closed bill is changed | Rights and a trigger in the database | Built, tested |
| 1265 | The deposit pays the part of the medical aid | It pays at most what the patient has to pay now | Built, tested |
| 1266 | A family gets a message about money after a death | No message, no plan in the account, bill not in the account. Paper only | Built, tested. **Open: a health lawyer** |
| 1267 | The bill tells about the illness | Only names from the price list. The form says: nothing about the illness | Built. **Open: names on the price list, and free words** |
| 1268 | A patient is kept because of money | Nothing in going home reads the bill. The page says it | Built |
| 1269 | The bill is higher than what was told, and nobody says it | The patient and the desk both read it | Built, tested |
| 1270 | Wrong VAT | Asked for each thing, and no closing before | Built, tested. **Open: an accountant** |
| 1271 | Somebody finds a patient in a small ward | Under 10 patients there are no details, and one more ward is hidden when it could be worked out | Built, tested. **Open: a statistician tries to break it** |
| 1272 | The number of infections is worked out from the rate | The rate comes from the rounded number | Built, tested |
| 1273 | Wards are ranked, and people get blamed | By name, what is different comes first, no person of the team in it | Built, tested. **Open: how a manager uses it** |
| 1274 | Luck is taken for bad work | The page says when the difference can be luck | Built, tested. **Open: a statistician** |
| 1275 | Nothing written down looks like nothing happened | Said in words, and never zero, on the page, in the chart and in the file | Built, tested |
| 1276 | Few infections because nobody writes them | "Is everything written down?" stands there | Built |
| 1277 | Numbers of nights are changed later | Only added, no right to change them | Built, tested |
| 1278 | HQ learns about one hospital | A yes of the owner, five hospitals, none more than half, single numbers deleted | Built, tested. **Open: a privacy lawyer** |
| 1279 | An old yes is used for new numbers | A new and separate yes | Built, tested |
| 1280 | A goal looks like a rule of ours | We propose none. The page says whose goal it is | Built, tested |
| 1281 | Somebody reads "safe" out of good numbers | The page says that it only counts | Built |
| 1282 | Somebody leaves recovery too early | The program holds until the hospital's score is reached and new enough | Built, tested. **Open: a hospital's own score** |
| 1283 | Somebody who has to go is held back by a page | Leaving without the score, with a reason and a second person | Built, tested |
| 1284 | Leaving without the score becomes normal | Counted on the page, and another doctor looks at each one | Built, tested |
| 1285 | The look before was for another operation or side | It counts only for this version of the operation | Built, tested |
| 1286 | A limit is set that nobody can reach, or by one person alone | Refused. Another person signs | Built, tested |
| 1287 | A line of the record is changed afterwards | The database refuses it. Wrong lines are crossed out and stay | Built, tested |
| 1288 | A gap in the numbers looks like a quiet time | Minutes without numbers are counted and said before signing | Built, tested |
| 1289 | Somebody trusts the page instead of the monitor | "This page has no alarm" on every page of it | Built |
| 1290 | A medicine is given that the person cannot have | Allergies stand at the top, also when nobody wrote one | Built. **Open: not compared** |
| 1291 | The stay ends while somebody still sleeps | Refused, but not when the person has died | Built, tested |
| 1292 | A score is used that belongs to somebody | The page asks where it is from. We bring none | Built. **Open: the hospital asks the owner** |
| 1293 | An answer from home worries, and nobody looks | The patient is told to call at once. It stays on top until a doctor has looked | Built, tested. **Open: no alarm at night** |
| 1294 | The page says that somebody is well, and it is not so | It says only who was asked, never how somebody is | Built |
| 1295 | Questions are asked that no doctor has read | Another doctor than the writer signs | Built, tested |
| 1296 | A report goes to a doctor without a yes | No link without a yes, the database refuses it too | Built, tested. **Open: a health lawyer reads the words** |
| 1297 | The link of a report falls into wrong hands | It opens only with a code that goes another way. Five wrong codes close it, 30 days end it | Built, tested |
| 1298 | The next doctor reads an old report | A new report closes the doors of the old one | Built, tested |
| 1299 | Something very private goes out unseen | The patient is told before the answer. A list of words can miss something, so the doctor reads too | Built, tested |
| 1300 | A report is sent and nobody reads it | The hospital sees it, and calls after its own number of days | Built |
| 1301 | A message goes to somebody who has died | Every message is refused in one place, also those that waited | Built, tested |
| 1302 | Somebody living is written down as dead | Name and birth date are ticked, a mistake is taken back with a reason, and all of it stays in the list | Built, tested |
| 1303 | A borrowed thing never goes back, or never comes | Both days stand on the list and turn red | Built, tested |
| 1304 | A line by the hour goes to the wrong patient | Name, bed, file and birth date stand above the form | Built, seen in the pictures |
| 1305 | An hour nobody wrote looks as if it was looked at | It stays empty and says "No line". Nothing is filled in | Built, tested |
| 1306 | A sum of drinks and urine is read as complete | The page says when hours are missing or units are not the same | Built, tested |
| 1307 | Somebody takes the chart for an alarm | No limits and no warning colours for numbers. Each page says that it is not the alarm | Built. **Open: a real ward tries it** |
| 1308 | A number is changed later without a trace | A corrected line stays readable, with a reason. The database refuses to change or delete it | Built, tested |
| 1309 | Treatment is held back because of one person's note | A decision counts only when a second doctor agrees. A wish alone is never shown as a decision | Built, tested. **Open: a health lawyer reads the page** |
| 1310 | An old decision still counts when things have changed | It has a day to look at it again. Everybody at the bed can take it away at once | Built, tested |
| 1311 | "Nothing is written" is read as "do everything" or "do nothing" | The page says that it says nothing about what to do, and to ask the doctor | Built |
| 1312 | A decision is not seen in the theatre, the emergency or the next stay | Known gap. It stands on the pages of the stay only | **Open** |
| 1313 | The wrong person is handed over after a death | Two people read name and band before it | Built, tested. The second person does not sign in |
| 1314 | A family learns of a death from a phone | Nothing goes to a family by itself | Built, tested |
| 1315 | An official paper is missing | The hospital writes its own steps, a second doctor signs. "Not needed" wants a reason | Built, tested. **Open: a health lawyer reads the list of a real hospital** |
| 1316 | A nurse or the desk confirms the codes of a stay | Only a doctor of the wards or somebody who operates can be named. Another doctor has to confirm again | Built, tested |
| 1317 | The claim is sent too late, because the days are counted from the bill | They run from the last day of the stay | Built, tested |
| 1318 | A stay is claimed that was longer than the yes, and nobody sees it | Both days stand beside each other. It warns and never stops the claim | Built, tested |
| 1319 | Something in the body is not on the bill, or stands there with the wrong code | The page says what has no line. We do not know if a code is right | Built, tested. **Open: somebody who works with hospital claims** |
| 1320 | A paper about health leaves that the doctor has not read | The paper is shown first. If it changes after that, it cannot be released | Built, tested |
| 1321 | The name of a ward tells what illness it was | The paper with the days has no ward. The bill still names the nights as the hospital calls them | Partly. **Open: the names on the price list** |
| 1322 | The desk says yes for somebody who has died | Refused. A health lawyer has to say who may agree | Built, tested. **Open: a health lawyer** |
| 1323 | A case manager reads illnesses | No code, no kind of operation and no words of a note on this page. What stays in the body is named, as on the bill | Built, tested |
| 1324 | The note of another patient goes out | Only signed operations of this stay can be chosen | Built, tested |
| 1325 | We think that our own test is enough | The page Launch stays red until somebody from outside has said that he has finished. HQ has no button for it | Built, tested. **Open: nobody from outside has looked yet** |
| 1326 | Somebody from our own team plays the person from outside | This person has to say that he does not work for us, with his name and the time. HQ says the same when it opens the page | Partly. **Open: the program cannot check it** |
| 1327 | We close what somebody from outside has found | Only somebody from outside can. We can only write what was repaired | Built, tested |
| 1328 | Something serious is repaired, and nobody looks again | It counts as open until somebody else says that it is good | Built, tested |
| 1329 | Something serious is put aside for later | Not possible. Middle and small ones only until a day, at most 180 days | Built, tested |
| 1330 | A finding is made smaller or taken away | The program may not change or delete it, the database refuses it | Built, tested |
| 1331 | The page for the person from outside shows patients or centres | It holds only our list of dangers and the points. It has no data of a centre | Built, tested |
| 1332 | Our list of dangers gets into wrong hands | A link and a code on two ways, five tries, one hour, at once closed by HQ | Built, tested |
| 1333 | Somebody writes the name of a patient into a finding | The form asks for no names | Partly. **Open: the program does not see it** |
| 1334 | Pasted words with a hidden sign stop a form | The sign is taken out, broken letters are refused with a clear answer | Built, tested |
| 1335 | The wrong person is brought to the X-ray | The porter asks for name and birth date and looks at the band. Without the tick nobody goes | Built, tested. **Open: it is a tick, not a scan** |
| 1336 | A porter reads why somebody is ill | Only a place and what the job needs. The name comes with the own job and is gone after it | Built, tested. **Open: somebody can still type an illness into "needs"** |
| 1337 | Two porters go, or nobody goes | One can take it, the second is told. What nobody takes stays on top with its time | Built, tested. **The ward still has to call** |
| 1338 | Somebody gets a meal before an operation | The tray asks the list of this moment. "Nothing to eat" cannot be ticked away | Built, tested. **Only if the ward has written it down** |
| 1339 | A tray with something that makes ill | The same words are found and the ward is asked first | Partly. **It compares words, not food** |
| 1340 | Somebody is sent home because the page is waiting | Only whoever treats says "may go". The page has no such button and no limit of hours | Built, tested |
| 1341 | "Way home" is written, and everybody thinks that a car is booked | The page says that nobody was called or booked | Built |
| 1342 | A porter is judged by the number of jobs | All numbers are of everybody together. Names stand only at open jobs | Built, tested. **Open: the lines are stored. A labour lawyer has to read it** |
| 1343 | A patient waits because the job was given back | The reason stands on the job, and it is on the list again at once | Built, tested |
| 1344 | The list of dangers says "open" where it is built, or the other way round | 15 old lines were compared with the program on 30 December 2026 | **Only these lines. The others have not been read again** |
| 1345 | Somebody writes about pain or an emergency, and nobody reads it for days | On top of the page stand the emergency numbers and the words not to write urgent things here | Built. **Open: nothing reads the words. Somebody may still write it** |
| 1346 | A patient is treated worse after a bad message | Without a name is chosen from the start, and the page says that care stays the same | Built, tested. **Open: from the words somebody may be guessed. The page says so** |
| 1347 | HQ reads about the illness of a patient | The message never leaves the centre. A person writes anew, and the given name is stopped | Built, tested. **Open: other names or an illness in the new words are not seen by the program** |
| 1348 | Harm is hidden behind a kind answer | The page asks if somebody was hurt, and leads to Safety | Built. **Open: a person has to decide it** |
| 1349 | A bad message disappears | Messages and answers can only be added, also in the database | Built, tested |
| 1350 | A formal complaint is taken for a message, and its terms pass | It stands under the limits: this is not the register of complaints | **Open: the centre keeps its own register** |
| 1351 | A blind person hears other words than the ones on the button | Buttons repaired, and an automatic check on every patient page | Built, tested. **Open: nobody with a screen reader has tried it** |
| 1352 | With large letters a button lies outside the phone | Eight walks on the smallest phone with large letters, with every change | Built, tested |
| 1353 | The button opens the page of the next patient, and values of this one are written there | Name on top, birth date and bed in front of the fields, and "ask for the name" | Built, tested. **Open: a person has to look. Measuring has no scan of the band** |
| 1354 | The scan of the last band counts at the next bed | Each patient begins without a scan | Built, tested |
| 1355 | A tired nurse follows the button, and somebody very ill waits | A high score keeps the call to the doctor as the main button. The button never says who is more ill | Built. **Open: the order of the beds is not the order of need** |
| 1356 | Somebody is passed again and again, because another one is older on the list | The way goes on from this bed, and begins again at the end | Built, tested |
| 1357 | At the end of a shift people belong to nobody | They stay with the old nurse until each one is taken, one by one | Built, tested |
| 1358 | Everybody is handed over with empty or the same words | Words are needed for each person, all or nothing | Built, tested. **Open: the program does not judge the words** |
| 1359 | A warning is not seen on the dark page | Each sign has words, and contrast is checked on 34 pages | Built, tested. **Open: nobody has read it in a dark room** |
| 1360 | The way leads from an infection to somebody who is weak | Stands under the limits | **Open: the ward plans this itself** |
| 1361 | Somebody copies our numbers and calls it compared | Ours is shown only after the old bill is typed | Built, tested. **Open: whoever wrote our bill knows it** |
| 1362 | Two mistakes take each other away, and the totals are the same | Compared line by line, and the page says "by chance" | Built, tested |
| 1363 | A wrong price of the old system is taken over here | The number is not filled in. A second person types it from the paper without seeing it | Built, tested. **Open: both can look at the same wrong paper** |
| 1364 | One person changes prices of past days alone | The database refuses the own yes, and the old list stays | Built, tested |
| 1365 | A bill that a patient has already changes in silence | Only drafts can be written again. A bill that is made says that it has the old price | Built, tested |
| 1366 | "1,520" is read as one or as one thousand | It is refused, and a person types it | Built, tested |
| 1367 | Names of patients stand in what is pasted | Only lines with an amount are taken, and they are locked. **Open: a name in a line would be kept** | Built. **Open** |
| 1368 | The test with made-up medical aids is taken for a promise | The page says that it says nothing about a real one. It is not there on a live system | Built, tested |
| 1369 | The hospital switches the old system off too early | The page says that the old bill counts until finance says something else | Built. **Open: people decide it** |
| 1370 | A practice harms a real patient | Nothing is switched off by the program. Somebody ticks it first, and "Stop" is always there | Built, tested. **Open: the hospital decides what is practised** |
| 1371 | People rely on the button, and it is gone with the program | The page and the paper say so, with a line for the phone number | Built. **Open: there is no support number yet** |
| 1372 | A practice blocks a real call | Two kinds of calls, counted apart | Built, tested |
| 1373 | The support takes a real call for a practice | The message and the page say which one it is | Built, tested |
| 1374 | Names of patients are sent to the support | The page asks for none, ID numbers are stopped, words and number are locked, the SMS holds neither. **Open: a name in words is not found** | Built, tested. **Open** |
| 1375 | A plan of one person counts | Refused by the program and by the database | Built, tested |
| 1376 | An old plan hangs on the wall | The day stands on it, and the page of an old one says that a newer one counts | Built, tested. **Open: somebody has to take it down** |
| 1377 | People are blamed for being slow | Charts without names, and the field asks what, not who. The name beside a step says who tapped | Built |
| 1378 | Somebody wakes the support for fun | At most 10 calls a day from one hospital, one at a time, each with a name | Built, tested in part |
| 1379 | A call stays open for ever | The hospital and the support can both end it, with words | Built, tested |
| 1380 | People take the page for a yes: "the program says it is safe" | No such words anywhere, tested. Only people sign, with own words | Built, tested |
| 1381 | Work goes on in ours, and the old system is empty | It stands on every page that the old one leads. **Open: the program cannot see the old one** | Built. **Open** |
| 1382 | Whoever types looks at our chart first | Not shown, not counted, and the page asks for it. **Open: another page shows it** | Built, tested. **Open** |
| 1383 | Only easy patients are compared | The program chooses, and a choice by hand stands beside the chart | Built, tested |
| 1384 | A dangerous difference is explained away | Only a lead closes it, also when the reason sounds harmless | Built, tested |
| 1385 | One person signs for both | Two named leads, refused by the program and by the database | Built, tested |
| 1386 | A signature stays while something new is found | The page says "Something is new since" | Built, tested |
| 1387 | People do not speak openly in the talk | Nobody is written down with what was said. **Open: the names of those who were there stand beside it** | Built. **Open: the hospital decides** |
| 1388 | Names of patients stand in the talk or in the report | The page asks for none, the report has none. **Open: words are not read by the program** | Built, tested in part. **Open** |
| 1389 | Writing twice tires people, and mistakes happen | At most eight weeks, a pause with one tap, and a question about it each day | Built, tested |
| 1390 | Something on My hospital says another thing than the page behind it | The page keeps nothing of its own. Every part asks the service that owns it | Built, tested |
| 1391 | Somebody reads the hospital page of another adult | The same rule as on every page: only the person, and a parent of a young child | Built, tested |
| 1392 | A message about an answer shows the staff who wrote without a name | Without a name no message goes out, because messages stand in the file. The staff read why. The answer waits in the app | Built, tested |
| 1393 | A message on a locked phone tells about a hospital | The messages say only that there is an answer, or something to read. No question, no answer, no illness | Built, tested |
| 1394 | Somebody in hospital writes instead of pressing the bell | The bell stands on top of My hospital and of the page of the day | Built. **Open: no patient has tried it** |
| 1395 | Sums tell HQ something about one patient or one hospital | No name and no centre is stored. Fewer than 5 hospitals or 10 patients: hidden. A hospital without the function is not counted | Built, tested |
| 1396 | A hospital uses the sums to judge patients or a ward | No names, no wards. The page says what it is for. **Open: a small hospital can guess who it was** | Built. **Open** |
| 1397 | HQ believes that a change helped, and it did not | Before and since stand side by side, with the words that this proves nothing alone. Too few people: no comparison | Built, tested |
| 1398 | Somebody changes what was written about an improvement | The database refuses to change or delete it | Built, tested |
| 1399 | The count of the night is missing, and old numbers look new | After 48 hours the page says loudly that they are old. **Open: no alarm wakes anybody for this** | Built, tested. **Open: alarm** |
| 1400 | A ward begins although something is missing | The list of the hospital, the day and two names have to be there. A person says that it begins. The page switches nothing on | Built, tested |
| 1401 | People believe that the page calls a ward safe | It never says so. It says that it does not know if a ward is ready | Built, tested |
| 1402 | Somebody signs for another person | Only the named lead. The database refuses everybody else | Built, tested |
| 1403 | A lead signs, and then something changes | Day, list and every tick are part of what was signed. The old name says that something is new | Built, tested |
| 1404 | Somebody is made a champion without wanting it | It counts only after an own yes. No is possible at any time, and nobody asks why | Built, tested |
| 1405 | Champions are compared, or have to help beside a full day of work | Nobody is counted by answers. **Open: free time is decided by the hospital** | Built, tested. **Open** |
| 1406 | A shift has nobody to ask, often at night | Each shift without a champion stands on the page of all wards. It holds nobody back | Built, tested |
| 1407 | Names of patients stand in a question that all wards read | The page asks for none. **Open: words are not read by the program** | Built. **Open** |
| 1408 | Something urgent is written as a question | The page says: go to a person. **Open: no message goes to a champion** | Built. **Open** |
| 1409 | HQ pushes a hospital, or ranks hospitals by speed | Numbers only, no order by speed, and the words to help and never to push. No name of a ward comes to HQ | Built, tested |
| 1410 | A real bill of a stay goes out before the hospital is ready | The list of the hospital and two names have to be there, and a person begins. The desk that closes a bill asks for it, and the database wants two names | Built, tested |
| 1411 | A mistake in one of the first bills | So many first bills as the hospital decides need a second person, for exactly this draft. A new draft needs a new look | Built, tested |
| 1412 | Somebody looks at the own bill as the second person | The page and the database refuse it | Built, tested |
| 1413 | A hospital that makes bills already is stopped by the new function | It goes on without a break when it closed a bill of a stay before | Built, tested |
| 1414 | Somebody types the number that fits, and not the one from the slip | Our number is shown only after the number from there is typed. Every reading is kept. **Open: whoever knows our number from another page can still do it** | Built, tested. **Open** |
| 1415 | A day is closed although money is missing | A difference needs a reason of one person and the yes of another. The database refuses it alone | Built, tested |
| 1416 | Something is written into a day after it was closed | The day says that something is new since, and has to be closed again | Built, tested |
| 1417 | Words about an illness stand in the reason why a bill waits | The page asks for none, and the words are locked. **Open: they are not read by the program** | Built. **Open** |
| 1418 | A number of a card or an account is typed into a reason | The page asks not to do it. **Open: words are not read by the program** | Built. **Open** |
| 1419 | A bill holds a patient or stops care | Nothing on this page has to do with leaving or with care, and it says so | Built |
| 1420 | Support sees a patient, a name of the staff or a ward by name on the page of a hospital | Only numbers and the subject of a question. Name and words stay in Help, where the hospital wrote them to us | Built, tested |
| 1421 | Nobody of us calls a hospital, because each thinks another one does | One named person. Without one the hospital stands on the list as needing us | Built, tested |
| 1422 | The person who cares has left HQ | Then nobody cares for it, and the page says so. Their hours count as empty | Built, tested |
| 1423 | A promise of ours is forgotten | It has a day, and stands on top when the day has passed | Built, tested |
| 1424 | What was agreed is changed later | Talks and promises can only be added and ticked, the database refuses the rest | Built, tested |
| 1425 | Somebody trusts the plan of hours in an emergency, and nobody is there | Empty hours are shown, and an urgent call goes through On call at any hour, not through this plan | Built, tested |
| 1426 | A count of the night fails, and HQ looks at old numbers for days | Alarm of the day, and old numbers are marked | Built, tested |
| 1427 | Hospitals or our own people are ranked | Order by need and then by name, no count of a person | Built |
| 1428 | HQ writes a patient or a name into a talk | The page asks for none. **Open: words are not read by the program** | Built. **Open** |
| 1429 | A hospital goes live without a phone number for support | **Open: the owner gives the number before going live** | **Open** |
| 1430 | An operation or an emergency waits, because a list is not ready | Theatre, board and first hour never ask this page. A test reads their code for it | Built, tested |
| 1431 | Somebody reads two names as: it is safe | The page says that names open nothing, and that it cannot know if a team is ready | Built |
| 1432 | A lead signs, and then the list changes | Both names are old, and it cannot begin | Built, tested |
| 1433 | A serious point is forgotten | It stands on top, HQ sees that one is open, and the first days cannot be ended | Built, tested |
| 1434 | A team must go back at once, also at night | One tap with a reason, also with open points. **Open: the hospital decides who may do it at night** | Built, tested. **Open** |
| 1435 | Nobody helps at night, and nobody has noticed it | Empty hours of the emergency department are named for 7 days | Built, tested |
| 1436 | Numbers are read as how good a person is | Only sums of a day, no names, and the page says it. Nobody is counted by deaths | Built |
| 1437 | A name of a patient stands in a talk | The page asks for none, and the words are locked. **Open: they are not read by the program** | Built. **Open** |
| 1438 | Harm is written only here, and not in the report of incidents | The form says it. **Open: it does not write the report by itself** | Built. **Open** |
| 1439 | HQ reads what a team has said | Only how many points are open | Built, tested |
| 1440 | A patient writes about an illness when a text is not clear | No free words. Only our own texts are taken, everything else is refused | Built, tested |
| 1441 | Somebody finds out which patient told us | No account, no address and no time is kept, only the day | Built, tested |
| 1442 | A wrong holiday closes a day or moves a date | A source and a second person before it counts, and it can be taken out | Built, tested |
| 1443 | One person checks the own entry | Refused by the program and by the database | Built, tested |
| 1444 | A new language is offered with half of the pages in English | The first pages have to be read by a native speaker completely, as before | Built, tested |
| 1445 | A language of one country is offered in another | Only the languages of this country and those that HQ added | Built, tested |
| 1446 | A person who tries our words reads something wrong about health | On the live system only texts that native speakers have read | Built, tested |
| 1447 | A name or an illness is typed into the answer of a person who tries a text | The page asks for none. **Open: words are not read by the program** | Built. **Open** |
| 1448 | A text is right and still not understood, and somebody acts on it | Tries with people, and patients can say it. **Open: nobody has done it** | Built. **Open** |
| 1449 | The made-up language comes to the live system | Its country cannot be used there, and drafts are never shown there | Built, tested |
| 1450 | A paper of a country is wrong, and doctors sign it | A second person of HQ types who from that country has read it. No centre sees it before | Built, tested. Whether the reader is right is not known to the program |
| 1451 | Somebody changes a paper after it was signed | The signed words are kept with the paper. A change is a new version | Built, tested |
| 1452 | Somebody signs who may not | The paper says doctor or nurse, and the rule is checked on the server | Built, tested |
| 1453 | Somebody works without being in the register | A colleague looks and writes it down. Old looks and ends are shown | Built, tested. The program stops nobody |
| 1454 | Somebody writes down a good look for the own number | Refused as long as a colleague can look. Who works alone is marked as typed by the person | Built, tested |
| 1455 | A look is taken for a proof | The page says that there is no line to the register | Built |
| 1456 | A paper shows the file of another centre | Papers are closed to other centres in the database | Built, tested |
| 1457 | Choosing a first practice opens a country | It opens nothing. The country gate stays as it is | Built, tested |
| 1458 | A made-up paper is given to an office | Its title says made-up example, and the text under it too | Built |
| 1459 | The same paper is signed twice by a second tap | One tap has one key. The second gives the same paper | Built, tested |
| 1460 | A wrong tax stands on all bills of a country | Two people of HQ, with the source. Only from a day to come, and it can be taken out until the day before | Built, tested. An accountant has not looked |
| 1461 | A tax is checked too late, and begins in the middle of a day | It cannot be checked any more when its day has come | Built, tested |
| 1462 | Somebody changes the number, and patients pay a thief | Second person, 24 hours, and a message to everybody who may stop it | Built, tested |
| 1463 | The number is taken off, and a new one typed as if it were the first | A second number is never a first one, also after the end of the old one | Built, tested |
| 1464 | A patient shows an old or made-up message | The desk has to say that it sees the money on the own phone or list. The program cannot see if that is true | Built, tested |
| 1465 | The same code pays two bills | A code that counts already is refused, with the number of the other bill | Built, tested |
| 1466 | Money of the service is taken by somebody of the desk | Each day is compared with the list of the service, and a difference needs words | Built, tested. Only if somebody compares |
| 1467 | The patient pays to a wrong number | The page shows the name that has to appear, and says when to stop | Built |
| 1468 | Somebody of HQ chooses the own company as first vendor | Refused, as with every decision about an own company | Built, tested |
| 1469 | A made-up way to pay comes to the live system | The demo runs only on test systems, and its name says made up | Built |
| 1470 | A new cell works with the rules of another country | It is not set up without its country, and at the end the program says itself where it works | Built, tested |
| 1471 | Health data stands in another country and nobody knows | 16 kinds of data with country, company and contract. The first door stays closed until all are known | Built, tested. The program believes what people write |
| 1472 | Somebody writes a wrong place to get the door open | Another person has to read the contract, and both names stay | Built, tested |
| 1473 | A service is said to be unused, and sends data | It is red as soon as it is switched on at HQ | Built, tested. Not for services of a single centre |
| 1474 | A cell that was broken into sends wrong rules to all others | A signed letter, a check of each part, a person who brings it and another one who compares. Nothing here is changed | Built, tested |
| 1475 | Names of people go from one cell to another with the rules | Only words, days and numbers travel. The other cell is named, not the person | Built, tested |
| 1476 | A phone number, or its mark, goes over a border | Cells of another country are not asked, and get no answer | Built, tested |
| 1477 | An update breaks the rules of a country in all its cells at once | One cell of each country alone, with a day of rest | Built, tested with a made-up hosting |
| 1478 | An update goes round in the middle of a working day | Each cell waits for its own night, if the person who starts it says so | Built, tested with a made-up hosting |
| 1479 | A cell is called ready, and nobody has heard it | A silent cell is named, and the step stays open | Built, tested |
| 1480 | A test has two names, and the wrong one is ordered | One name means only one test in a country. A second person and somebody from a laboratory look at it | Built, tested |
| 1481 | Two tests are taken for the same one | Never by itself. Somebody compares the handbooks, and two tests of one laboratory can never be the same | Built, tested |
| 1482 | Numbers of two laboratories are read as one line | They stand side by side with their own unit and range, and a warning when units differ | Built, tested |
| 1483 | A file puts a result into the wrong file | Matched by the number on the tube, and only when it went to this laboratory with this test. A second person compares with the paper | Built, tested |
| 1484 | A unit is wrong by a factor | No unit, no result. Another way of writing is asked once. Nothing is converted | Built, tested |
| 1485 | A file writes over a value that a doctor has read | It never does. A correction is typed, with a reason | Built, tested |
| 1486 | A dangerous value waits in a file | Whoever reads the file is told at once, and sent to the list | Built, tested |
| 1487 | A file carries names of patients | They are not read and the file is not kept. What we keep is locked | Built, tested |
| 1488 | The month on paper shows who had a careful test | Sums only, and such a test has no name there | Built, tested |
| 1489 | Another cell brings a second test with the same name | It is shown as different, and not taken over | Built, tested |
| 1490 | A false doctor signs up alone and sees patients | Only set-up and made-up patients are open. A person looks up four things first | Built, tested. The check is only as good as the person |
| 1491 | Somebody uses the numbers of a real doctor | We call a number that we found ourselves. After the check, numbers cannot be changed here | Built. The call is work of people |
| 1492 | A new page is open before the check by mistake | A list says what is open. Everything else goes back to the first page | Built, tested |
| 1493 | A practice before the check sends messages or invites strangers | No messages and no team. The jobs of the program see only active centres | Built, tested |
| 1494 | Real patients are typed before the check | No page for patients is open. The practice says on each page that nobody is real | Built, tested |
| 1495 | Thousands of false starts fill the system | A code on the phone, one start for each request, a limit per day, and a limit of the cell | Built, tested |
| 1496 | A doctor gets an invoice that nobody wanted | Without a yes of the owner, beside the price, there is no invoice | Built, tested |
| 1497 | The price changes between reading and yes | The yes is refused, and the page has to be read again | Built, tested |
| 1498 | Files are closed because the free days are over | Nothing closes. HQ calls | Built, tested |
| 1499 | Self sign-up opens on the live system too early | Off at first, only the super admin opens it, and the launch door has to be open | Built, tested |
| 1500 | The name of a patient or colleague leaves a centre with a template | Every word is shown first, the program looks for names, and a person of HQ reads it | Built, tested. An unknown first name is not found by the program |
| 1501 | Something else goes out than what was read | The mark of what was read has to fit | Built, tested |
| 1502 | Bad advice about care spreads to many centres | A registered doctor and a second person of HQ. Own words for care cannot be waved through | Built, tested. No real doctor yet |
| 1503 | A copy changes how a centre works without anybody noticing | It comes as a draft or switched off | Built, tested |
| 1504 | A list that somebody sells or owns is copied | The sender says that it is own work, and HQ looks | Built. Work of people |
| 1505 | Centres are compared or exposed | No name of a centre on the shelf, and nothing under five answers | Built, tested |
| 1506 | One centre rates its own thing up | One answer for each centre with a copy, and nobody can take the own thing | Built, tested |
| 1507 | Something wrong stays in use after we took it out | Whoever has a copy reads why | Built, tested. Only when somebody opens the page |
| 1508 | The shelf is filled with rubbish | At most five of a centre wait, and nothing appears by itself | Built, tested |
| 1509 | Somebody changes a template after it was read | The database refuses it | Built, tested |
| 1510 | A partner learns something about patients | It has no way into a centre. It reads names, steps and its own fee | Built, tested |
| 1511 | A doctor is paid for sending patients, hidden as a fee for the program | The fee is counted only from packages, and the partner confirms it | Built, tested. **A lawyer has not read it** |
| 1512 | A practice does not know that somebody earns with it | It reads it before it sends the request, and on the page Package | Built, tested |
| 1513 | One person of HQ gives a friend a high fee | Two people agree, and the database holds it | Built, tested. Two people together could still do it |
| 1514 | A fee is paid twice | A paper takes only what is on no earlier paper. One lock for papers and invoices | Built, tested |
| 1515 | A fee for an invoice that was taken back | It comes off the next paper by itself | Built, tested. When no paper follows, a person has to ask for the money |
| 1516 | Somebody earns with the own practice | Phones of the team of the partner bring no fee | Built, tested. **A phone of the family is not found** |
| 1517 | One partner reads another one | Every question begins with the partner of the person | Built, tested |
| 1518 | Somebody who has left still reads fees | The person is read at each click | Built, tested |
| 1519 | A vendor changes the earnings of a branch afterwards | A month that is over does not change, and lines are only added | Built, tested. The running month can change, and the branch sees who did it |
| 1520 | Somebody at HQ opens a false cell alone | One prepares, another super admin allows, the database holds it | Built, tested |
| 1521 | The code for a new cell is stolen | Seen once, 24 hours, only the first server, kept as a mark. "New code" and "Take it back" end it | Built, tested. **Who is faster than the right server gets the plan.** Then the right one is refused, and people have to take the plan back |
| 1522 | Somebody guesses codes | 160 bits, ten tries a minute, one answer for wrong, old and used | Built, tested |
| 1523 | The plan is read on its way | Only https on a live system, no redirect | Built, tested |
| 1524 | Keys of the safe travel with the plan | They are never in it. A person types them | Built, tested |
| 1525 | A name or a patient stands in two cells | Own database, users and keys for each. `tools/ten-check.sh` compares | Tested with ten cells and made-up data |
| 1526 | HQ believes a cost that is wrong | Only typed prices, how it is counted stands beside it, "Not known" when none is typed | Built, tested. **No real price is known** |
| 1527 | One cell grows too large and too many centres stop together | Counted with at most 1,000 | Built, tested. It is a count, HQ can still decide otherwise in the settings of the cell |
| 1528 | A tool for programmers writes pages with patients into files | Off everywhere, also on test systems | Built, tested. It was never on by itself on a live system |
| 1529 | A live server does not start after an update because its lists cannot be made | A test makes the lists of addresses, settings and events | Built, tested |
| 1530 | A lesson names a patient or a colleague | The same search as for the library, two ticks, and a person of HQ reads it | Built, tested. **A first name that nobody in the team has is not found** |
| 1531 | A lesson about medicine harms somebody in another centre | Topics about care always need a registered doctor, and nothing is switched on by a lesson | Built, tested |
| 1532 | A lesson is taken as proof | It says if it was counted, for how long, and that it proves nothing about care | Built, tested |
| 1533 | A small number shows how one centre is set | Never fewer than five, the database refuses it, and "others" has no number | Built, tested. Two days compared can show a change of one |
| 1534 | Most have a setting only because we set it so | The page says it | Built, tested |
| 1535 | One person of HQ puts something into all new clinics | A second person agrees, held by the database, and copies are not in use | Built, tested |
| 1536 | A thing is taken off the shelf but stays in a set | It is left out when a clinic takes the set, and HQ sees that it is gone | Built, tested |
| 1537 | A nurse or an outside person opens the library | Abilities, tested for each role that may | Built, tested |
| 1538 | Somebody takes over the phone number of a person who works, and gets the codes | A code alone opens no work: a password, the app or the fingerprint is needed too. HQ and owners need the app or the fingerprint. With a code alone nobody can change a password or connect an app | Built, tested. The very first sign-in still rests on the phone number |
| 1539 | Passwords are guessed, or taken from another service | Ten letters or more, easy ones refused, five tries, the same answer for an unknown number, and a second thing at each new device | Built, tested. We do not compare with lists of stolen passwords yet |
| 1540 | A false page asks for password and code | The fingerprint works only at our address. Password and code can still be tricked out of somebody | Built for the fingerprint. Teach staff to use it |
