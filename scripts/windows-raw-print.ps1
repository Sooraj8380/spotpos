param(
    [string]$PrinterName = '',
    [Parameter(Mandatory = $true)]
    [string]$PayloadFile,
    [string]$DocName = 'SpotPOS Receipt'
)

$ErrorActionPreference = 'Stop'

if (-not (Test-Path -LiteralPath $PayloadFile)) {
    Write-Error "Payload file not found: $PayloadFile"
    exit 2
}

$targetPrinter = $PrinterName.Trim()
if ($targetPrinter -eq '' -or $targetPrinter -ieq 'default') {
    $defaultPrinter = Get-CimInstance Win32_Printer | Where-Object { $_.Default -eq $true } | Select-Object -First 1
    if (-not $defaultPrinter) {
        $defaultPrinter = Get-CimInstance Win32_Printer | Where-Object { $_.Name -like '*POS*' } | Select-Object -First 1
    }
    if (-not $defaultPrinter) {
        Write-Error 'No default Windows printer is configured on this PC.'
        exit 3
    }
    $targetPrinter = [string]$defaultPrinter.Name
}

$bytes = [System.IO.File]::ReadAllBytes($PayloadFile)
if ($bytes.Length -eq 0) {
    Write-Error 'Print payload is empty.'
    exit 4
}

if (-not ('SpotPosRawPrinterHelper' -as [type])) {
    Add-Type -TypeDefinition @'
using System;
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
    public static extern bool StartDocPrinter(IntPtr hPrinter, int level, [In, MarshalAs(UnmanagedType.LPStruct)] DOCINFOW di);

    [DllImport("winspool.drv", EntryPoint = "EndDocPrinter", SetLastError = true)]
    public static extern bool EndDocPrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "StartPagePrinter", SetLastError = true)]
    public static extern bool StartPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "EndPagePrinter", SetLastError = true)]
    public static extern bool EndPagePrinter(IntPtr hPrinter);

    [DllImport("winspool.drv", EntryPoint = "WritePrinter", SetLastError = true)]
    public static extern bool WritePrinter(IntPtr hPrinter, byte[] pBytes, int dwCount, out int dwWritten);

    public static string SendBytesToPrinter(string printerName, byte[] bytes, string docName)
    {
        IntPtr hPrinter = IntPtr.Zero;
        if (!OpenPrinter(printerName, out hPrinter, IntPtr.Zero))
        {
            return "OpenPrinter failed for '" + printerName + "' (Win32 error " + Marshal.GetLastWin32Error() + ").";
        }

        try
        {
            var di = new DOCINFOW
            {
                pDocName = string.IsNullOrEmpty(docName) ? "SpotPOS Receipt" : docName,
                pDataType = "RAW"
            };

            if (!StartDocPrinter(hPrinter, 1, di))
            {
                return "StartDocPrinter failed (Win32 error " + Marshal.GetLastWin32Error() + ").";
            }

            try
            {
                if (!StartPagePrinter(hPrinter))
                {
                    return "StartPagePrinter failed (Win32 error " + Marshal.GetLastWin32Error() + ").";
                }

                try
                {
                    int written = 0;
                    if (!WritePrinter(hPrinter, bytes, bytes.Length, out written))
                    {
                        return "WritePrinter failed (Win32 error " + Marshal.GetLastWin32Error() + ").";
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

$err = [SpotPosRawPrinterHelper]::SendBytesToPrinter($targetPrinter, $bytes, $DocName)
if ($null -ne $err -and $err -ne '') {
    Write-Error $err
    exit 5
}

Write-Output "OK:$targetPrinter"
exit 0
