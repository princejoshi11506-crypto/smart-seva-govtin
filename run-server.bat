@echo off
title Smart Seva Kiosk / Portal (Taluka Seva Sadan, Gujarat)
color 1F

echo =========================================================================
echo    SMART SEVA KIOSK / PORTAL - TALUKA SEVA SADAN (GUJARAT)
echo    સ્માર્ટ સેવા કેન્દ્ર / તાલુકા સેવા સદન (મહેસૂલ & નાગરિક ડિજિટલ સેવાઓ)
echo =========================================================================
echo.
echo Initializing Database and Starting High-Speed Local Server...
echo.

set PHP_EXE=C:\xampp\php\php.exe

if not exist "%PHP_EXE%" (
    where php >nul 2>nul
    if %errorlevel% equ 0 (
        set PHP_EXE=php
    ) else (
        echo [ERROR] PHP was not found at C:\xampp\php\php.exe or in system PATH.
        pause
        exit /b 1
    )
)

echo [OK] Using PHP binary: %PHP_EXE%
echo [OK] Initializing SQLite Database (smart_seva.db)...
"%PHP_EXE%" -r "require 'backend/config/db.php'; Database::getConnection(); echo '[OK] Database ready.' . PHP_EOL;"

echo.
echo Starting Web Server at http://127.0.0.1:8000 ...
echo.
echo =========================================================================
echo  [1] Citizen Self-Service Kiosk:   http://127.0.0.1:8000/public/index.html
echo  [2] Citizen Tracking Portal:      http://127.0.0.1:8000/public/track.html
echo  [3] Govt Operator / Desk Login:   http://127.0.0.1:8000/public/operator.html
echo      (Operator: operator1 / Seva@2026  |  Supervisor: mamlatdar1 / Officer@2026)
echo =========================================================================
echo.
echo Opening Citizen Kiosk in default browser...
start http://127.0.0.1:8000/public/index.html

"%PHP_EXE%" -S 127.0.0.1:8000 router.php
pause
