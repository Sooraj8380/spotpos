@echo off
REM Headless Windows Background Print Agent for a Remote Stall PC (NO browser needed).
REM Usage: launch-stall-print-agent.bat <SERVER_URL> <EVENT_CODE> <AGENT_KEY> [PRINTER_NAME]
set "SERVER_URL=%~1"
set "EVENT_CODE=%~2"
set "AGENT_KEY=%~3"
set "PRINTER_NAME=%~4"

if "%SERVER_URL%"=="" set /p "SERVER_URL=Enter SpotPOS Server URL (e.g. http://192.168.1.10/spot_pos/public): "
if "%EVENT_CODE%"=="" set /p "EVENT_CODE=Enter Stall Event Code (e.g. EVT-JCGWESLP): "
if "%AGENT_KEY%"=="" set /p "AGENT_KEY=Enter Stall Print Agent Key: "

powershell.exe -NoProfile -ExecutionPolicy Bypass -File "%~dp0stall-print-agent.ps1" -ServerUrl "%SERVER_URL%" -EventCode "%EVENT_CODE%" -AgentKey "%AGENT_KEY%" -PrinterName "%PRINTER_NAME%"
