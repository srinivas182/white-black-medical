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

## 33C: AI on the public website (next)
Only for questions that the written answers do not cover, and only with our website, prices and answers as knowledge. HQ enters the key under Integrations. Off until then. A limit for each visitor and for each month. **No AI reads data of patients or centres** before a health lawyer has agreed.
