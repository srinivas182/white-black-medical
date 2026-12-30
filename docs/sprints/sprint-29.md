# Sprint 29: Second country

Started 30 December 2026. Five parts, each its own pull request. The same platform, with local rules.

**Which country comes second is not decided.** The owner decides it. Until then we build with Testland, a made-up country in which everything is different. No rule, price, holiday or number of a real country is invented.

| Part | What | State |
|---|---|---|
| 1 | Local patient words: new languages, local numbers and holidays, test with patients (role 51) | **Done on our side. No native speaker and no patient has tried a word** |
| 2 | Local clinic rules: local forms, registration check, pilot practice (role 20) | **Done on our side. No paper of a real country is in it, and there is no line to any council** |
| 3 | Local money and store: currency and tax, local payment, first distributor (roles 2, 55) | **Done on our side. No tax, way to pay or vendor of a real second country is in it, and we are connected to no payment service** |
| 4 | New country cell: data stays in the country, country kit filled, update path (roles 1, 2) | **Done on our side. No server is rented in any country, and no lawyer has said where data may stand** |
| 5 | Local laboratories: local test names, outside laboratories, reports (role 35) | To build |

**Finished when** (sprint plan): a practice in the second country has its first visit. **From others:** the country, and people who live and work there.

# Part 1 (29A): local patient words

Languages with a check by native speakers (12A), the country file and the list of 26 points for a country (16) were there. A new language needed a new program, each country offered the languages of South Africa, a one-time holiday was not possible, and nobody could see if a right text is also a clear one.

## Plan and decisions, part 1

1. **Each country offers its own languages.** South Africa offers isiZulu, isiXhosa and Afrikaans. Another country does not.
2. **HQ adds a language without a new program.** It begins empty. Patients can choose it when native speakers have read all texts of the first pages, as before.
3. **Languages from right to left are refused** with a clear message. Our pages cannot do that yet.
4. **Free days that are not each year:** an election, or a feast that follows the moon. One person types the day with its source, another one checks it. Before that it does not count. The database refuses the same person twice.
5. **A patient who books reads that a day is a public holiday,** and that the free times still count. The centre decides if it is open.
6. **"Is a text not clear?"** stands on each page of a patient on the website. The patient taps the text and one of three reasons. **Kept without the person, and only with the day.** No free words, because somebody could write about an illness there.
7. **Try the words with people:** somebody of HQ sits down with a person, shows one text, and asks what it says. While the person reads, nothing else stands on the page.
8. **A text that changes begins again.** Old answers do not count for new words.
9. **Never a text that no native speaker has read,** not even for a try. On test systems the first tries are shown, as before.
10. **No limit from us** when a text is good enough. The numbers are shown, a person decides.
11. **Testland has a made-up language:** English with other letters, and longer. What stands there in plain English does not go through our list.

Switch: `word-trials` for the button of the patients. Tables: `added_languages`, `extra_free_days`, `word_doubts`, `word_tries`. Test system: `demo:languages --trials`.

## Limits, part 1

- The button "Is a text not clear?" is on the website. It is not in the patient app.
- Days are written in the order of English. Day and month have the words of the language.
- The name of a day that HQ types is shown as typed, in one language.
- The diary of a centre does not close by itself on a free day.
- A language that HQ adds has no draft from us. It begins with zero texts.
- English texts stand in the program. When one is not clear, the technical team has to change it.

## Not proven, part 1

- **No native speaker has read one word, and no patient has tried one.** This is the same as after sprint 12.
- Whether patients use the button.
- Whether a person of HQ keeps quiet while somebody reads.

## What we read, part 1

