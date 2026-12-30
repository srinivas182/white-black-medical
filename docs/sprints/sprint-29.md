# Sprint 29: Second country

Started 30 December 2026. Five parts, each its own pull request. The same platform, with local rules.

**Which country comes second is not decided.** The owner decides it. Until then we build with Testland, a made-up country in which everything is different. No rule, price, holiday or number of a real country is invented.

| Part | What | State |
|---|---|---|
| 1 | Local patient words: new languages, local numbers and holidays, test with patients (role 51) | **Done on our side. No native speaker and no patient has tried a word** |
| 2 | Local clinic rules: local forms, registration check, pilot practice (role 20) | To build |
| 3 | Local money and store: currency and tax, local payment, first distributor (roles 2, 55) | To build |
| 4 | New country cell: data stays in the country, country kit filled, update path (roles 1, 2) | To build |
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
