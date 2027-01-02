# Sprint 33: Ask me, leads, and AI on the website

Asked by the owner on 2 January 2027: a helper in all places, each role gets answers from its own data, few tokens, booking on the website, and HQ goes from the question to the order.

## 33A: Ask me (built, 2 January 2027)
**What the leaders do.** A chat window on the website sends each question to an AI or a call centre. Their gaps: it costs with every question, invents answers, and inside the program it knows nothing about the day of the person.

**What we built, in this order for each question**
1. **Own numbers.** "How many people wait now?", "What is unpaid?", "When is my next visit?" are counted by our own program, each behind the same right as its page. No names of patients, and nothing leaves our system.
2. **Written answers.** From `packages/domain/help.json`, and what HQ adds under **Questions**.
3. **A person.** Inside through Help, on the website through a call.

So no question costs anything. Words that nobody could answer are counted for HQ without numbers, without words about illness and without who asked. HQ writes the answer once, a second person agrees, and everybody has it.

**On the website** the same button gives answers, the price for this very place, and a talk with a day and a time.

## 33B: leads (built, 2 January 2027)
- **Leads** at HQ: new, talking, seen it, has the price, order made, customer, not now (with a reason). Who looks after it, what was said, and the day of the next step.
- HQ sets on which days and at which times it can call, and how many at once. A taken time is gone for others.
- One number is one open lead. The page says the same to everybody, so nobody finds out who has asked before.
- **They said yes** makes a request to join with everything that is known. The usual three checks open the centre, and then the lead is a customer by itself. An agent stays with it.
- Name, phone number and notes are encrypted.

**Our score:** Ask me 9.1, leads 9.2. **Not proven:** nobody from sales has worked with it for a week, and we do not know yet which questions doctors really ask.

## 33C: AI on the public website (built, 2 January 2027, off until HQ types a key)
**What the leaders do.** Every question goes to a large model, with the whole talk each time. Their gaps: cost with every line, invented prices, and the visitor does not know that a computer writes.

**What we built**
- Only the last step, when no written answer fits, and only on the public website. Inside the program nothing of it exists.
- It reads our public website, our answers and the prices of today. Nothing of the visitor: numbers and addresses are taken out first, and words about illness are never sent.
- **Few tokens:** the smallest Claude model (Haiku 5.5), the long part is kept by the service between questions, the same question is paid once, 60 words at most, and HQ sets the most questions in a month (1000 without a number).
- **No invented numbers.** Every number in an answer has to stand in our own words. Otherwise a person helps. No links.
- The page says that a computer wrote it. HQ reads all questions and answers under **Questions** and can write its own, which comes first from then on.
- HQ enters the key under Integrations, where it is tested and stored encrypted.

**What it costs:** by the price list of 2 January 2027, at most about 0.2 US cents for each new question, and less when many ask at the same time. Please check the price at the service before the contract.
**Score (our own): 9.1. Not proven:** it was tested only against made-up answers of the service. With a real key we have to ask it 50 questions and read each answer before visitors see it.
