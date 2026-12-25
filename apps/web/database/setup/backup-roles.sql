-- Run as a PostgreSQL administrator.
--   psql -v backup_password=... -v restore_password=... -f database/setup/backup-roles.sql
-- bwm_backup reads everything, also past row security: otherwise a backup would be silently empty. It can change nothing.
-- bwm_restore is only for the server where the restore is practised, never for the live one.
\set ON_ERROR_STOP on
select format('create role bwm_backup login password %L nosuperuser bypassrls', :'backup_password')
where not exists (select from pg_roles where rolname = 'bwm_backup') \gexec
grant pg_read_all_data to bwm_backup;
alter role bwm_backup set default_transaction_read_only = on;
select format('create role bwm_restore login password %L nosuperuser bypassrls createdb', :'restore_password')
where not exists (select from pg_roles where rolname = 'bwm_restore') \gexec
