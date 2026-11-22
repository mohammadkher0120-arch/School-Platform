-- =====================================================================
-- SchoolPlatform TASK 03 — Phase A: Mandatory Read-Only Preflight Audit
-- Strictly READ-ONLY queries to verify PostgreSQL 18 environment on 127.0.0.1:5432
-- =====================================================================

\echo '--- [A2] SERVER IDENTITY & CONNECTION ---'
SELECT
    current_database() AS connected_db,
    current_user AS connected_user,
    inet_server_addr() AS server_addr,
    inet_server_port() AS server_port,
    version() AS server_version;

SELECT name, setting AS data_directory
FROM pg_settings
WHERE name = 'data_directory';

\echo '--- [A3] EXISTING TARGET DATABASES CHECK ---'
SELECT
    datname AS database_name,
    pg_catalog.pg_get_userbyid(datdba) AS database_owner,
    pg_catalog.pg_encoding_to_char(encoding) AS encoding,
    datcollate,
    datctype
FROM pg_database
WHERE datname IN ('school_platform_dev', 'school_platform_test');

\echo '--- [A4] EXISTING TARGET ROLES CHECK ---'
SELECT
    rolname AS role_name,
    rolsuper AS is_superuser,
    rolcreatedb AS can_create_db,
    rolcreaterole AS can_create_role,
    rolcanlogin AS can_login,
    rolinherit AS can_inherit
FROM pg_roles
WHERE rolname IN ('school_dev_app', 'school_dev_migrator', 'school_test_runner');

\echo '--- [A5] DATABASE SECURITY & DEFAULT PRIVILEGES AUDIT ---'
-- Check default public connect privileges on template databases
SELECT datname, datacl
FROM pg_database
WHERE datname IN ('template1', 'postgres');

-- Check public schema default permissions
SELECT nspname, nspacl
FROM pg_namespace
WHERE nspname = 'public';
