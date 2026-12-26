-- Run as a PostgreSQL administrator, once per database. Safe to run again for a second database.
--   psql -v owner_password=... -v app_password=... -v db=bwm -f database/setup/roles.sql
-- The app user cannot change tables and cannot skip row security.
\set ON_ERROR_STOP on
select format('create role bwm_owner login password %L nosuperuser nobypassrls', :'owner_password')
where not exists (select from pg_roles where rolname = 'bwm_owner') \gexec
select format('create role bwm_app login password %L nosuperuser nobypassrls', :'app_password')
where not exists (select from pg_roles where rolname = 'bwm_app') \gexec
create database :"db" owner bwm_owner;
\connect :"db"
revoke create on schema public from public;
grant create, usage on schema public to bwm_owner;
grant usage on schema public to bwm_app;
alter default privileges for role bwm_owner in schema public grant select, insert, update, delete on tables to bwm_app;
alter default privileges for role bwm_owner in schema public grant usage, select on sequences to bwm_app;
-- No machine code made for each question: our questions are short, and making it took ten times as long as the answer
-- (load test of sprint 12: 428 ms with it, 43 ms without).
alter role bwm_app set jit = off;
