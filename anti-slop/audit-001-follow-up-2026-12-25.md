# Anti-Slop Follow-Up Report (`audit-001-follow-up-2026-12-25`)

- **Approved items applied:** Findings **16, 17, 18, 19, 20, 21, 22** (scoped to `Sinkronisasi Data & Server` + global scrollbar theme).
- **Untouched items:** Findings **1–15** remain open for future approval.

## Changes Applied

| # | Rule | File | What Changed |
|---|------|------|--------------|
| 16 | R-03 | `resources/views/livewire/admin/sync-index.blade.php` | Moved SQLite file path onto its own `break-all` line, wrapped size and timestamp with `whitespace-nowrap` so `15:04` never splits, and added `shrink-0 sm:flex-nowrap` to the backup action buttons. |
| 17 | R-06 | `resources/views/livewire/admin/sync-index.blade.php` | Kept only the queue number (`0`) at `text-2xl font-bold font-mono tabular-nums`; moved `nota belum terkirim` to `text-sm font-medium font-sans`. |
| 18 | R-06 | `resources/views/livewire/admin/sync-index.blade.php` | Switched prose/labels (`Cabang Utama`, `transaksi sudah terkirim`, `Lokasi file:`, `Diperbarui`) to `font-sans`, keeping `font-mono tabular-nums` only for URL, `(branch-utama)`, `.sqlite` path, sizes, and timestamps. |
| 19 | R-20 | `resources/views/livewire/admin/sync-index.blade.php` | Unified all 5 card titles to `text-xs font-semibold uppercase tracking-wider text-zinc-600 dark:text-zinc-400` and table headers to `text-xs font-semibold uppercase tracking-wider`. |
| 20 | R-20 | `resources/views/livewire/admin/sync-index.blade.php` | Upgraded `SINKRONISASI SEBAGIAN` buttons from borderless `size="xs"` `subtle` to `size="sm"` `variant="outline"`; aligned table actions with `inline-flex gap-1.5` and softened the delete icon button to `variant="ghost"` rose (`text-rose-600 dark:text-rose-400`). |
| 21 | R-20 | `resources/views/livewire/admin/sync-index.blade.php` | Sized secondary local coverage counts consistently at `text-xl font-bold font-mono tabular-nums` and added `shrink-0 whitespace-nowrap` to the server status badge. |
| 22 | R-21 | `resources/css/app.css` | Added theme-matched `scrollbar-width: thin` and `scrollbar-color` (`zinc-300` light / `zinc-700` dark) inside `@layer base`. |

## Bonus Finding Noted During Build
- `npm run build` bundles only `Instrument Sans` weights `400`, `500`, and `600` (`instrument-sans-400/500/600-normal`). Weights `700` (`font-bold`), `800` (`font-extrabold`), and `900` (`font-black`) are synthetically bolded by the browser. Not changed yet since it affects the whole app.

## Verification
- `npm run build`: PASS (`public/build/assets/app-DCL5khcX.css`, built in `1.73s`).
- `php vendor\bin\pest tests\Feature\SyncTest.php --filter="sync_index|SyncIndex|page|backup|config"`: PASS (**3 tests, 27 assertions**).
- Live visual click-through in Desktop `.exe`: **not run** (requires rebuild/reinstall of Desktop app to see updated Blade/CSS inside `mapos.exe`; Web can be previewed immediately after refresh).

## Delivery Gate Notes (Scoped to Applied Changes)
- R-02 PASS: no em dash introduced in modified files.
- R-03 PASS: timestamp wrapped safely with `whitespace-nowrap`, backup buttons stay aligned, no horizontal overflow introduced.
- R-06 PASS: `font-mono` restricted to URL, branch ID, file path, sizes, and timestamps; card title hierarchy unified.
- R-20 PASS: uniform card headings, button weights, and `zinc`/`emerald`/`rose`/`amber` palette preserved.
- R-21 PASS: scrollbar colors follow light and dark modes.
- R-25 PASS: `text-zinc-600` on white (7.81:1), `text-rose-600` on white (4.70:1), `text-emerald-700` on white (5.48:1), `text-amber-700` on white (5.02:1) verified via `contrast-check.py`.
- R-35 NOTE: build + automated tests run; manual visual check in browser/Desktop remains on user side (Desktop requires rebuild to show updated CSS/Blade).
