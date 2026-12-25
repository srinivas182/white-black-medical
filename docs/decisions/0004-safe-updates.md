# 0004: How an update reaches the centres

Status: chosen 25 December 2026, follows from [0003](0003-separate-centres.md)

**The question.** We want "a few centres first". But about 1,000 centres share one cell, so they share one program and the same tables. A new program can only come for a whole cell.

**Decision: two layers.**

| | Program | New function |
|---|---|---|
| Goes from | cell to cell | centre to centre |
| First | test cell, then one live cell | 1 to 10 centres that said yes |
| Then | 10%, 50%, all cells | 10%, 50%, all centres |
| Going back | the old version comes back, minutes | the switch goes off, from the next page on |
| Who goes on | the tool, after checks and a day of rest | a person of HQ |
| Holds | repairs, new tables, new functions that are still **off** | what people see and do |

So a new program should change nothing that people notice. What they notice comes later, with the switch.

**What makes going back possible**
1. Tables only get more. The old program must live with the new tables. `release:check before` reads each change and says no. CI runs all tests of the old program on the new tables.
2. What somebody typed with the new function must be readable without it. Each update says in `back` what happens to it.
3. We never undo tables after people have worked with them. What is not needed is removed in a later release.

**Not chosen**
- An own program for each centre: 100,000 programs to look after (see 0003, B).
- A bought service for switches: one more company that must work, and one more contract. Our rule is about 200 lines. When we need real statistics, we look again.
- Everything automatic: the computer sees errors, not that a doctor does not understand a page.

**Price of this choice.** For some weeks both ways are in the code. After "finished", the old way and the switch have to be removed in the next release.
