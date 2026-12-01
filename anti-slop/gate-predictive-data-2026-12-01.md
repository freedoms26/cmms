# Delivery Gate: Data Predictive tab (2026-12-01)

Mode: DURING. Design Read: working data tab in a CMMS for Admin and Koordinator, built from the existing Action Predictive components, dial ENERGY 1 / RHYTHM 1 / MOTION 1. Direction: the existing page patterns. No new colors, assets, or dependencies.

## Evidence
- `php artisan test --filter=Predictive`: 132 passed, 1 skipped.
- `npm run build`: built.
- Headless Chromium against a temporary SQLite database (the MySQL database was not touched). No console errors or 500 responses.

## Click-through
- Data Predictive tab: opens, shows the empty state.
- Add Data: opens; Escape and Cancel close it; Enter on the focused button opens it.
- Machine search: picking a result fills Machine Type.
- Save data without Order Number: row saved, "Waiting for Order Number".
- Edit: prefilled; adding an Order Number creates the WO; afterwards the key fields are locked.
- Duplicate Machine Number and Date measure: form reopens with the error and typed values.
- View WO: opens the WO; the WO is listed in the Vibration tab.
- Add WO and Import WO (existing): open.
- Import Data: template downloads; a CSV gave 1 new row, 1 WO, 1 failed row with its reason.
- Filter and Reset: type filter, filtered empty state, reset.
- Delete: confirm dialog, then the row is removed.
- Infinite scroll: 20 rows to 26; Edit works on an appended row.
- PIC: sees rows, no Add or Edit buttons.

## Block 1, Hard Gate (PASS)
- R-02: no em dash in the new files (grep).
- R-03: 0 px page overflow at 375 and 768 px; no card or filter target under 44 px at 375 px; no form overflow.
- R-17, R-18, R-36, R-38: no invented figures or claims. The template sample rows use "Your Name".
- R-23, R-24, R-28: no new assets, nav items, or FAQ.
- R-25: lowest measured text contrast in the tab: 4.98 light, 5.74 dark.
- R-26, R-35: click-through above.
- R-27: empty and filtered-empty states, form and import errors, "Saving…" and "Importing…", existing infinite scroll loading and retry.
- R-32: Tab reaches every filter, Filter, Reset, Edit, Delete, Import Data, Add Data, each with a visible focus style.
- R-33, R-34: written in source; dark mode checked by screenshot and contrast.
- R-37: direction is the existing page.
- R-39: native buttons, links, and selects; every field has a label; the scrolling table region is focusable and named.
- R-40: no new media or scripts from third parties. Performance not measured.

## Block 2, Purpose-Gate (PASS)
No gradients, glow, new icons, or new motion. The only badges show Grade Fault and WO status.

## Block 3, Liveliness (PASS at dial 1/1/1)
Focal point: Add Data. Accent: the existing primary color. Motif: the existing Action Predictive table and card.

## Block 4, Craftsmanship (PASS)
Columns, form, card, template, and import follow one list, `PredictiveData::COLUMNS`.

## Existing shared component, not changed
The "Everything is loaded." line from `x-infinite-scroll` measured 2.45 light and 2.66 dark, below 4.5. It appears on every infinite-scroll list in the app.
