# Environments

Plan only. Nothing is running yet: an AWS account in the name of the joint venture is needed.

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
| Who can release | Automatic after green checks | Lead | Two people |
| Place | AWS Cape Town | AWS Cape Town | AWS Cape Town, two zones |

Steps of a release: checks green, backup, new tables as `bwm_owner`, `separation:check`, new version for a few centres, health check, all centres. If the health check fails, the old version comes back by itself. Table changes come in two steps (add first, remove in a later release), so going back is always possible.
