<?php

namespace App\Services;

use App\Models\Event;
use RuntimeException;
use ZipArchive;

class WindowsPrintConnectorService
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    /**
     * Build a pre-configured, self-contained Windows Print Connector ZIP archive
     * for the given event and return [binaryZipContents, downloadFilename].
     *
     * @return array{content: string, filename: string}
     */
    public function buildConnectorZip(Event $event, string $serverUrl, ?string $printerName = null): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to package the Windows Print Connector.');
        }

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $event->code) ?: ('EVT-' . $event->id);
        $resolvedPrinter = trim((string) ($printerName ?? $event->printer_name ?? ''));
        if ($resolvedPrinter === '') {
            $resolvedPrinter = trim((string) $this->settings->get('printer_name', 'POS-80C'));
        }
        if ($resolvedPrinter === '') {
            $resolvedPrinter = 'POS-80C';
        }

        $config = [
            'server_url' => rtrim($serverUrl, '/'),
            'event_code' => (string) $event->code,
            'event_name' => (string) $event->name,
            'agent_key' => $event->ensurePrintAgentKey(),
            'printer_name' => $resolvedPrinter,
            'poll_seconds' => 1,
        ];

        $configJson = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $agentPs1 = $this->buildAgentPowerShellScript();
        $silentVbs = $this->buildSilentVbsScript();
        $uninstallBat = $this->buildUninstallBatchScript($safeCode);
        $installBat = $this->buildSelfContainedInstallerBatch(
            $safeCode,
            (string) $event->name,
            $resolvedPrinter,
            $configJson,
            $agentPs1,
            $silentVbs,
            $uninstallBat
        );

        $tmpZip = tempnam(sys_get_temp_dir(), 'spotpos_connector_');
        if ($tmpZip === false) {
            throw new RuntimeException('Unable to allocate temporary file for connector archive.');
        }

        try {
            $zip = new ZipArchive();
            if ($zip->open($tmpZip, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create Windows Print Connector ZIP archive.');
            }

            $zip->addFromString('Install-and-Start-Printer.bat', $installBat);
            $zip->addFromString('Uninstall-Printer-Agent.bat', $uninstallBat);
            $zip->close();

            $binary = file_get_contents($tmpZip);
            if ($binary === false) {
                throw new RuntimeException('Unable to read generated connector archive.');
            }

            return [
                'content' => $binary,
                'filename' => "SpotPOS-Print-Connector-{$safeCode}.zip",
            ];
        } finally {
            @unlink($tmpZip);
        }
    }

    public function buildAgentPowerShellScript(): string
    {
        return $this->toCrLf(<<<'PS1'
param(
    [Parameter(Mandatory = $true)]
    [string]$ConfigPath
)

$ErrorActionPreference = 'Continue'
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12

if (-not (Test-Path -LiteralPath $ConfigPath)) {
    Write-Error "Missing config file: $ConfigPath"
    exit 1
}

$cfg = Get-Content -LiteralPath $ConfigPath -Raw -Encoding UTF8 | ConvertFrom-Json
$baseUrl = ([string]$cfg.server_url).TrimEnd('/')
$eventCode = [string]$cfg.event_code
$agentKey = [string]$cfg.agent_key
$configuredPrinter = [string]$cfg.printer_name
$pollSeconds = [Math]::Max(1, [int]($cfg.poll_seconds))

if (-not ('SpotPosRawPrinterHelper' -as [type])) {
    Add-Type -TypeDefinition @'
using System;
using System.ComponentModel;
using System.Runtime.InteropServices;

public static class SpotPosRawPrinterHelper
{
    [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
    public class DOCINFOW
    {
        [MarshalAs(UnmanagedType.LPWStr)]
        public string pDocName;
        [MarshalAs(UnmanagedType.LPWStr)]
        public string pOutputFile;
        [MarshalAs(UnmanagedType.LPWStr)]
        public string pDataType;
    }

    [DllImport("winspool.drv", EntryPoint = "OpenPrinterW", SetLastError = true, CharSet = CharSet.Unicode)]
    public static extern bool OpenPrinter(string src, out IntPtr hPrinter, IntPtr pd);

    [DllImport("winspool.drv", EntryPoint = "ClosePrinter", SetLastError = true)]
    public static extern bool ClosePrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "StartDocPrinterW", SetLastError = true, CharSet = CharSet.Unicode)]
    public static extern int StartDocPrinter(IntPtr hPrinter, int level, [In, MarshalAs(UnmanagedType.LPStruct)] DOCINFOW di);

    [DllImport("winspool.drv", EntryPoint = "EndDocPrinter", SetLastError = true)]
    public static extern bool EndDocPrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "StartPagePrinter", SetLastError = true)]
    public static extern bool StartPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "EndPagePrinter", SetLastError = true)]
    public static extern bool EndPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "WritePrinter", SetLastError = true)]
    public static extern bool WritePrinter(IntPtr hPrinter, byte[] pBytes, int dwCount, out int dwWritten);

    private static string FormatWin32Error(string step, string extra, int code)
    {
        string detail = new Win32Exception(code).Message;
        return step + extra + " (Win32 error " + code + ": " + detail + ").";
    }

    public static string SendBytesToPrinter(string printerName, byte[] bytes, string docName)
    {
        IntPtr hPrinter = IntPtr.Zero;
        if (!OpenPrinter(printerName, out hPrinter, IntPtr.Zero))
        {
            return FormatWin32Error("OpenPrinter failed", " for '" + printerName + "'", Marshal.GetLastWin32Error());
        }

        try
        {
            var di = new DOCINFOW
            {
                pDocName = string.IsNullOrEmpty(docName) ? "SpotPOS Receipt" : docName,
                pDataType = "RAW"
            };

            if (StartDocPrinter(hPrinter, 1, di) == 0)
            {
                int err = Marshal.GetLastWin32Error();
                return FormatWin32Error("StartDocPrinter failed", " on '" + printerName + "'", err);
            }

            try
            {
                if (!StartPagePrinter(hPrinter))
                {
                    return FormatWin32Error("StartPagePrinter failed", " on '" + printerName + "'", Marshal.GetLastWin32Error());
                }

                try
                {
                    int written = 0;
                    if (!WritePrinter(hPrinter, bytes, bytes.Length, out written))
                    {
                        return FormatWin32Error("WritePrinter failed", " on '" + printerName + "'", Marshal.GetLastWin32Error());
                    }
                    if (written != bytes.Length)
                    {
                        return "Partial write to printer (" + written + "/" + bytes.Length + " bytes).";
                    }
                }
                finally
                {
                    EndPagePrinter(hPrinter);
                }
            }
            finally
            {
                EndDocPrinter(hPrinter);
            }
        }
        finally
        {
            ClosePrinter(hPrinter);
        }

        return null;
    }
}
'@
}

