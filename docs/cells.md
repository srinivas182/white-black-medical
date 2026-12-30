# Cells

A cell is one whole program with its own database, keys, address and about 1 000 centres. When one breaks, the others go on. Why it is so: `docs/decisions/0003`. How a new program goes round: `docs/updates.md`.

## Is it time for the next one?
HQ, Room and cost: weeks until this cell is full. The person on call gets a message **12 weeks before**, or at 80 percent, whatever comes first.

## A new cell, the short way
HQ, Cells, "The next cells". One super admin prepares it, another one allows it and sees a code once. On the new server:

```
export CELL_ADMIN_USER=…  CELL_ADMIN_PASSWORD=…  CELL_CODE=…
php artisan cell:setup --plan=https://address-of-the-first-cell
```
The code works for 24 hours and for the first server that uses it. That server can start the command again. When the code is too old or another server took it: "New code". The two keys from the safe are still typed in by a person.

## A new cell, word by word
HQ, Cells, "Add a cell", then "Setup". The page has 15 steps. Nine are done by one command on the new server:

```
export CELL_ADMIN_USER=…  CELL_ADMIN_PASSWORD=…  CELL_SECRET=…
php artisan cell:setup za-3 --address=https://… --country=ZA --place="…" --other="za-1|Cape Town 1|https://…" --phone=… --person="…"
```

| Step | What the command does | When it stops |
|---|---|---|
| Server | Looks for the parts of PHP and if the file with the keys can be written | Install what is missing |
| Keys | Makes the key of the program and three passwords **on that server**. They stand only in `.env`, readable for its owner | `PHONE_INDEX_KEY` and `BACKUP_PUBLIC_KEY` have to be typed in from the safe. It never makes them up |
| Country | Writes down in which country it works and where it stands. **It is never guessed and never changes** | `--country` or `--place` is missing, or the program does not know the country yet |
| Database | Makes the database and three users. The user of the program cannot change a table | Name and password of the administrator are wrong. They are not kept |
| Tables | All tables, as `bwm_owner` | |
| First person | The first super admin | `--phone` and `--person` are missing |
| Other cells | Writes down the first cell, with the secret | `CELL_SECRET` is missing. The very first cell has `--alone` |
| Backup | Makes a first one | |
| Look | All tables closed, no centre, no patient, no row where none should be | **Do not use this cell** |

It can be started again at any time: what is there stays. Secrets come from the surroundings of the command, never as a word in it, because those words stay in the history of a server. **Close that window afterwards.**

Six steps belong to people: servers, address, the two keys, **`APP_KEY` into the safe and one restore**, a watch from outside, and the yes of two people. The program rents nothing and pays nothing.

## Try it without a server
`php artisan cell:setup --try`, on a test system: all steps in a new database, a backup that is put back and compared, all steps a second time to see that nothing changes. Then everything is thrown away. It takes about 10 seconds. A test does the same with each change.

It uses the database users of that computer, because users belong to the whole database machine. Three cells that run and get updates: `deploy/practice/cells.sh`.

**A cell with hospitals needs a second site:** `docs/second-site.md`.

## Where does a new centre go?
Cells, and the page "Open a centre", say it with the reason. This cell, as long as it is less than 80 percent full. Then the emptiest other one that works, has a fresh backup, the same country and the same key for phone numbers. When another one is better, a person has to say yes to still open it here. It is opened in the program of the other cell, nothing is moved by itself.

**A cell for one group**, for example a group of hospitals: in the empty cell, HQ, Cells, "Only for one group". Write the name of the group and where the contract is. The other cells hear it within a minute. From then on "Open a centre" asks to which group a centre belongs, sends centres of the group there, and the cell refuses everybody else, also with a yes. It works only while the cell is empty, and it cannot be taken back while centres are inside. The program never moves a centre. Renting servers for it is a decision of the owner.

**No real person goes into a second cell before there is one central list of people.**

## A cell in another country
HQ, Countries, the country, "Its own cell": eight steps, from checked answers to the yes of two people. The page opens nothing.
1. Prepare the country in the first cell: points, papers, tax, ways to pay, and what a lawyer says about the place of data.
2. The technical team brings the country into the program. It comes with an update.
3. Set up the cell with `--country` and `--place`.
4. In the new cell: "Its own cell", "Bring it here". Another person compares it.
5. In the new cell: write down where each kind of data stands. Each line needs a second person.
6. Page Launch of the new cell.

Between cells go numbers each minute, and what two people have checked about a country. Never a name, a patient or a centre. Cells of another country are not asked about phones.
