# Session Recap — MaPOS Desktop "Background Process, No Window"

## Symptom
`php artisan native:run -D` / installed `mapos.exe` starts but no window appears.
Process stays alive in background (taskbar/processes), and a second launch also fails
without a machine restart.

## What was found (in order)

### 1. Diagnostic log evidence
File: `C:\Users\Grendy\AppData\Roaming\mapos\desktop-diagnostics.log`

Two distinct patterns:
- **Working boot:** `desktop-ready` → `window-load-started` → `window-load-finished`
- **Broken boot:** `desktop-ready` with **no** following window events (2nd instance quits),
  or `window-load-finished ... isVisible:false` (window never shown).

### 2. Zombie processes held the single-instance lock
- 4 × `mapos.exe` + `php.exe` alive, all `MainWindowHandle = 0`.
- They were **elevated**, so a normal shell/taskkill got `Access is denied`.
- Every later launch became a "second instance" → `requestSingleInstanceLock()` false →
  `app.quit()` → no window.
- Fix: kill them from an **elevated** Task Manager (or reboot).

### 3. Dev vs built difference
- **Dev** (`native:run`) spawns `electron.exe`. After clearing zombies, it opened a
  normal window (`MainWindowTitle: "MaPOS - Manajemen POS v1.1.2"`). Dev works.
- **Built** `mapos.exe` (`nativephp/electron/dist/win-unpacked`) reproduced the bug.

### 4. ROOT CAUSE (built app)
`vendor/nativephp/desktop/.../server/php.ts` → `serveApp()`:
- It resolves a Promise **only** when PHP prints to stderr:
  `Development Server (…:port) started` (regex `portRegex`).
- When that banner is missed (race / split buffer / emitted before listener), the
  Promise **never resolves**, `bootstrapApp` hangs **before** `desktop-ready`
  (which is logged later) → no window, process zombifies.
- Proof: built app hung, but `http://127.0.0.1:8100/` returned **200 OK**
  ("Masuk - MaPOS") — PHP was serving fine; only the Electron-side detection was stuck.
- Intermittent by nature → explains "works sometimes, no window other times".

## Changes made

### A. `window-all-closed` restored to quit (src + patch script)
Not the actual root cause (the built asar already had `app.quit()`), but keeps the
source consistent with intended behavior. Reverted the no-op that let a closed window
leave a background process.
- `vendor/.../electron-plugin/src/index.ts`
- `apply-nativephp-desktop-fix.ps1` (`$newWindowAllClosed`)

### B. THE FIX — `serveApp` port-probe fallback
Resolve as soon as the PHP port accepts a TCP connection, in addition to the stderr
banner. `Promise.resolve` is idempotent, so both paths are safe.
- `vendor/.../electron-plugin/src/server/php.ts` (source)
  - `import { createConnection, createServer } from 'net';`
  - `setInterval` 200ms probe → `createConnection` → `resolve({ port: phpPort, process })`
  - `clearInterval` on `error` and `close`
- `vendor/.../electron-plugin/dist/server/php.js` (compiled copy, patched identically
  so it runs immediately in dev without a rebuild)
- `apply-nativephp-desktop-fix.ps1` — added the same patch (idempotent, guarded), so it
  survives `composer update` + re-running the patch script.

PS1 parses OK after edits.

## Final test result (dev run with fix)
```
desktop-ready  phpPort 8100
window-load-started  main  http://127.0.0.1:8100/
window-load-finished isVisible:false   <-- logged BEFORE window.show()
```
Process list showed `electron` with `MainWindowTitle: "MaPOS - Manajemen POS v1.1.2"`
and a real `MainWindowHandle` → **window opened**. Boot no longer hangs.

Note: `isVisible:false` in `window-load-finished` is expected — the diagnostic logs
**before** `window.show()` runs in the `did-finish-load` handler. It is not a failure.

