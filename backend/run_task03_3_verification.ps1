# =====================================================================
# SchoolPlatform TASK 03.3: Interactive Verification Runner (Read-Only)
# Runs catalog audit + 6 connection/denial tests via psql locally
# =====================================================================

$psql = "C:\Program Files\PostgreSQL\18\bin\psql.exe"
$sqlScript = "D:\School_Platform\backend\verify_task03_3.sql"

Write-Host "====================================================================" -ForegroundColor Cyan
Write-Host "TASK 03.3 — PART 1: CATALOG PRIVILEGES & SECURITY AUDIT (Admin)" -ForegroundColor Cyan
Write-Host "====================================================================" -ForegroundColor Cyan
Write-Host "Executing verify_task03_3.sql with 'postgres' role (you will be prompted for postgres password):" -ForegroundColor Yellow
& $psql -h 127.0.0.1 -p 5432 -U postgres -f $sqlScript

Write-Host "`n====================================================================" -ForegroundColor Green
Write-Host "TASK 03.3 — PART 2: TESTING 3 AUTHORIZED CONNECTIONS (Must Succeed)" -ForegroundColor Green
Write-Host "====================================================================" -ForegroundColor Green

Write-Host "`n[Test 1/3] Connecting school_dev_app -> school_platform_dev:" -ForegroundColor Yellow
& $psql -h 127.0.0.1 -p 5432 -U school_dev_app -d school_platform_dev -c "SELECT current_database() AS connected_db, current_user AS authenticated_user;"

Write-Host "`n[Test 2/3] Connecting school_dev_migrator -> school_platform_dev:" -ForegroundColor Yellow
& $psql -h 127.0.0.1 -p 5432 -U school_dev_migrator -d school_platform_dev -c "SELECT current_database() AS connected_db, current_user AS authenticated_user;"

Write-Host "`n[Test 3/3] Connecting school_test_runner -> school_platform_test:" -ForegroundColor Yellow
& $psql -h 127.0.0.1 -p 5432 -U school_test_runner -d school_platform_test -c "SELECT current_database() AS connected_db, current_user AS authenticated_user;"

Write-Host "`n====================================================================" -ForegroundColor Red
Write-Host "TASK 03.3 — PART 3: TESTING 3 DENIED CONNECTIONS (Must Fail with FATAL)" -ForegroundColor Red
Write-Host "====================================================================" -ForegroundColor Red

Write-Host "`n[Denied 1/3] school_dev_app -> school_platform_test (Expected: FATAL permission denied):" -ForegroundColor Yellow
& $psql -h 127.0.0.1 -p 5432 -U school_dev_app -d school_platform_test -c "SELECT 1;"

Write-Host "`n[Denied 2/3] school_test_runner -> school_platform_dev (Expected: FATAL permission denied):" -ForegroundColor Yellow
& $psql -h 127.0.0.1 -p 5432 -U school_test_runner -d school_platform_dev -c "SELECT 1;"

Write-Host "`n[Denied 3/3] school_dev_migrator -> school_platform_test (Expected: FATAL permission denied):" -ForegroundColor Yellow
& $psql -h 127.0.0.1 -p 5432 -U school_dev_migrator -d school_platform_test -c "SELECT 1;"

Write-Host "`n====================================================================" -ForegroundColor Cyan
Write-Host "TASK 03.3 Verification execution finished." -ForegroundColor Cyan
Write-Host "====================================================================" -ForegroundColor Cyan
