@echo off
setlocal
title Build MaPOS Inno Setup Installer
cd /d "%~dp0"

echo ====================================================
echo  [1/2] Building NativePHP Windows Application...
echo ====================================================
if not exist ".env" (
    if exist ".env.build.bak" (
        move /y ".env.build.bak" ".env" >nul
    ) else (
        echo [ERROR] .env file not found!
        pause
        exit /b 1
    )
)

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0apply-nativephp-desktop-fix.ps1"
if errorlevel 1 (
    echo [ERROR] Could not apply the NativePHP single-instance recovery fix!
    exit /b 1
)

pushd "%~dp0vendor\nativephp\desktop\resources\electron"
if errorlevel 1 (
    echo [ERROR] Could not find the NativePHP Electron build directory!
    exit /b 1
)
call npm run plugin:build
set "PLUGIN_BUILD_ERR=%ERRORLEVEL%"
popd
if not "%PLUGIN_BUILD_ERR%"=="0" (
    echo [ERROR] Could not compile the NativePHP Electron plugin!
    exit /b %PLUGIN_BUILD_ERR%
)

if exist ".env.build.bak" (
    echo [INFO] Restoring interrupted build backup .env.build.bak...
    move /y ".env.build.bak" ".env" >nul
)

copy /y ".env" ".env.build.bak" >nul
powershell -NoProfile -Command "$c = Get-Content '.env.build.bak' -Raw; $c = $c -replace '(?m)^APP_ENV=.*', 'APP_ENV=production' -replace '(?m)^APP_DEBUG=.*', 'APP_DEBUG=false' -replace '(?m)^DB_CONNECTION=.*', 'DB_CONNECTION=sqlite' -replace '(?m)^SESSION_DRIVER=.*', 'SESSION_DRIVER=file' -replace '(?m)^CACHE_STORE=.*', 'CACHE_STORE=file' -replace '(?m)^DB_(DATABASE|HOST|PORT|USERNAME|PASSWORD)=.*\r?\n?', ''; Set-Content -Path '.env' -Value $c -NoNewline"
call php artisan optimize:clear >nul 2>&1
if exist "vendor\nativephp\desktop\resources\build\app" rmdir /s /q "vendor\nativephp\desktop\resources\build\app" >nul 2>&1
if exist "nativephp\electron\dist\win-unpacked" rmdir /s /q "nativephp\electron\dist\win-unpacked" >nul 2>&1
if exist "nativephp\electron\dist\win-unpacked.tmp" rmdir /s /q "nativephp\electron\dist\win-unpacked.tmp" >nul 2>&1

call php artisan native:build
set "BUILD_ERR=%ERRORLEVEL%"

if exist ".env.build.bak" move /y ".env.build.bak" ".env" >nul
call php artisan optimize:clear >nul 2>&1

if not "%BUILD_ERR%"=="0" (
    echo [ERROR] NativePHP build failed!
    pause
    exit /b %BUILD_ERR%
)

if not exist "nativephp\electron\dist\win-unpacked\mapos.exe" (
    echo [ERROR] Electron build incomplete: mapos.exe not found in nativephp\electron\dist\win-unpacked!
    pause
    exit /b 1
)

echo ====================================================
echo  [2/2] Compiling Professional Inno Setup Installer...
echo ====================================================
set "ISCC_EXE="
if exist "%LOCALAPPDATA%\Programs\Inno Setup 6\ISCC.exe" set "ISCC_EXE=%LOCALAPPDATA%\Programs\Inno Setup 6\ISCC.exe"
if not defined ISCC_EXE if exist "C:\Program Files (x86)\Inno Setup 6\ISCC.exe" set "ISCC_EXE=C:\Program Files (x86)\Inno Setup 6\ISCC.exe"
if not defined ISCC_EXE if exist "C:\Program Files\Inno Setup 6\ISCC.exe" set "ISCC_EXE=C:\Program Files\Inno Setup 6\ISCC.exe"

if not defined ISCC_EXE (
    echo [ERROR] Inno Setup compiler ISCC.exe not found!
    pause
    exit /b 1
)

"%ISCC_EXE%" installer.iss
if errorlevel 1 (
    echo [ERROR] Inno Setup compilation failed!
    pause
    exit /b 1
)

echo ====================================================
echo  SUCCESS! Your installer is in: dist-inno\
echo ====================================================
pause
