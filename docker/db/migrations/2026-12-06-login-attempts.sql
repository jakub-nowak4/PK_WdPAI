-- Reczna migracja istniejacego wolumenu bazy (T-098): tabela nieudanych prob logowania.
-- Nowy, pusty wolumen dostaje ja z 01-schema.sql. Uruchom raz:
--   docker compose exec -T db psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" < docker/db/migrations/2026-12-06-login-attempts.sql
-- (podkatalog migrations/ jest pomijany przez docker-entrypoint-initdb.d)
BEGIN;

CREATE TABLE IF NOT EXISTS login_attempts (
    id         INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    email_hash CHAR(64) NOT NULL,
    ip         INET NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CONSTRAINT login_attempts_email_hash_chk CHECK (email_hash ~ '^[0-9a-f]{64}$')
);
CREATE INDEX IF NOT EXISTS login_attempts_pair_idx    ON login_attempts (email_hash, ip, created_at);
CREATE INDEX IF NOT EXISTS login_attempts_ip_idx      ON login_attempts (ip, created_at);
CREATE INDEX IF NOT EXISTS login_attempts_created_idx ON login_attempts (created_at);

COMMIT;