- [Study in South Africa](https://link.springer.com/doi/10.1186/s12889-018-5499-1): 50 people were asked about translated words. Nobody understood some of the technical ones.
- [Consent in South African clinics](https://www.ncbi.nlm.nih.gov/pmc/articles/PMC10823893/): women were asked in five languages what a text means. A right translation was not enough.
- [University of Michigan](https://ihpi.umich.edu/news-events/news/language-barriers-health-care-have-fallen-not-online-study-shows): 29 of 100 hospitals offer their patient page only in English.
- **Still far ahead of us:** these teams have really sat down with people.

## Plan and decisions, part 2

1. **A paper is written at HQ, without a programmer.** Title, who signs, where the official paper stands, and up to a list of questions of five kinds.
2. **Nobody brings a paper into use alone.** One person of HQ writes it. A second person types who works in that country and has read it. Until then no centre sees it.
3. **A paper in use is never changed.** A change is a new version, and it needs a reader again. Signed papers keep the words they were signed with.
4. **The doctor signs, or the nurse, as the paper says.** Name, number at the council and time stand under it. When no number is known, the paper says so. A wrong paper is taken back with a reason. It stays to be read.
5. **The number at the council is looked up by a colleague.** The colleague writes down what stood there, how it was looked up, and until when it is valid. It is a record of a look, not a proof.
6. **A doctor who works alone may write down the own number.** Nobody else is there to look. The page then says "Typed by the person".
7. **The program stops nobody from working.** "Not in the register" is shown to the leaders. What happens then is decided by the centre.
8. **One first practice per country.** HQ chooses it. It then stands in the list for closer care of sprint 28. Choosing opens no country and no function.
9. **What is closed in the country is shown to the centre,** in plain words, instead of a button that does not work.

## Limits, part 2

- There is no line to the register of any council. A person looks and types.
- Nobody gets a message when a number ends soon. It stands on the page.
- A paper has no official layout, no stamp and no picture. It prints in our own layout.
- Papers are on the website, not in the care app. The patient does not see them in the patient app.
- HQ does not see who is in the register and who is not.

## Not proven, part 2

- **No real paper of any country is in the program.** The one in the pictures is made up, and says so.
- Whether an office accepts a paper in our layout. A person in that country has to ask.
- **No practice outside South Africa has used it.** The second country is not chosen yet.

## What we read, part 2

- [Kenya's medical council](https://kmpdc.go.ke/) and [The Star](https://www.the-star.co.ke/news/2023-05-08-how-to-verify-license-status-of-medics-hospitals-via-short-code): anybody can look up a doctor online or by SMS.
- [OpenMRS](https://pmc.ncbi.nlm.nih.gov/articles/PMC1839638): forms are data, and people who do not program can make them.
- [RLDatix](https://www.healthcareittoday.com/2025/09/09/think-youre-ready-to-scale-globally-read-this-first/): works with local teams before it begins in a country.
- [JMIR 2026](https://medinform.jmir.org/2026/1/e104603/PDF): many systems stop after the trial.
- **Still far ahead of us:** OpenMRS has been used in many countries for years.

## Plan and decisions, part 3

1. **A tax changes without a new program.** One person of HQ types the rate, the first day and the source. A second person looks at the source. Only from tomorrow on, never for today: bills of today are written already.
2. **It can be taken out until the day before.** South Africa took a new VAT rate back a week before it began, in April 2025. What has begun stays, because bills stand on it.
3. **A price stays as it is.** The tax is inside. The page tells the centre early what it keeps of a price before and after.
4. **HQ writes how people pay in a country.** The name, what the number of a shop is called, and what the code of a payment is called. Somebody who pays like this reads it first, typed by a second person.
5. **The centre types its own number.** The money goes straight there. We are not connected, hold nothing and take nothing.
6. **Another number needs a second person and 24 hours,** the rule of the bank account (decision 0002). Who is alone waits 72 hours. Taking a number off and typing a new one is no way around it.
7. **A payment needs its code and a look at the own phone or list.** The same code cannot be written down twice, unless the first one was undone.
8. **It is kept as a transfer, with a second note beside it.** So the program before this one can still read each bill. It is not looked for at the bank.
9. **Each day is compared with the list of the service.** When it is not the same, words are needed.
10. **One first vendor per country.** The program sees seven points by itself, and people ask for four more: import, repair, spare parts, and who shows how it works. Choosing opens nothing.
11. **Repaired on the way:** four pages wrote an R in front of money, also in a country with other money.

## Limits, part 3

- Nothing comes by itself: no message from a payment service arrives here. A person types the code.
- The care app cannot write down such a payment, and the patient app does not show the number. Both are on the website.
- Money that moves from the payment service to the bank is not matched with the bank file.
- Money goes back by hand, at the service or by transfer.
- One rate per country and day. A country with two or three rates needs more work.
- For care before the day and a bill after it, the tax of the bill counts. An accountant has to say if that is right.
- HQ sees up to 200 vendors to choose from, the newest ones.

## Not proven, part 3

- **No real second country.** Demo Pay and the tax of February in the pictures are made up, and say so.
- No accountant has looked at the way a change of tax is done.
- No centre has compared a real list of a real service.
- No vendor has answered the four questions.

## What we read, part 3

- [EY on the VAT of South Africa](https://globaltaxnews.ey.com/news/2025-0943-south-african-vat-rate-increase-reversed-vat-rate-to-remain-at-15-percent-from-1-may-2025) and [the tax office](https://www.sars.gov.za/media-release/practical-implication-on-finance-ministers-decision-to-reverse-vat/): the new rate was taken back a week before its day.
- [USENIX Security 2026, Rwanda](https://www.usenix.org/conference/usenixsecurity26/presentation/adewusi): shops often look at the phone of the customer, not at their own.
- [A hospital in Rwanda](https://formative.jmir.org/2026/1/e107597/PDF): OpenClinic GA is connected to mobile money there.
- [Hospitals with NEST360](https://jogh.org/wp-content/uploads/2026/09/jogh-16-04270n.pdf): few spare parts lay in the workshops, also after years of help.
- **Still far ahead of us:** the hospital in Rwanda has a real connection, and we have none.

## Plan and decisions, part 4

1. **A cell knows its country from the first minute.** Before, the command for a new cell never asked. Every new cell would have worked as if it were in South Africa. Now it stops without `--country` and `--place`, with a country that the program does not know, and with a made-up one.
2. **Where data stands is a list, not a promise.** 16 kinds of data, from the servers to the messages. For each one: which country, which company, which contract. A second person reads the contract.
3. **The law is written down by two people, from a letter of a lawyer.** Three answers: it has to stay, it may leave with conditions, it may stand elsewhere. We never fill it in.
4. **What is against the rule is red and comes first.** So is a service that is "not used" and switched on.
5. **What two people have checked in one cell can be brought to another one.** Points, free days, taxes, papers, ways to pay, and the rule. One person brings it, another one compares. What is there already is never changed. No name of a person travels.
6. **Not even the mark of a phone number crosses a border.** A cell asks only cells of its own country if somebody works there.
7. **The door of the first centre has two more checks:** every point of the country is checked, and the places of data are known. This counts for South Africa too.
8. **Updates try each country first in one cell.** One cell of a new country is never the first live one. With `--night 1-5` each cell waits for its own night.
9. **A silent cell is never called ready.**

## Limits, part 4

- The list says what people have written. The program cannot see where a company really keeps data.
- Services that a centre connects by itself, such as online payment, are not seen here. The list asks for them, and a person has to know.
- Translated words do not travel with the rest yet. Each cell has them checked again.
- A tax that has begun already is not taken into a cell with centres.
- An older cell does not say if it knows the same. The page says so.
- A doctor who works in two countries signs in at two addresses.
- The tool for the real hosting is still to write, as since sprint 7.

## Not proven, part 4

- **No server stands in any country,** and no update has gone over a border.
- **No lawyer has said where data may stand,** also not for South Africa.
- Whether 16 kinds of data are all of them. A lawyer and the person for data protection have to look.

**Tried on 30 December 2026** with `deploy/practice/cells.sh`: two running programs, each with its own database. A tax and a rule, checked in the first one, were brought into the second one over the network. Afterwards both had the same mark. Both ran on one computer.

## What we read, part 4

This is reading, not legal advice.

- [PwC Rwanda, June 2026](https://www.pwc.com/rw/en/assets/pdf/data-protection-in-rwand.pdf): keeping personal data in the country is the starting point there.
- [Chambers, Nigeria](https://chambers.com/articles/data-localisation-in-nigeria-separating-myth-from-reality): no single law there keeps all data inside, it depends on the kind.
- [CIPESA, June 2026](https://cipesa.org/wp-content/files/briefs/Towards_Regulation_of_App-Based_Health_Data_in_Africa_1.pdf): some countries move towards keeping health data at home.
- [HIT Consultant](https://hitconsultant.net/?p=93599): most buyers outside America ask first where the data stands.
- [KLAS, in Healthcare IT News](https://www.healthcareitnews.com/news/epic-cerner-and-others-moving-expanding-global-ehr-market-says-klas): customers of the large vendors tell of late starts and trouble with editions for one country.
- **Still far ahead of us:** the large vendors really run in many countries.
