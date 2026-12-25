$ErrorActionPreference = 'Stop'

$projectRoot = $PSScriptRoot
$composerLockPath = Join-Path $projectRoot 'composer.lock'
$electronEntryPath = Join-Path $projectRoot 'vendor\nativephp\desktop\resources\electron\electron-plugin\src\index.ts'
$windowApiPath = Join-Path $projectRoot 'vendor\nativephp\desktop\resources\electron\electron-plugin\src\server\api\window.ts'
$utilsPath = Join-Path $projectRoot 'vendor\nativephp\desktop\resources\electron\electron-plugin\src\server\utils.ts'
$phpPath = Join-Path $projectRoot 'vendor\nativephp\desktop\resources\electron\electron-plugin\src\server\php.ts'
$diagnosticsPath = Join-Path $projectRoot 'vendor\nativephp\desktop\resources\electron\electron-plugin\src\server\diagnostics.ts'

if (-not (Test-Path -LiteralPath $composerLockPath)) {
    throw "Composer lock file not found: $composerLockPath"
}

$composerLock = Get-Content -LiteralPath $composerLockPath -Raw | ConvertFrom-Json
$desktopPackage = $composerLock.packages | Where-Object { $_.name -eq 'nativephp/desktop' } | Select-Object -First 1
if (-not $desktopPackage -or $desktopPackage.version -ne '2.5.0') {
    $installedVersion = if ($desktopPackage) { $desktopPackage.version } else { 'not installed' }
    throw "This patch targets nativephp/desktop 2.5.0; found $installedVersion. Review it before changing the package version."
}

if (-not (Test-Path -LiteralPath $electronEntryPath)) {
    throw "NativePHP Electron entry point not found: $electronEntryPath"
}
if (-not (Test-Path -LiteralPath $windowApiPath)) {
    throw "NativePHP window API not found: $windowApiPath"
}
if (-not (Test-Path -LiteralPath $utilsPath)) {
    throw "NativePHP utilities not found: $utilsPath"
}
if (-not (Test-Path -LiteralPath $phpPath)) {
    throw "NativePHP PHP server helper not found: $phpPath"
}

$source = [System.IO.File]::ReadAllText($electronEntryPath)
$windowSource = [System.IO.File]::ReadAllText($windowApiPath)
$utilsSource = [System.IO.File]::ReadAllText($utilsPath)
$phpSource = [System.IO.File]::ReadAllText($phpPath)
$newline = if ($source.Contains("`r`n")) { "`r`n" } else { "`n" }
$source = $source.Replace("`r`n", "`n")
$windowSource = $windowSource.Replace("`r`n", "`n")
$utilsSource = $utilsSource.Replace("`r`n", "`n")
$phpSource = $phpSource.Replace("`r`n", "`n")

$diagnosticsSource = @'
import { appendFile } from 'fs/promises';
import { app } from 'electron';
import { resolve } from 'path';

export function logDesktopDiagnostic(details: Record<string, unknown>): void {
    const path = resolve(app.getPath('userData'), 'desktop-diagnostics.log');
    const line = `${new Date().toISOString()} ${JSON.stringify(details)}\n`;

    void appendFile(path, line, 'utf8').catch((error: unknown) => {
        console.error('Unable to write desktop diagnostics:', error);
    });
}
'@
$diagnosticsSource = $diagnosticsSource.Replace("`r`n", "`n").TrimEnd("`n")
if (Test-Path -LiteralPath $diagnosticsPath) {
    $existingDiagnosticsSource = [System.IO.File]::ReadAllText($diagnosticsPath).Replace("`r`n", "`n").TrimEnd("`n")
    if ($existingDiagnosticsSource -ne $diagnosticsSource) {
        throw 'The NativePHP desktop diagnostics helper differs from the expected patch; review it before building.'
    }
} else {
    [System.IO.File]::WriteAllText($diagnosticsPath, $diagnosticsSource.Replace("`n", $newline) + $newline, [System.Text.UTF8Encoding]::new($false))
}

