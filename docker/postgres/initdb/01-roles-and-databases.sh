#!/bin/sh
# Crea los roles y bases de Hyper MiniMarket. Se ejecuta una sola vez, al inicializar el volumen de PostgreSQL.
# (Mismo esquema que multifarma y gestion_edu.)
#
# mini_owner     dueño del esquema; solo migraciones y seeders (./mini lo usa para migrate, db:seed y tests).
# mini_app       conexión de la aplicación; NOBYPASSRLS: quedará sujeta a Row-Level Security (Fase 2).
# mini_platform  tareas de plataforma que recorren todos los minimarkets; BYPASSRLS. Nunca en peticiones de un tenant.
#
# MINI_DATABASES: desarrollo/CI "minimarket minimarket_testing"; producción "minimarket".
set -e

databases="${MINI_DATABASES:-minimarket minimarket_testing}"

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres \
    -v owner_password="$MINI_OWNER_PASSWORD" \
    -v app_password="$MINI_APP_PASSWORD" \
    -v platform_password="$MINI_PLATFORM_PASSWORD" <<'EOSQL'
CREATE ROLE mini_owner LOGIN CREATEDB NOSUPERUSER NOBYPASSRLS PASSWORD :'owner_password';
CREATE ROLE mini_app LOGIN NOSUPERUSER NOBYPASSRLS PASSWORD :'app_password';
CREATE ROLE mini_platform LOGIN NOSUPERUSER BYPASSRLS PASSWORD :'platform_password';
EOSQL

for database in $databases; do
psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname postgres -c "CREATE DATABASE \"$database\" OWNER mini_owner"

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$database" <<'EOSQL'
-- Las extensiones requieren superusuario: se crean aquí y no en migraciones.
CREATE EXTENSION IF NOT EXISTS pg_trgm;   -- búsqueda por similitud (nombre de producto)
CREATE EXTENSION IF NOT EXISTS unaccent;  -- búsqueda sin tildes

ALTER SCHEMA public OWNER TO mini_owner;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO mini_app, mini_platform;

ALTER DEFAULT PRIVILEGES FOR ROLE mini_owner IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO mini_app, mini_platform;
ALTER DEFAULT PRIVILEGES FOR ROLE mini_owner IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO mini_app, mini_platform;
EOSQL
done