## Build (packaged app)
Ran `php artisan native:build win x64 --no-interaction`.
- **Insecure build warning** (no secure app bundle) — source files exposed. Expected for
  this setup; not the bug under investigation.
- npm/composer stages OK; `npm run build` (Vite) OK; PHP binary bundled OK;
  electron-vite rebuilt `out/main/index.js` (105.44 kB) from the patched plugin.
- **Failed at the final packaging step**:
  `EBUSY: resource busy or locked, unlink '...\win-unpacked\resources\app.asar'`.
  Re-checked right after: no `mapos.exe`/`electron.exe`/`node`/`php` running, so the lock
  was transient (likely antivirus scanning the asar at unlink time).
- The compiled fix is already in `out/main/index.js`, so only repackaging is needed.
- Attempted repackage via standalone `electron-builder` — **failed**: `electron-builder.mjs:178`
  calls `join(undefined)` because env vars (`NATIVEPHP_BUILD_PATH`, `APP_PATH`, …) are only
  set by `native:build`, not when electron-builder runs on its own.
- Second `native:build` hit the **same EBUSY** → not transient. Located the holder with
  Sysinternals `handle64`: **VS Code PID 15108 (window `build-installer.bat - mapos`)**
  keeps `app.asar` open; `handle64 -c` can't close it without elevation.
- Fix: close that VS Code window/tab (or reboot), then rebuild. (Done: PID 15108 killed
  after the user confirmed its edits were saved; lock released.)
- Ran the user's `build-installer.bat` end to end:
  - patch script OK, `npm run plugin:build` OK (recompiles src → electron-plugin/dist)
  - `native:build` OK: new `win-unpacked` + `app.asar` (14:53), **verified `portProbe` and
    `createConnection` are inside the packed asar** → the fix ships in the built app.
  - electron-builder produced `nativephp\electron\dist\MaPOS-1.1.2-setup.exe` (15:05).
  - Inno Setup step was killed by the 25-min shell timeout → `dist-inno\MaPOS-Setup-v1.1.2.exe`
    was a **truncated 5 MB** file. Reran `ISCC installer.iss` alone → **successful**,
    `dist-inno\MaPOS-Setup-v1.1.2.exe` = 136,892,963 bytes at 15:19 (v1.1.1 was 137 MB).
- `.env` was restored (`APP_ENV=local`, no leftover `.env.build.bak`).
- Correct path: re-run the full `php artisan native:build win x64 --no-interaction`
  (npm/composer cached now), or the user's own `build-installer.bat` — it runs the patch
  script, `npm run plugin:build`, deletes `win-unpacked`, builds, then compiles the Inno
  Setup installer into `dist-inno\`.
- Verified: `out/main/index.js` (the file that gets packed into app.asar) already contains
  `portProbe` at line 583 — the compiled plugin does carry the fix.
- After repackage: verify the new `app.asar` contains `portProbe`
  (grep the asar binary or check `win-unpacked/resources/app.asar` mtime is fresh).

## Still to do / caveats
1. **Built app needs a rebuild** to embed the fix: the installed `mapos.exe` loads the
   plugin from `app.asar`, not from the vendor `dist`. Run `php artisan native:build`
   (re-run `apply-nativephp-desktop-fix.ps1` first so the src patch is applied, then
   the build compiles it).
2. Kill any lingering elevated `mapos.exe`/`php.exe` before testing (they hold the
   single-instance lock). Normal taskkill is denied — use admin Task Manager or reboot.
3. The `second-instance` "recreate window via `notifyLaravel('booted')`" recovery branch
   is now dead code (quit-on-close prevents the state) but harmless — left in place to
   keep the diff minimal.
4. Not verified: whether the built app (after rebuild) also needs a clean
   `window-state-main.json` / `nativephp.json`. Current window-state is on-screen
   (x:208 y:10 on a 1536×864 display), so likely fine.
5. `native:run` in my test only exits via timeout (the app runs until closed); that is
   expected, not a failure.
