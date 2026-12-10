' Silent background launcher for SpotPOS Direct Thermal Print Agent (NO browser / NO kiosk / NO console window).
' Usage:
'   wscript.exe "scripts\start-stall-print-agent-silent.vbs" "https://relaxplzz.com/Crocodile" "EVT-JCGWESLP" "<AGENT_KEY>" "POS-80C"

Option Explicit

Dim shell, fso, scriptDir, psScript, serverUrl, eventCode, agentKey, printerName, cmd
Set shell = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")

scriptDir = fso.GetParentFolderName(WScript.ScriptFullName)
psScript = fso.BuildPath(scriptDir, "stall-print-agent.ps1")

If WScript.Arguments.Count < 3 Then
    MsgBox "Usage: wscript.exe start-stall-print-agent-silent.vbs <SERVER_URL> <EVENT_CODE> <AGENT_KEY> [PRINTER_NAME]", vbExclamation, "SpotPOS Direct Print Agent"
    WScript.Quit 1
End If

serverUrl = WScript.Arguments(0)
eventCode = WScript.Arguments(1)
agentKey = WScript.Arguments(2)
printerName = ""
If WScript.Arguments.Count >= 4 Then
    printerName = WScript.Arguments(3)
End If

cmd = "powershell.exe -NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File """ & psScript & """ -ServerUrl """ & serverUrl & """ -EventCode """ & eventCode & """ -AgentKey """ & agentKey & """"
If Trim(printerName) <> "" Then
    cmd = cmd & " -PrinterName """ & printerName & """"
End If

shell.Run cmd, 0, False