$oldDiagnosticImport = "import state from './server/state.js';"
$newDiagnosticImport = $oldDiagnosticImport + "`n" + "import { logDesktopDiagnostic } from './server/diagnostics.js';"
$oldHttpListener = @'
        session.defaultSession.webRequest.onBeforeSendHeaders(filter, (details, callback) => {
            details.requestHeaders['X-NativePHP-Secret'] = state.randomSecret;

            callback({ requestHeaders: details.requestHeaders });
        });
'@
$newHttpListener = @'
        session.defaultSession.webRequest.onBeforeSendHeaders(filter, (details, callback) => {
            details.requestHeaders['X-NativePHP-Secret'] = state.randomSecret;

            callback({ requestHeaders: details.requestHeaders });
        });

        session.defaultSession.webRequest.onCompleted(filter, (details) => {
            if (details.statusCode < 400) {
                return;
            }

            logDesktopDiagnostic({
                type: 'http-request-failed',
                method: details.method,
                resourceType: details.resourceType,
                statusCode: details.statusCode,
                url: details.url.replace(/[?#].*$/, ''),
            });
        });
'@
$oldWindowDiagnosticImport = "import state from '../state.js';"
$newWindowDiagnosticImport = $oldWindowDiagnosticImport + "`n" + "import { logDesktopDiagnostic } from '../diagnostics.js';"
$oldLoadFailureListener = @'
    window.webContents.on('did-fail-load', (event) => {
        console.error('failed to open window...', event);
    });
'@
$newLoadFailureListener = @'
    window.webContents.on('did-fail-load', (event, errorCode, errorDescription, validatedURL, isMainFrame) => {
        logDesktopDiagnostic({
            type: 'window-load-failed',
            windowId: id,
            errorCode,
            errorDescription,
            url: validatedURL.replace(/[?#].*$/, ''),
            isMainFrame,
        });
    });
'@
$oldHttpListener = $oldHttpListener.Replace("`r`n", "`n").TrimEnd("`n")
$newHttpListener = $newHttpListener.Replace("`r`n", "`n").TrimEnd("`n")
$oldLoadFailureListener = $oldLoadFailureListener.Replace("`r`n", "`n").TrimEnd("`n")
$newLoadFailureListener = $newLoadFailureListener.Replace("`r`n", "`n").TrimEnd("`n")

if (-not $source.Contains("import { logDesktopDiagnostic } from './server/diagnostics.js';")) {
    if (-not $source.Contains($oldDiagnosticImport)) {
        throw 'The NativePHP state import was not found; refusing to add diagnostics to an unknown source.'
    }
    $source = $source.Replace($oldDiagnosticImport, $newDiagnosticImport)
}
if (-not $source.Contains("type: 'http-request-failed'")) {
    if (-not $source.Contains($oldHttpListener)) {
        throw 'The NativePHP request-header listener was not found; refusing to add diagnostics to an unknown source.'
    }
    $source = $source.Replace($oldHttpListener, $newHttpListener)
}
$oldBootedNotification = "        await notifyLaravel('booted');"
$newBootedNotification = @'
        logDesktopDiagnostic({
            type: 'desktop-ready',
            phpPort: state.phpPort,
        });

        await notifyLaravel('booted');
'@
$newBootedNotification = $newBootedNotification.Replace("`r`n", "`n").TrimEnd("`n")
if (-not $source.Contains("type: 'desktop-ready'")) {
    if (-not $source.Contains($oldBootedNotification)) {
        throw 'The NativePHP boot notification was not found; refusing to add startup diagnostics.'
    }
    $source = $source.Replace($oldBootedNotification, $newBootedNotification)
}
if (-not $windowSource.Contains("import { logDesktopDiagnostic } from '../diagnostics.js';")) {
    if (-not $windowSource.Contains($oldWindowDiagnosticImport)) {
        throw 'The NativePHP window state import was not found; refusing to add diagnostics to an unknown source.'
    }
    $windowSource = $windowSource.Replace($oldWindowDiagnosticImport, $newWindowDiagnosticImport)
}
if (-not $windowSource.Contains("type: 'window-load-failed'")) {
    if (-not $windowSource.Contains($oldLoadFailureListener)) {
        throw 'The NativePHP window-load failure listener was not found; refusing to patch an unknown source.'
    }
    $windowSource = $windowSource.Replace($oldLoadFailureListener, $newLoadFailureListener)
}
$oldDidFinishLoad = @'
    window.webContents.on('did-finish-load', () => {
        if (state.noFocusOnRestart && window.isVisible()) {
            return;
        }

        window.show();
    });
'@
$newDidFinishLoad = @'
    window.webContents.on('did-finish-load', () => {
        logDesktopDiagnostic({
            type: 'window-load-finished',
            windowId: id,
            isVisible: window.isVisible(),
            noFocusOnRestart: state.noFocusOnRestart,
        });

        if (state.noFocusOnRestart && window.isVisible()) {
            return;
        }

        window.show();
    });
'@
$oldLoadUrl = '    window.loadURL(url);'
$newLoadUrl = @'
    logDesktopDiagnostic({
        type: 'window-load-started',
        windowId: id,
        url: url.replace(/[?#].*$/, ''),
    });

    window.loadURL(url);
'@
$oldDidFinishLoad = $oldDidFinishLoad.Replace("`r`n", "`n").TrimEnd("`n")
$newDidFinishLoad = $newDidFinishLoad.Replace("`r`n", "`n").TrimEnd("`n")
$newLoadUrl = $newLoadUrl.Replace("`r`n", "`n").TrimEnd("`n")
if (-not $windowSource.Contains("type: 'window-load-finished'")) {
    if (-not $windowSource.Contains($oldDidFinishLoad)) {
        throw 'The NativePHP load-complete handler was not found; refusing to add window diagnostics.'
    }
    $windowSource = $windowSource.Replace($oldDidFinishLoad, $newDidFinishLoad)
}
if (-not $windowSource.Contains("type: 'window-load-started'")) {
    if (-not $windowSource.Contains($oldLoadUrl)) {
        throw 'The NativePHP window load call was not found; refusing to add window diagnostics.'
    }
    $windowSource = $windowSource.Replace($oldLoadUrl, $newLoadUrl)
}
if (-not $source.Contains("type: 'http-request-failed'") -or
    -not $source.Contains("type: 'desktop-ready'") -or
    -not $windowSource.Contains("type: 'window-load-failed'") -or
    -not $windowSource.Contains("type: 'window-load-finished'") -or
    -not $windowSource.Contains("type: 'window-load-started'")) {
    throw 'The NativePHP desktop diagnostic patch is incomplete.'
}

$oldWindowUtilsImport = "import { appendWindowIdToUrl, goToUrl, notifyLaravel } from '../utils.js';"
$newWindowUtilsImport = "import { appendWindowIdToUrl, goToUrl, notifyLaravel, routeToPhpServer } from '../utils.js';"
$oldWindowUrl = '    const url = appendWindowIdToUrl(req.body.url, id);'
$newWindowUrl = '    const url = appendWindowIdToUrl(routeToPhpServer(req.body.url), id);'
$oldGoToUrl = '    state.windows[windowId]?.loadURL(appendWindowIdToUrl(url, windowId));'
$newGoToUrl = '    state.windows[windowId]?.loadURL(appendWindowIdToUrl(routeToPhpServer(url), windowId));'
$oldAppendWindowId = 'export function appendWindowIdToUrl(url, id) {'
$newAppendWindowId = @'
export function routeToPhpServer(url: string): string {
    if (state.phpPort === null) {
        return url;
    }

    const parsedUrl = new URL(url);
    if (parsedUrl.protocol !== 'http:' || !['localhost', '127.0.0.1'].includes(parsedUrl.hostname)) {
        return url;
    }

    parsedUrl.hostname = '127.0.0.1';
    parsedUrl.port = String(state.phpPort);

    return parsedUrl.toString();
}

export function appendWindowIdToUrl(url, id) {
'@
$newAppendWindowId = $newAppendWindowId.Replace("`r`n", "`n").TrimEnd("`n")

if (-not $windowSource.Contains("routeToPhpServer(req.body.url)")) {
    if (-not $windowSource.Contains($oldWindowUtilsImport) -or -not $windowSource.Contains($oldWindowUrl)) {
        throw 'The NativePHP window URL setup was not found; refusing to patch an unknown source.'
    }
    $windowSource = $windowSource.Replace($oldWindowUtilsImport, $newWindowUtilsImport)
    $windowSource = $windowSource.Replace($oldWindowUrl, $newWindowUrl)
}
if (-not $utilsSource.Contains('export function routeToPhpServer(url: string): string {')) {
    if (-not $utilsSource.Contains($oldAppendWindowId)) {
        throw 'The NativePHP URL utility insertion point was not found; refusing to patch an unknown source.'
    }
    $utilsSource = $utilsSource.Replace($oldAppendWindowId, $newAppendWindowId)
}
if (-not $utilsSource.Contains($newGoToUrl)) {
    if (-not $utilsSource.Contains($oldGoToUrl)) {
        throw 'The NativePHP navigation URL call was not found; refusing to patch an unknown source.'
    }
    $utilsSource = $utilsSource.Replace($oldGoToUrl, $newGoToUrl)
}
if (-not $windowSource.Contains("routeToPhpServer(req.body.url)") -or -not $utilsSource.Contains($newGoToUrl)) {
    throw 'The NativePHP dynamic loopback URL patch is incomplete.'
}

$oldUtilsDiagnosticImport = "import state from './state.js';"
$newUtilsDiagnosticImport = $oldUtilsDiagnosticImport + "`n" + "import { logDesktopDiagnostic } from './diagnostics.js';"
if (-not $utilsSource.Contains("import { logDesktopDiagnostic } from './diagnostics.js';")) {
    if (-not $utilsSource.Contains($oldUtilsDiagnosticImport)) {
        throw 'The NativePHP utils state import was not found; refusing to patch an unknown source.'
    }
    $utilsSource = $utilsSource.Replace($oldUtilsDiagnosticImport, $newUtilsDiagnosticImport)
}
$oldNotifyCatch = @'
    } catch (e) {
        if (parseInt(process.env.SHELL_VERBOSITY) > 0) {
            console.error(`notifyLaravel('${endpoint}') failed:`, e instanceof Error ? e.message : e);
        }
    }
'@
$newNotifyCatch = @'
    } catch (e) {
        logDesktopDiagnostic({
            type: 'notify-laravel-failed',
            endpoint,
            statusCode: axios.isAxiosError(e) ? e.response?.status ?? null : null,
            message: e instanceof Error ? e.message : String(e),
        });

        if (parseInt(process.env.SHELL_VERBOSITY) > 0) {
            console.error(`notifyLaravel('${endpoint}') failed:`, e instanceof Error ? e.message : e);
        }
    }
'@
$oldNotifyCatch = $oldNotifyCatch.Replace("`r`n", "`n").TrimEnd("`n")
$newNotifyCatch = $newNotifyCatch.Replace("`r`n", "`n").TrimEnd("`n")
if (-not $utilsSource.Contains("type: 'notify-laravel-failed'")) {
    if (-not $utilsSource.Contains($oldNotifyCatch)) {
        throw 'The NativePHP notifyLaravel catch block was not found; refusing to patch an unknown source.'
    }
    $utilsSource = $utilsSource.Replace($oldNotifyCatch, $newNotifyCatch)
}
$oldNotifyTry = @'
    try {
        await axios.post(`http://127.0.0.1:${state.phpPort}/_native/api/${endpoint}`, data, {
'@
$newNotifyTry = @'
    if (state.phpPort === null) {
        return;
    }

    try {
        await axios.post(`http://127.0.0.1:${state.phpPort}/_native/api/${endpoint}`, data, {
'@
$oldNotifyTry = $oldNotifyTry.Replace("`r`n", "`n").TrimEnd("`n")
$newNotifyTry = $newNotifyTry.Replace("`r`n", "`n").TrimEnd("`n")
if (-not $utilsSource.Contains("if (state.phpPort === null) {`n        return;`n    }`n`n    try {")) {
    if ($utilsSource.Contains($oldNotifyTry)) {
        $utilsSource = $utilsSource.Replace($oldNotifyTry, $newNotifyTry)
    }
}

$oldDeepLinkCall = '        this.setDeepLinkHandler(config);'
$newDeepLinkCall = @'
        if (!this.setDeepLinkHandler(config)) {
            return;
        }
'@
$newDeepLinkCall = $newDeepLinkCall.Replace("`r`n", "`n").TrimEnd("`n")
if (-not $source.Contains('if (!this.setDeepLinkHandler(config))')) {
    if (-not $source.Contains($oldDeepLinkCall)) {
        throw 'The NativePHP setDeepLinkHandler call was not found; refusing to patch an unknown source.'
    }
    $source = $source.Replace($oldDeepLinkCall, $newDeepLinkCall)
}
if ($source.Contains('private setDeepLinkHandler(config) {')) {
    $source = $source.Replace('private setDeepLinkHandler(config) {', 'private setDeepLinkHandler(config): boolean {')
}
$oldNoLockQuit = @'
                if (!gotTheLock) {
                    app.quit();
                    return;
                } else {
'@
$newNoLockQuit = @'
                if (!gotTheLock) {
                    app.quit();
                    return false;
                } else {
'@
$oldNoLockQuit = $oldNoLockQuit.Replace("`r`n", "`n").TrimEnd("`n")
$newNoLockQuit = $newNoLockQuit.Replace("`r`n", "`n").TrimEnd("`n")
if ($source.Contains($oldNoLockQuit)) {
    $source = $source.Replace($oldNoLockQuit, $newNoLockQuit)
}
$oldDeepLinkEnd = @'
                }
            }
        }
    }

    private startAutoUpdater(config) {
'@
$newDeepLinkEnd = @'
                }
            }
        }

        return true;
    }

    private startAutoUpdater(config) {
'@
$oldDeepLinkEnd = $oldDeepLinkEnd.Replace("`r`n", "`n").TrimEnd("`n")
$newDeepLinkEnd = $newDeepLinkEnd.Replace("`r`n", "`n").TrimEnd("`n")
if ($source.Contains($oldDeepLinkEnd)) {
    $source = $source.Replace($oldDeepLinkEnd, $newDeepLinkEnd)
}

$oldPhpFsImport = "import { existsSync, mkdirSync, readFileSync, statSync, writeFileSync } from 'fs';"
$newPhpFsImport = "import { existsSync, mkdirSync, readFileSync, statSync, unlinkSync, writeFileSync } from 'fs';"
if ($phpSource.Contains($oldPhpFsImport)) {
    $phpSource = $phpSource.Replace($oldPhpFsImport, $newPhpFsImport)
}
$oldPhpNetImport = "import { createServer } from 'net';"
$newPhpNetImport = "import { createConnection, createServer } from 'net';"
if ($phpSource.Contains($oldPhpNetImport)) {
    $phpSource = $phpSource.Replace($oldPhpNetImport, $newPhpNetImport)
}
$oldShouldOptimize = @'
function shouldOptimize() {
    /*
     * For some weird reason,
     * the cached config is not picked up on subsequent launches,
     * so we'll just rebuilt it every time for now
     */

    return process.env.NODE_ENV !== 'development';
    // return runningSecureBuild();
}
'@
$newShouldOptimize = @'
function shouldOptimize() {
    // Skip artisan optimize on boot: config:cache freezes per-launch NATIVEPHP_SECRET
    // and NATIVEPHP_API_URL, route:cache crashes if routes-v7.php is already loaded,
    // and view:cache stalls startup. OPcache handles runtime performance.
    return false;
}
'@
$oldShouldOptimize = $oldShouldOptimize.Replace("`r`n", "`n").TrimEnd("`n")
$newShouldOptimize = $newShouldOptimize.Replace("`r`n", "`n").TrimEnd("`n")
if ($phpSource.Contains($oldShouldOptimize)) {
    $phpSource = $phpSource.Replace($oldShouldOptimize, $newShouldOptimize)
}
$oldCacheComment = '    // Cache the project'
$newCacheComment = @'
    // Remove stale cached config so per-launch NATIVEPHP_SECRET and API URL are always read live.
    if (!runningSecureBuild()) {
        const staleConfigCache = join(appPath, 'bootstrap', 'cache', 'config.php');
        if (existsSync(staleConfigCache)) {
            try {
                unlinkSync(staleConfigCache);
            } catch {
                // Ignore if locked or already removed
            }
        }
    }

    // Cache the project
'@
$newCacheComment = $newCacheComment.Replace("`r`n", "`n").TrimEnd("`n")
if (-not $phpSource.Contains('staleConfigCache')) {
    if (-not $phpSource.Contains($oldCacheComment)) {
        throw 'The NativePHP serveApp optimize block was not found; refusing to patch an unknown source.'
    }
    $phpSource = $phpSource.Replace($oldCacheComment, $newCacheComment)
}
$oldPortError = @'
        // Log when any error occurs (not started, not killed, couldn't send message, etc)
        phpServer.on('error', (error) => {
            reject(error);
        });

        // Log when the PHP server exits
        phpServer.on('close', (code) => {
            console.log(`PHP server exited with code ${code}`);
        });
'@
$newPortError = @'
        // Fallback: PHP's startup banner can be missed (race/buffer split),
        // so also resolve once the port actually accepts a TCP connection.
        const portProbe = setInterval(() => {
            const socket = createConnection({ host: '127.0.0.1', port: phpPort }, () => {
                clearInterval(portProbe);
                socket.end();
                resolve({ port: phpPort, process: phpServer });
            });
            socket.on('error', () => { /* port not ready yet, retry */ });
        }, 200);

        // Log when any error occurs (not started, not killed, couldn't send message, etc)
        phpServer.on('error', (error) => {
            clearInterval(portProbe);
            reject(error);
        });

        // Log when the PHP server exits
        phpServer.on('close', (code) => {
            clearInterval(portProbe);
            console.log(`PHP server exited with code ${code}`);
        });
'@
$oldPortError = $oldPortError.Replace("`r`n", "`n").TrimEnd("`n")
$newPortError = $newPortError.Replace("`r`n", "`n").TrimEnd("`n")
if (-not $phpSource.Contains('const portProbe = setInterval(')) {
    if (-not $phpSource.Contains($oldPortError)) {
        throw 'The NativePHP serveApp error/close handlers were not found; refusing to patch an unknown source.'
    }
    $phpSource = $phpSource.Replace($oldPortError, $newPortError)
}

$source = $source.Replace("`n", $newline)
$windowSource = $windowSource.Replace("`n", $newline)
$utilsSource = $utilsSource.Replace("`n", $newline)
$phpSource = $phpSource.Replace("`n", $newline)
[System.IO.File]::WriteAllText($electronEntryPath, $source, [System.Text.UTF8Encoding]::new($false))
[System.IO.File]::WriteAllText($windowApiPath, $windowSource, [System.Text.UTF8Encoding]::new($false))
[System.IO.File]::WriteAllText($utilsPath, $utilsSource, [System.Text.UTF8Encoding]::new($false))
[System.IO.File]::WriteAllText($phpPath, $phpSource, [System.Text.UTF8Encoding]::new($false))

$oldHostFilter = '            urls: [`http://127.0.0.1:${state.phpPort}/*`],'
$newHostFilter = '            urls: [' + "`n" +
    '                `http://127.0.0.1:${state.phpPort}/*`,' + "`n" +
    '                `http://localhost:${state.phpPort}/*`,' + "`n" +
    '            ],'
$oldWindowAllClosed = @'
        app.on('window-all-closed', () => {
            if (process.platform !== 'darwin') {
                app.quit();
            }
        });
'@
$newWindowAllClosed = @'
        app.on('window-all-closed', () => {
            if (process.platform !== 'darwin') {
                app.quit();
            }
        });
'@
$oldWindowAllClosed = $oldWindowAllClosed.Replace("`r`n", "`n").TrimEnd("`n")
$newWindowAllClosed = $newWindowAllClosed.Replace("`r`n", "`n").TrimEnd("`n")

if ($source.Contains('// MaPOS single-instance recovery')) {
    if (-not $source.Contains('BrowserWindow.getAllWindows()') -or -not $source.Contains('screen.getPrimaryDisplay()')) {
        throw 'The NativePHP single-instance recovery patch is incomplete.'
    }

    if ($source.Contains($oldWindowAllClosed)) {
        $source = $source.Replace($oldWindowAllClosed, $newWindowAllClosed)
        $source = $source.Replace("`n", $newline)
        [System.IO.File]::WriteAllText($electronEntryPath, $source, [System.Text.UTF8Encoding]::new($false))
    } elseif (-not $source.Contains("if (process.platform !== 'darwin')")) {
        throw 'The NativePHP window lifecycle patch is incomplete.'
    }

    if ($source.Contains($oldHostFilter)) {
        $source = $source.Replace($oldHostFilter, $newHostFilter)
        $source = $source.Replace("`n", $newline)
        [System.IO.File]::WriteAllText($electronEntryPath, $source, [System.Text.UTF8Encoding]::new($false))
    } elseif (-not $source.Contains('http://localhost:${state.phpPort}/*')) {
        throw 'The NativePHP loopback authentication filter is incomplete.'
    }

    Write-Output 'NativePHP recovery and desktop diagnostics are already applied.'
    exit 0
}

$oldImport = "import CrossProcessExports, { app, powerMonitor, session } from 'electron';"
$alreadyPatchedImport = "import CrossProcessExports, { app, BrowserWindow, powerMonitor, screen, session } from 'electron';"
$newImport = "import CrossProcessExports, { app, BrowserWindow, powerMonitor, screen, session } from 'electron';"
if ([string]::IsNullOrWhiteSpace($source)) {
    throw 'The NativePHP Electron entry point is empty.'
}
if (-not $source.Contains($oldImport) -and -not $source.Contains($alreadyPatchedImport)) {
    throw 'The expected NativePHP Electron import was not found; refusing to patch an unknown source version.'
}
if ($source.Contains($oldImport)) {
    if ($source.IndexOf($oldImport, $source.IndexOf($oldImport, [System.StringComparison]::Ordinal) + $oldImport.Length, [System.StringComparison]::Ordinal) -ge 0) {
        throw 'The NativePHP Electron import occurs more than once; refusing to patch an ambiguous source.'
    }
}

$oldHandler = @'
                    app.on('second-instance', (event, commandLine) => {
                        // Someone tried to run a second instance, we should focus our window.
                        if (this.mainWindow) {
                            if (this.mainWindow.isMinimized()) this.mainWindow.restore();
                            this.mainWindow.focus();
                        }

                        // the commandLine is array of strings in which last element is deep link url
                        notifyLaravel('events', {
                            event: '\\Native\\Desktop\\Events\\App\\OpenedFromURL',
                            payload: {
                                url: commandLine[commandLine.length - 1],
                            },
                        });
                    });
'@
$oldHandler = $oldHandler.Replace("`r`n", "`n").TrimEnd("`n")

$newHandler = @'
                    app.on('second-instance', (event, commandLine) => {
                        const mainWindow = BrowserWindow.getAllWindows()[0];

                        if (mainWindow && !mainWindow.isDestroyed()) {
                            if (mainWindow.isMinimized()) mainWindow.restore();

                            const bounds = mainWindow.getBounds();
                            const isVisibleOnDisplay = screen.getAllDisplays().some((display) => {
                                const area = display.workArea;

                                return bounds.x < area.x + area.width
                                    && bounds.x + bounds.width > area.x
                                    && bounds.y < area.y + area.height
                                    && bounds.y + bounds.height > area.y;
                            });

                            if (!isVisibleOnDisplay) {
                                const area = screen.getPrimaryDisplay().workArea;
                                mainWindow.setPosition(
                                    area.x + Math.max(0, (area.width - bounds.width) / 2),
                                    area.y + Math.max(0, (area.height - bounds.height) / 2),
                                );
                            }

                            mainWindow.show();
                            mainWindow.focus();
                        } else {
                            // MaPOS single-instance recovery: NativePHP boot recreates a closed window.
                            void notifyLaravel('booted');
                            setTimeout(() => {
                                if (BrowserWindow.getAllWindows().length === 0) {
                                    void notifyLaravel('booted');
                                }
                            }, 500);
                        }

                        // the commandLine is array of strings in which last element is deep link url
                        notifyLaravel('events', {
                            event: '\\Native\\Desktop\\Events\\App\\OpenedFromURL',
                            payload: {
                                url: commandLine[commandLine.length - 1],
                            },
                        });
                    });
'@
$newHandler = $newHandler.Replace("`r`n", "`n").TrimEnd("`n")

if ($source.IndexOf($oldHandler, [System.StringComparison]::Ordinal) -lt 0) {
    throw 'The expected NativePHP second-instance handler was not found; refusing to patch an unknown source version.'
}
if ($source.IndexOf($oldHandler, $source.IndexOf($oldHandler, [System.StringComparison]::Ordinal) + $oldHandler.Length, [System.StringComparison]::Ordinal) -ge 0) {
    throw 'The NativePHP second-instance handler occurs more than once; refusing to patch an ambiguous source.'
}
if ($source.IndexOf($oldHostFilter, [System.StringComparison]::Ordinal) -lt 0) {
    throw 'The expected NativePHP loopback authentication filter was not found; refusing to patch an unknown source.'
}
if ($source.IndexOf($oldHostFilter, $source.IndexOf($oldHostFilter, [System.StringComparison]::Ordinal) + $oldHostFilter.Length, [System.StringComparison]::Ordinal) -ge 0) {
    throw 'The NativePHP loopback authentication filter occurs more than once; refusing to patch an ambiguous source.'
}
if ($source.IndexOf($oldWindowAllClosed, [System.StringComparison]::Ordinal) -lt 0) {
    throw 'The expected NativePHP window-all-closed handler was not found; refusing to patch an unknown source.'
}

$source = $source.Replace($oldImport, $newImport).Replace($oldHandler, $newHandler).Replace($oldHostFilter, $newHostFilter).Replace($oldWindowAllClosed, $newWindowAllClosed)
$source = $source.Replace("`n", $newline)
[System.IO.File]::WriteAllText($electronEntryPath, $source, [System.Text.UTF8Encoding]::new($false))

Write-Output 'Applied NativePHP recovery and desktop diagnostics for nativephp/desktop 2.5.0.'
