param(
    [Parameter(Mandatory = $true)]
    [string]$ServerUrl,
    [Parameter(Mandatory = $true)]
    [string]$EventCode,
    [Parameter(Mandatory = $true)]
    [string]$AgentKey,
    [string]$PrinterName = '',
    [int]$PollSeconds = 1
)

$ErrorActionPreference = 'Continue'
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12
$baseUrl = $ServerUrl.TrimEnd('/')
$rawPrintScript = Join-Path $PSScriptRoot 'windows-raw-print.ps1'

if (-not (Test-Path -LiteralPath $rawPrintScript)) {
    Write-Error "Missing helper script: $rawPrintScript"
    exit 1
}

Write-Host "SpotPOS Headless Print Agent started for Event [$EventCode]"
Write-Host "Server : $baseUrl"
Write-Host "Printer: $(if ($PrinterName.Trim() -ne '') { $PrinterName } else { 'Windows Default Printer' })"
Write-Host 'Press Ctrl+C to stop.'

$headers = @{
    'Accept' = 'application/json'
    'X-Stall-Print-Key' = $AgentKey
}

while ($true) {
    try {
        $queueUri = "$baseUrl/api/v1/stall-print/queue?event=$([uri]::EscapeDataString($EventCode))"
        $res = Invoke-RestMethod -Uri $queueUri -Method GET -Headers $headers -TimeoutSec 10

        foreach ($job in @($res.jobs)) {
            $label = if ($job.token_number) { $job.token_number } else { $job.order_number }
            $targetPrinter = if ($PrinterName.Trim() -ne '') { $PrinterName.Trim() } elseif ($job.printer_name) { [string]$job.printer_name } else { '' }
            $ackUri = if ($job.ack_url) { [string]$job.ack_url } elseif ($job.id) { "$baseUrl/api/v1/stall-print/jobs/$($job.id)/ack" } else { '' }

            $tmpFile = [System.IO.Path]::GetTempFileName()
            try {
                $bytes = [Convert]::FromBase64String([string]$job.payload_base64)
                [System.IO.File]::WriteAllBytes($tmpFile, $bytes)

                $output = & $rawPrintScript -PrinterName $targetPrinter -PayloadFile $tmpFile -DocName "SpotPOS-$label" 2>&1
                if ($LASTEXITCODE -eq 0) {
                    $okLine = $output | Where-Object { [string]$_ -like 'OK:*' } | Select-Object -First 1
                    $resolvedPrinter = if ($okLine) { ([string]$okLine -replace '^OK:', '').Trim() } else { $targetPrinter }
                    $ackBody = @{ status = 'success'; printer_name = $resolvedPrinter } | ConvertTo-Json
                    Invoke-RestMethod -Uri $ackUri -Method POST -Headers $headers -ContentType 'application/json' -Body $ackBody -TimeoutSec 10 | Out-Null
                    Write-Host "[$(Get-Date -Format 'HH:mm:ss')] Printed $label -> $resolvedPrinter"
                } else {
                    $errMsg = ($output | Out-String).Trim()
                    $ackBody = @{ status = 'failed'; error_message = $errMsg } | ConvertTo-Json
                    Invoke-RestMethod -Uri $ackUri -Method POST -Headers $headers -ContentType 'application/json' -Body $ackBody -TimeoutSec 10 | Out-Null
                    Write-Warning "[$(Get-Date -Format 'HH:mm:ss')] Failed $label : $errMsg"
                }
            } catch {
                $errMsg = $_.Exception.Message
                try {
                    $ackBody = @{ status = 'failed'; error_message = $errMsg } | ConvertTo-Json
                    Invoke-RestMethod -Uri $ackUri -Method POST -Headers $headers -ContentType 'application/json' -Body $ackBody -TimeoutSec 10 | Out-Null
                } catch {}
                Write-Warning "[$(Get-Date -Format 'HH:mm:ss')] Error printing $label : $errMsg"
            } finally {
                Remove-Item -LiteralPath $tmpFile -Force -ErrorAction SilentlyContinue
            }
        }
    } catch {
        Write-Warning "[$(Get-Date -Format 'HH:mm:ss')] Queue poll error: $($_.Exception.Message)"
    }

    Start-Sleep -Seconds ([Math]::Max(1, $PollSeconds))
}
