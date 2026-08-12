#!/usr/bin/env bash
set -euo pipefail

: "${SCHOOL_DB_PASSWORD:?SCHOOL_DB_PASSWORD is required}"

psql \
  --username "${POSTGRES_USER}" \
  --dbname postgres \
  --set=ON_ERROR_STOP=1 \
  --set=app_password="${SCHOOL_DB_PASSWORD}" <<'SQL'
SELECT format(
    'CREATE ROLE school_app LOGIN PASSWORD %L NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT NOREPLICATION NOBYPASSRLS',
    :'app_password'
)
WHERE NOT EXISTS (
    SELECT 1 FROM pg_roles WHERE rolname = 'school_app'
)
\gexec

ALTER ROLE school_app
    NOSUPERUSER
    NOCREATEDB
    NOCREATEROLE
    NOINHERIT
    NOREPLICATION
    NOBYPASSRLS;

SELECT 'CREATE DATABASE school OWNER school_app'
WHERE NOT EXISTS (
    SELECT 1 FROM pg_database WHERE datname = 'school'
)
\gexec

SELECT 'CREATE DATABASE school_test OWNER school_app'
WHERE NOT EXISTS (
    SELECT 1 FROM pg_database WHERE datname = 'school_test'
)
\gexec
SQL
