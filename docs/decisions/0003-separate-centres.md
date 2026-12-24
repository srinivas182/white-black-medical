# 0003: How centres are kept apart

Status: **waiting for approval**

| | A. Cells, recommended | B. One database per customer |
|---|---|---|
| How | About 1,000 centres share a database. The database itself blocks every row of another centre. Each centre has its own key | Each customer has a full copy |
| Update | About 100 databases at 100,000 centres | 100,000 databases, each can fail |
| Cost of a small GP | Low | High, a full copy for one doctor |
| Restore one centre | Needs our own tested tool | Easy |
| Risk | A mistake in the rule touches many, so every release is tested | A mistake touches one |
| Large hospital groups | Own cell | Own database |

Recommendation: A, with an own cell for hospitals and groups that need it. This differs from the first project rule (B).

**Proven in sprint 0, on test tables:** without a filter in the query, one centre sees only its own rows; with no centre set, nothing; it cannot write, move, change or delete the rows of another. `php artisan separation:check` stops a release when a table is not protected.

This code is useful with both choices, so sprint 1 can start. The choice is needed before the first real centre.

## Cells
A small central directory knows which cell a centre lives in. A cell has its own database, Redis, search, files and workers. Start with one cell, add the second in sprint 13. Updates go to a test cell, then a few centres, then the rest.

## Keys
One main key per environment in AWS KMS. It locks one key per centre. The centre key locks notes, results, ID numbers and files. Deleting a centre key makes its data unreadable, also in backups, once the legal keeping time is over. Keys turn every year. Support staff cannot read them.
