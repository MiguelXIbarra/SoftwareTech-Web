Set fso = CreateObject("Scripting.FileSystemObject")
Set WshShell = CreateObject("WScript.Shell")

scriptDir = fso.GetParentFolderName(WScript.ScriptFullName)
projectRoot = fso.GetParentFolderName(scriptDir)
artisanPath = fso.BuildPath(projectRoot, "artisan")

phpBin = "php"
If fso.FileExists("C:\xampp\php\php.exe") Then
    phpBin = "C:\xampp\php\php.exe"
End If

WshShell.Run """" & phpBin & """ """ & artisanPath & """ schedule:run", 0, False