Add-Type -AssemblyName System.Drawing -ErrorAction SilentlyContinue

function Resolve-TargetPrinter([string]$preferred) {
    $printers = @([System.Drawing.Printing.PrinterSettings]::InstalledPrinters)
    $name = if ($preferred) { $preferred.Trim() } else { '' }

    if ($name -ne '' -and $name -ine 'default') {
        $exact = $printers | Where-Object { $_ -ieq $name } | Select-Object -First 1
        if ($exact) { return [string]$exact }

        $partial = $printers | Where-Object { $_ -like "*$name*" } | Select-Object -First 1
        if ($partial) { return [string]$partial }
    }

    try {
        $defName = (New-Object System.Drawing.Printing.PrinterSettings).PrinterName
        if ($defName -and ($printers -contains $defName)) {
            return [string]$defName
        }
    } catch {}

    $pos = $printers | Where-Object { $_ -like '*POS*' } | Select-Object -First 1
    if ($pos) { return [string]$pos }

    if ($name -ne '' -and $name -ine 'default') {
        return $name
    }

    return ''
}

$agentDir = Split-Path -Parent $ConfigPath
$pidFile = Join-Path $agentDir 'agent.pid'
try { Set-Content -LiteralPath $pidFile -Value ([string]$PID) -Encoding ASCII } catch {}

$logFile = Join-Path $agentDir 'agent.log'
function Write-AgentLog([string]$message) {
    $line = "[$(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')] $message"
    try {
        Add-Content -LiteralPath $logFile -Value $line -Encoding UTF8
        if ((Get-Item -LiteralPath $logFile).Length -gt 524288) {
            $tail = Get-Content -LiteralPath $logFile -Tail 200
            Set-Content -LiteralPath $logFile -Value $tail -Encoding UTF8
        }
    } catch {}
}

$headers = @{
    'Accept' = 'application/json'
    'X-Stall-Print-Key' = $agentKey
}

Write-AgentLog "SpotPOS Print Connector started for [$eventCode] -> $baseUrl (printer: $configuredPrinter)"

