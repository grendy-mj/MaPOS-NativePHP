; Inno Setup Script for MaPOS Desktop (NativePHP / Electron Edition)
#define MyAppName "MaPOS"
#define MyAppVersion "1.1.2"
#define MyAppPublisher "Grendot"
#define MyAppExeName "mapos.exe"

[Setup]
AppId={{E5B2C3D4-A1B2-4C3D-8E9F-0123456789AB}
AppName={#MyAppName}
AppVersion={#MyAppVersion}
AppPublisher={#MyAppPublisher}
DefaultDirName={localappdata}\Programs\{#MyAppName}
DefaultGroupName={#MyAppName}
DisableProgramGroupPage=yes
OutputDir=dist-inno
OutputBaseFilename=MaPOS-Setup-v{#MyAppVersion}
SetupIconFile=public\favicon.ico
UninstallDisplayIcon={app}\{#MyAppExeName}
Compression=lzma2/ultra64
SolidCompression=yes
WizardStyle=modern
PrivilegesRequired=lowest
CloseApplications=force
RestartApplications=no

[Languages]
Name: "english"; MessagesFile: "compiler:Default.isl"

[Tasks]
Name: "desktopicon"; Description: "{cm:CreateDesktopIcon}"; GroupDescription: "{cm:AdditionalIcons}"

[InstallDelete]
Type: files; Name: "{app}\resources\build\app\bootstrap\cache\config.php"
Type: files; Name: "{app}\resources\build\app\bootstrap\cache\routes-v7.php"
Type: files; Name: "{app}\resources\build\app\bootstrap\cache\events.php"
Type: files; Name: "{app}\resources\build\app\bootstrap\cache\testing-packages.php"
Type: files; Name: "{app}\resources\build\app\bootstrap\cache\testing-services.php"
Type: files; Name: "{app}\resources\build\app\.env.*"
Type: filesandordirs; Name: "{app}\resources\build\app\.codex"
Type: filesandordirs; Name: "{app}\resources\build\app\.vscode"

[Files]
Source: "nativephp\electron\dist\win-unpacked\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs

[Icons]
Name: "{group}\{#MyAppName}"; Filename: "{app}\{#MyAppExeName}"; IconFilename: "{app}\{#MyAppExeName}"
Name: "{group}\Uninstall {#MyAppName}"; Filename: "{uninstallexe}"
Name: "{autodesktop}\{#MyAppName}"; Filename: "{app}\{#MyAppExeName}"; IconFilename: "{app}\{#MyAppExeName}"; Tasks: desktopicon

[Run]
Filename: "{app}\{#MyAppExeName}"; Description: "{cm:LaunchProgram,{#StringChange(MyAppName, '&', '&&')}}"; Flags: nowait postinstall skipifsilent

[Code]
function PrepareToInstall(var NeedsRestart: Boolean): String;
var
  ResultCode: Integer;
begin
  Exec('taskkill.exe', '/F /IM {#MyAppExeName} /T', '', SW_HIDE, ewWaitUntilTerminated, ResultCode);
  Exec('powershell.exe', '-NoProfile -ExecutionPolicy Bypass -Command "Get-CimInstance Win32_Process | Where-Object { $_.ExecutablePath -like ''' + ExpandConstant('{app}') + '*'' } | Stop-Process -Force -ErrorAction SilentlyContinue"', '', SW_HIDE, ewWaitUntilTerminated, ResultCode);
  Result := '';
end;
