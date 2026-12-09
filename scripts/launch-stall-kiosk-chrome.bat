@echo off
REM Launch SpotPOS Stall Counter in Chrome with --kiosk-printing enabled
REM so incoming order tokens print silently to the Windows default thermal printer (e.g. POS-80C).
set "URL=%~1"
if "%URL%"=="" set "URL=http://localhost/spot_pos/public/admin/stall/counter"

set "CHROME_EXE="
if exist "%ProgramFiles%\Google\Chrome\Application\chrome.exe" set "CHROME_EXE=%ProgramFiles%\Google\Chrome\Application\chrome.exe"
if "%CHROME_EXE%"=="" if exist "%ProgramFiles(x86)%\Google\Chrome\Application\chrome.exe" set "CHROME_EXE=%ProgramFiles(x86)%\Google\Chrome\Application\chrome.exe"
if "%CHROME_EXE%"=="" if exist "%LocalAppData%\Google\Chrome\Application\chrome.exe" set "CHROME_EXE=%LocalAppData%\Google\Chrome\Application\chrome.exe"

if "%CHROME_EXE%"=="" (
    echo Google Chrome executable was not found in standard paths.
    pause
    exit /b 1
)

echo Launching SpotPOS Silent Auto-Print Chrome (%URL%)...
start "" "%CHROME_EXE%" --kiosk-printing "%URL%"