while ($true) {
    try {
        $queueUri = "$baseUrl/api/v1/stall-print/queue?event=$([uri]::EscapeDataString($eventCode))"
        $res = Invoke-RestMethod -Uri $queueUri -Method GET -Headers $headers -TimeoutSec 10

        foreach ($job in @($res.jobs)) {
            $label = if ($job.token_number) { $job.token_number } else { $job.order_number }
            $preferred = if ($configuredPrinter.Trim() -ne '') { $configuredPrinter.Trim() } elseif ($job.printer_name) { [string]$job.printer_name } else { '' }
            $targetPrinter = Resolve-TargetPrinter $preferred
            $ackUri = if ($job.ack_url) { [string]$job.ack_url } elseif ($job.id) { "$baseUrl/api/v1/stall-print/jobs/$($job.id)/ack" } else { '' }

            try {
                if ($targetPrinter -eq '') {
                    throw 'No thermal or default Windows printer is configured on this PC.'
                }

                $bytes = [Convert]::FromBase64String([string]$job.payload_base64)
                if ($bytes.Length -eq 0) {
                    throw 'Print payload is empty.'
                }

                $err = [SpotPosRawPrinterHelper]::SendBytesToPrinter($targetPrinter, $bytes, "SpotPOS-$label")
                if ($null -ne $err -and $err -ne '' -and ($err -match '1905|1801')) {
                    $allPrinters = @([System.Drawing.Printing.PrinterSettings]::InstalledPrinters)
                    $candidates = @()
                    $candidates += $allPrinters | Where-Object { $_ -ne $targetPrinter -and $_ -notmatch 'PDF|XPS|OneNote|Fax' -and $_ -like '*POS*' }
                    try {
                        $defAlt = (New-Object System.Drawing.Printing.PrinterSettings).PrinterName
                        if ($defAlt -and $defAlt -ne $targetPrinter -and $defAlt -notmatch 'PDF|XPS|OneNote|Fax') {
                            $candidates += $defAlt
                        }
                    } catch {}
                    foreach ($alt in ($candidates | Select-Object -Unique)) {
                        $altErr = [SpotPosRawPrinterHelper]::SendBytesToPrinter([string]$alt, $bytes, "SpotPOS-$label")
                        if ($null -eq $altErr -or $altErr -eq '') {
                            $targetPrinter = [string]$alt
                            $err = $null
                            break
                        }
                    }
                    if ($null -ne $err -and $err -ne '') {
                        $installedList = if ($allPrinters.Count -gt 0) { ($allPrinters -join ', ') } else { 'none' }
                        $err = "$err Installed printers: $installedList"
                        if ($err.Length -gt 480) {
                            $err = $err.Substring(0, 477) + '...'
                        }
                    }
                }
                if ($null -ne $err -and $err -ne '') {
                    throw $err
                }

                $ackBody = @{ status = 'success'; printer_name = $targetPrinter } | ConvertTo-Json
                Invoke-RestMethod -Uri $ackUri -Method POST -Headers $headers -ContentType 'application/json' -Body $ackBody -TimeoutSec 10 | Out-Null
                Write-AgentLog "Printed $label -> $targetPrinter"
            } catch {
                $errMsg = $_.Exception.Message
                try {
                    $ackBody = @{ status = 'failed'; error_message = $errMsg } | ConvertTo-Json
                    Invoke-RestMethod -Uri $ackUri -Method POST -Headers $headers -ContentType 'application/json' -Body $ackBody -TimeoutSec 10 | Out-Null
                } catch {}
                Write-AgentLog "Failed $label : $errMsg"
            }
        }
    } catch {
        Write-AgentLog "Queue poll error: $($_.Exception.Message)"
    }

    Start-Sleep -Seconds $pollSeconds
}
PS1);
    }

    private function buildSilentVbsScript(): string
    {
        return $this->toCrLf(<<<'VBS'
Option Explicit
Dim shell, fso, baseDir, psScript, cfgPath, cmd
Set shell = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")

baseDir = fso.GetParentFolderName(WScript.ScriptFullName)
psScript = fso.BuildPath(baseDir, "agent.ps1")
cfgPath = fso.BuildPath(baseDir, "config.json")

cmd = "powershell.exe -NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File """ & psScript & """ -ConfigPath """ & cfgPath & """"
shell.Run cmd, 0, False
VBS);
    }

    private function buildUninstallBatchScript(string $safeCode): string
    {
        $stopPs = "\$p = Join-Path \$env:LocalAppData 'SpotPOS\\PrintAgent\\{$safeCode}\\agent.pid'; if (Test-Path -LiteralPath \$p) { \$id = (Get-Content -LiteralPath \$p -ErrorAction SilentlyContinue | Select-Object -First 1); if (\$id -match '^\\d+\$') { Stop-Process -Id ([int]\$id) -Force -ErrorAction SilentlyContinue } }";
        $encodedStop = base64_encode(mb_convert_encoding($stopPs, 'UTF-16LE', 'UTF-8'));

        return $this->toCrLf(<<<BAT
@echo off
title SpotPOS Print Connector - Uninstall ({$safeCode})
echo Stopping SpotPOS Print Connector for {$safeCode}...
powershell.exe -NoProfile -ExecutionPolicy Bypass -EncodedCommand {$encodedStop}
del /q "%AppData%\\Microsoft\\Windows\\Start Menu\\Programs\\Startup\\SpotPOS-Printer-{$safeCode}.lnk" 2>nul
del /q "%UserProfile%\\Desktop\\SpotPOS Printer ({$safeCode}).lnk" 2>nul
if exist "%LocalAppData%\\SpotPOS\\PrintAgent\\{$safeCode}" (
    rmdir /s /q "%LocalAppData%\\SpotPOS\\PrintAgent\\{$safeCode}"
)
echo SpotPOS Print Connector ({$safeCode}) has been stopped and removed.
pause
BAT);
    }

    private function buildSelfContainedInstallerBatch(
        string $safeCode,
        string $eventName,
        string $printerName,
        string $configJson,
        string $agentPs1,
        string $silentVbs,
        string $uninstallBat
    ): string {
        $setupPs1 = $this->buildSetupPowerShellScript(
            $safeCode,
            $eventName,
            $printerName,
            base64_encode($configJson),
            base64_encode($agentPs1),
            base64_encode($silentVbs),
            base64_encode($uninstallBat)
        );

        $setupB64 = base64_encode($setupPs1);
        $payloadLines = array_map(
            static fn (string $chunk): string => '::' . $chunk,
            str_split($setupB64, 100)
        );
        $payloadBlock = implode("\n", $payloadLines);

        return $this->toCrLf(<<<BAT
@echo off
setlocal
title SpotPOS Print Connector Setup ({$safeCode})
set "SPOTPOS_BAT_FILE=%~f0"
echo.
echo ============================================================
echo   SpotPOS Print Connector - Automatic Setup
echo   Event   : {$safeCode}
echo   Printer : {$printerName}
echo ============================================================
echo.
echo Installing and connecting to SpotPOS... Please wait.
echo.

powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "try { \$lines = [System.IO.File]::ReadAllLines(\$env:SPOTPOS_BAT_FILE); \$i = [Array]::IndexOf(\$lines, '::SPOTPOS_PAYLOAD_BEGIN') + 1; \$j = [Array]::IndexOf(\$lines, '::SPOTPOS_PAYLOAD_END') - 1; if (\$i -le 0 -or \$j -lt \$i) { throw 'Installer payload markers missing.' }; \$b64 = ((\$lines[\$i..\$j] | ForEach-Object { if (\$_.StartsWith('::')) { \$_.Substring(2) } else { \$_ } }) -join '').Trim(); \$code = [System.Text.Encoding]::UTF8.GetString([Convert]::FromBase64String(\$b64)); & ([ScriptBlock]::Create(\$code)) } catch { Write-Host ('[ERROR] ' + \$_.Exception.Message) -ForegroundColor Red; exit 1 }"
if errorlevel 1 (
    echo.
    echo [ERROR] Setup encountered a problem. Please check the message above.
    pause
    exit /b 1
)

echo.
pause
exit /b 0

::SPOTPOS_PAYLOAD_BEGIN
{$payloadBlock}
::SPOTPOS_PAYLOAD_END
BAT);
    }

    private function buildSetupPowerShellScript(
        string $safeCode,
        string $eventName,
        string $printerName,
        string $configB64,
        string $agentB64,
        string $vbsB64,
        string $uninstallB64
    ): string {
        $escapedEventName = str_replace("'", "''", $eventName);
        $escapedPrinter = str_replace("'", "''", $printerName);

        return $this->toCrLf(<<<PS1
\$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12

\$installDir = Join-Path \$env:LocalAppData 'SpotPOS\\PrintAgent\\{$safeCode}'
New-Item -ItemType Directory -Path \$installDir -Force | Out-Null

# Stop any previously running agent for this event (via PID lockfile)
\$pidPath = Join-Path \$installDir 'agent.pid'
if (Test-Path -LiteralPath \$pidPath) {
    try {
        \$oldPid = (Get-Content -LiteralPath \$pidPath -ErrorAction SilentlyContinue | Select-Object -First 1).Trim()
        if (\$oldPid -match '^\d+$') {
            Stop-Process -Id ([int]\$oldPid) -Force -ErrorAction SilentlyContinue
        }
    } catch {}
}

\$cfgPath = Join-Path \$installDir 'config.json'
\$psPath = Join-Path \$installDir 'agent.ps1'
\$vbsPath = Join-Path \$installDir 'start-silent.vbs'
\$uninstallPath = Join-Path \$installDir 'uninstall.bat'

[System.IO.File]::WriteAllBytes(\$cfgPath, [Convert]::FromBase64String('{$configB64}'))
[System.IO.File]::WriteAllBytes(\$psPath, [Convert]::FromBase64String('{$agentB64}'))
[System.IO.File]::WriteAllBytes(\$vbsPath, [Convert]::FromBase64String('{$vbsB64}'))
[System.IO.File]::WriteAllBytes(\$uninstallPath, [Convert]::FromBase64String('{$uninstallB64}'))

# Check installed Windows printers via fast .NET API
Add-Type -AssemblyName System.Drawing -ErrorAction SilentlyContinue
\$printers = @([System.Drawing.Printing.PrinterSettings]::InstalledPrinters)
\$preferred = '{$escapedPrinter}'.Trim()
\$matched = \$printers | Where-Object { \$_ -ieq \$preferred -or \$_ -like "*\$preferred*" } | Select-Object -First 1
if (\$matched) {
    Write-Host "[OK] Found Windows printer: \$matched" -ForegroundColor Green
} else {
    Write-Host "[WARN] Printer '\$preferred' was not found on this PC yet." -ForegroundColor Yellow
    if (\$printers.Count -gt 0) {
        Write-Host ("     Installed printers: " + (\$printers -join ', ')) -ForegroundColor Gray
    }
    Write-Host "     If your printer has a different name, rename it to '\$preferred' in Windows Printers or update it in SpotPOS Event settings." -ForegroundColor Gray
}

# Create Desktop shortcut & Windows Startup auto-run shortcut
\$wsh = New-Object -ComObject WScript.Shell
\$desktopDir = [Environment]::GetFolderPath('Desktop')
\$startupDir = [Environment]::GetFolderPath('Startup')

foreach (\$linkPath in @(
    (Join-Path \$desktopDir 'SpotPOS Printer ({$safeCode}).lnk'),
    (Join-Path \$startupDir 'SpotPOS-Printer-{$safeCode}.lnk')
)) {
    try {
        \$sc = \$wsh.CreateShortcut(\$linkPath)
        \$sc.TargetPath = 'wscript.exe'
        \$sc.Arguments = '"' + \$vbsPath + '"'
        \$sc.WorkingDirectory = \$installDir
        \$sc.Description = 'SpotPOS Thermal Print Connector for {$escapedEventName}'
        \$sc.Save()
    } catch {}
}

# Verify connection to server immediately before launching background loop
\$cfg = Get-Content -LiteralPath \$cfgPath -Raw -Encoding UTF8 | ConvertFrom-Json
\$testUri = (\$cfg.server_url.TrimEnd('/')) + '/api/v1/stall-print/queue?event=' + [uri]::EscapeDataString(\$cfg.event_code)
try {
    \$null = Invoke-RestMethod -Uri \$testUri -Method GET -Headers @{ 'Accept' = 'application/json'; 'X-Stall-Print-Key' = \$cfg.agent_key } -TimeoutSec 5
    Write-Host "[OK] Connected to SpotPOS server: \$(\$cfg.server_url)" -ForegroundColor Green
} catch {
    Write-Host "[WARN] Could not reach SpotPOS server right now: \$(\$_.Exception.Message)" -ForegroundColor Yellow
    Write-Host "       The background connector will keep retrying automatically." -ForegroundColor Gray
}

# Launch silent background agent
Start-Process -FilePath 'wscript.exe' -ArgumentList ('"' + \$vbsPath + '"') -WorkingDirectory \$installDir

Write-Host ""
Write-Host "[DONE] SpotPOS Print Connector is now running in the background!" -ForegroundColor Cyan
Write-Host "       - Auto-starts automatically when Windows restarts."
Write-Host "       - Desktop shortcut created: SpotPOS Printer ({$safeCode})"
Write-Host "       - Log file: \$(Join-Path \$installDir 'agent.log')"
Write-Host "       You can safely close this window now."
PS1);
    }

    private function toCrLf(string $text): string
    {
        return str_replace("\n", "\r\n", str_replace("\r\n", "\n", $text));
    }
}
