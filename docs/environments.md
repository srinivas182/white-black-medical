# Environments

The table is the plan for AWS. Before that a first test system stands on one server of the owner, beside another project: `deploy/test/README.md` (1 January 2027, decided by the owner). Made-up people only.

| | Test | Practice | Live |
|---|---|---|---|
| Purpose | Every merged change | Release check, training, demos | Real centres |
| Data | Made up | Made up | Real, never copied out |
| Outside services | Test keys | Test keys | Live keys, from HQ |
| Papers of patients (`PLATFORM_PAPERS_DISK`) | Own private store | Own private store | Own private store, in the country, with copies |
| Photos in the store (`PLATFORM_SHOP_DISK`) | Own store | Own store | Own store, may lie behind a fast public address |
| Backups (`BACKUP_DISK`) | Own store | Own store | Own store in another account, that nobody can delete from for 35 days |
| Call service | LiveKit in test mode | Own test account | Own account or own server, best in the country. Address with `wss://` |
| Private backup key (`BACKUP_PRIVATE_KEY_FILE`) | Where the restore is tested | Here the restore of live is practised, on a closed server | **Never** |
| Test screens (`PLATFORM_DEMO`) | On, behind a password | On, behind a password | **Off** |
| Way in without a code (`PLATFORM_LOOK_AROUND`) | On this computer only | **Only on the server for looking around**, see `docs/stores` | **Off, and it does not work there** |
| Two people for going live (`PLATFORM_LAUNCH_GATE`) | Off | Off | **On by itself.** Never turn it off |
| Our own addresses (`PLATFORM_HOSTS`) and the load balancer (`TRUSTED_PROXIES`) | Set | Set | **Set. HQ, page Protection, says if not** |
| Cell (`PLATFORM_CELL`, `PLATFORM_CELL_ROOM`, `PLATFORM_CELL_TEST`) | Test cell: `PLATFORM_CELL_TEST=true` | Own cell | One name per cell. **`PHONE_INDEX_KEY` is the same in all cells** |
| Watched from outside | No | No | **A service opens `/pulse` of both sites each minute and rings a phone** |
| Second site (`PLATFORM_SITE`, `PLATFORM_OWN_SITE`, `PLATFORM_OTHER_SITE`) | No | Here the switch is practised | **Yes, see [second-site.md](second-site.md)** |
| Largest file (`upload_max_filesize`, `post_max_size` of PHP, and the load balancer) | 21 MB | 21 MB | **21 MB. Files of X-ray machines are large, PHP takes only 2 MB if nobody says more** |
| Who can release | Automatic after green checks | Lead | Two people |
| Place | AWS Cape Town | AWS Cape Town | AWS Cape Town, two zones |

Steps of a release: see [updates.md](updates.md). Table changes come in two steps (add first, remove in a later release), so going back is always possible. `PLATFORM_VERSION` says which version runs.

The file of a new cell is filled by `php artisan cell:setup`, see `docs/cells.md`.
