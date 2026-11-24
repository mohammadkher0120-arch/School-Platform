-- =====================================================================
-- SchoolPlatform TASK 03.3: Verification Suite (Strictly Read-Only)
-- Database ownership, role attributes, effective privileges, and schema isolation
-- =====================================================================

\echo '=== 1. DATABASE EXISTENCE AND OWNERSHIP ==='
SELECT
    d.datname AS database_name,
    pg_catalog.pg_get_userbyid(d.datdba) AS owner_name,
    pg_catalog.pg_encoding_to_char(d.encoding) AS encoding,
    d.datcollate AS collation,
    d.datctype AS ctype,
    d.datacl AS raw_database_acl
FROM pg_database d
WHERE d.datname IN ('school_platform_dev', 'school_platform_test')
ORDER BY d.datname;

\echo '=== 2. ROLE ATTRIBUTES AND RESTRICTIONS ==='
SELECT
    rolname,
    rolcanlogin AS can_login,
    rolsuper AS is_superuser,
    rolcreaterole AS can_create_role,
    rolcreatedb AS can_create_db,
    rolreplication AS can_replicate,
    rolbypassrls AS bypass_rls
FROM pg_roles
WHERE rolname IN ('school_dev_app', 'school_dev_migrator', 'school_test_runner')
ORDER BY rolname;

\echo '=== 3. EFFECTIVE DATABASE CONNECT & CREATE PRIVILEGES ==='
SELECT
    d.datname AS database_name,
    r.rolname AS role_name,
    has_database_privilege(r.rolname, d.datname, 'CONNECT') AS can_connect,
    has_database_privilege(r.rolname, d.datname, 'CREATE') AS can_create,
    has_database_privilege(r.rolname, d.datname, 'TEMPORARY') AS can_temp
FROM pg_database d
CROSS JOIN (
    SELECT 'school_dev_app' AS rolname
    UNION ALL SELECT 'school_dev_migrator'
    UNION ALL SELECT 'school_test_runner'
    UNION ALL SELECT 'public'
) r
WHERE d.datname IN ('school_platform_dev', 'school_platform_test')
ORDER BY d.datname, r.rolname;

\c school_platform_dev

\echo '=== 4. DEV DATABASE: ACTIVE DB & PUBLIC SCHEMA OWNERSHIP ==='
SELECT current_database() AS active_database, current_user AS active_user;

SELECT
    n.nspname AS schema_name,
    pg_catalog.pg_get_userbyid(n.nspowner) AS schema_owner,
    n.nspacl AS raw_schema_acl
FROM pg_namespace n
WHERE n.nspname = 'public';

\echo '=== 5. DEV DATABASE: EFFECTIVE SCHEMA PRIVILEGES ==='
SELECT
    r.rolname,
    has_schema_privilege(r.rolname, 'public', 'USAGE') AS can_usage,
    has_schema_privilege(r.rolname, 'public', 'CREATE') AS can_create
FROM (
    SELECT 'school_dev_app' AS rolname
    UNION ALL SELECT 'school_dev_migrator'
    UNION ALL SELECT 'school_test_runner'
    UNION ALL SELECT 'public'
) r;

\echo '=== 6. DEV DATABASE: DEFAULT PRIVILEGES (pg_default_acl) ==='
SELECT
    pg_catalog.pg_get_userbyid(d.defaclrole) AS grantor_role,
    n.nspname AS schema_name,
    d.defaclobjtype AS object_type,
    d.defaclacl AS default_acl
FROM pg_default_acl d
LEFT JOIN pg_namespace n ON n.oid = d.defaclnamespace
ORDER BY d.defaclobjtype;

\c school_platform_test

\echo '=== 7. TEST DATABASE: ACTIVE DB & PUBLIC SCHEMA OWNERSHIP ==='
SELECT current_database() AS active_database, current_user AS active_user;

SELECT
    n.nspname AS schema_name,
    pg_catalog.pg_get_userbyid(n.nspowner) AS schema_owner,
    n.nspacl AS raw_schema_acl
FROM pg_namespace n
WHERE n.nspname = 'public';

\echo '=== 8. TEST DATABASE: EFFECTIVE SCHEMA PRIVILEGES ==='
SELECT
    r.rolname,
    has_schema_privilege(r.rolname, 'public', 'USAGE') AS can_usage,
    has_schema_privilege(r.rolname, 'public', 'CREATE') AS can_create
FROM (
    SELECT 'school_dev_app' AS rolname
    UNION ALL SELECT 'school_dev_migrator'
    UNION ALL SELECT 'school_test_runner'
    UNION ALL SELECT 'public'
) r;
