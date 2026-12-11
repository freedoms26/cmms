# Delivery Gate: Gearbox Report Data (2026-12-01)

Mode: DURING. Design Read: internal data page for the WWD maintenance team, using existing FreeDOMS components and tokens (DESIGN.md), dial ENERGY 1 / RHYTHM 1 / MOTION 1.

Click-through: Chromium against a throwaway copy of the app on SQLite with sample data. The remote MySQL database was not used.

| Element | Result |
|---|---|
| Sidebar "Gearbox Report Data" | Link present for admin |
| Add Record | Opens the create form |
| Save Record, empty | Stays on the form, 4 fields invalid |
| Save Record, unknown machine | Shows the WWD machine list error |
| Machine Number input | Machine Type fills in (NDB ONO) |
| Save Record, order number already from PM | Shows the duplicate error |
| Save Record, valid | Returns to the report with "Gearbox record added.", 2 rows |
| Edit, Save Changes | New remarks visible in the table |
| All Months dropdown, Filter | November leaves 1 row; Escape closes the list |
| Search with no match | Filtered empty state |
| Reset | Clears filters |
| Delete, cancel | Both rows stay |
| Delete, accept | 1 row left |
| PIC form at 360px | PIC is read-only and holds the user's own name |
| Tab from Search | Focus moves to Year with a visible primary-colour border |
| Theme toggle | Report page checked in light and dark |
| Console | No errors |

Not clicked: the form's Cancel and Back links (plain links to the report route), and the infinite-scroll retry button (shared component; page 2 is covered by a feature test).

## Hard Gate
| Rule | Status and evidence |
|---|---|
| R-02 | PASS: grep for em dash over the new PHP and Blade files found none |
| R-03 | PASS: page overflow 0 at 360, 820, 1280, 1440 on report and form; smallest control 44px at 360 and 820. The table shows from 1440px with 0 inner scroll, cards below that |
| R-17, R-18, R-36, R-38 | PASS: only database rows and a record count; no stats, testimonials or claims |
| R-23 | PASS: no new assets; the menu item and page were requested |
| R-24, R-26 | PASS: see click-through |
| R-25 | PASS: existing theme tokens and components only; checked by eye in both themes, contrast ratios not measured |
| R-27 | PASS: first-use and filtered empty states (tests), shared infinite-scroll loading and error states. Server errors use the app's error pages |
| R-28 | PASS: no FAQ |
| R-32 | PASS: native links, buttons and inputs; focus visible; confirm() and the month list close with Escape or Cancel |
| R-33 | PASS: all UI is written in Blade source |
| R-34 | PASS: light and dark screenshots |
| R-35 | PASS: build ran, click-through above, 32 related tests pass. Full suite: 7 failures that also occur on a copy without this change |
| R-37 | PASS: direction from DESIGN.md |
| R-39 | PASS: visible labels on every field, Edit and Delete have per-machine accessible names, scroll region labelled |
| R-40 | PASS: no media or third-party script added; no performance metric reported |

## Purpose-Gate
PASS for R-01, R-04, R-06 to R-10, R-12 to R-14, R-19, R-22: no gradients, new icons, patterns, glow, cards grid for decoration or added motion. The Source badge marks a real state (PM rows are read-only).

## Liveliness
PASS: dials declared; one focal point (the record list); filter, count and list are separated by spacing; the single accent is the primary action; the identity comes from the existing FreeDOMS header type and tokens.

## Craftsmanship and Quality Locks
PASS: no C-1 to C-5 failure; R-05, R-11, R-15 ("Add Record", "Save Record"), R-16, R-20, R-21, R-29, R-30, R-31 follow the existing system.

Known existing item, not changed: the shared infinite-scroll footer shows "Memuat data…" in Indonesian on English pages.

## Update: Problem and Finding dropdowns

Same SQLite sample setup. Chromium results:

| Element | Result |
|---|---|
| Problem select | Offers Innershaft 1, Innershaft 2, Mainshaft |
| Finding select | Disabled until a problem is picked; list follows the problem; resets when the problem changes |
| Add Another Problem | Adds a row |
| Remove | Removes the chosen row; hidden when only one row is left |
| Save with an invalid machine | All problem rows keep their values |
| Save, then Edit | Three problems listed in the report and preselected in the form |
| Save Changes | Changed finding visible in the report |
| 360, 820, 1440px | Page overflow 0; smallest select or button 44px |
| Console | No errors |

R-02, R-03, R-26, R-35, R-39 still PASS: no em dash added, rows stack below sm, every select has a visible label, each Remove button has a per-row accessible name. 35 related tests pass.

## Update: own remarks for PM rows, Breakdown Type

Same SQLite sample setup. Chromium results:

| Element | Result |
|---|---|
| Edit Remarks (PM row) | Opens the form, empty even though the PM has Fill PM remarks; Reports menu stays active |
| Save Remarks | Returns to the report with "Remarks saved.", text visible |
| Breakdown Type select | Offers Finding, Action PdM, Action Audit Oli, Accidental Maintenance |
| Save Record with Action PdM | New row shows Action PdM; PM row shows PM |
| 360, 820, 1440px | Page overflow 0 on list and remarks form; table inner scroll 0 at 1440 |
| Console | No errors |

The Source column is now Breakdown Type. R-02, R-03, R-26, R-35, R-39 still PASS: no em dash added, visible labels, Edit Remarks has a per-machine accessible name. 39 related tests pass.

## Update (2026-12-09): Dashboard tab

Same throwaway SQLite setup, 15 sample cases. Single-series bars in the existing `bg-chart-1` token, counts written on every bar instead of an axis (no categorical palette, so no validator run). Chromium results:

| Element | Result |
|---|---|
| Dashboard tab with Machine Type filter set on Data | Filter carried over (`?machine_type=NDE SW&tab=dashboard`), tab marked current |
| Filter on Dashboard | Stays on Dashboard; numbers follow the filter (11 cases with NDE SW, 15 without) |
| Repeat machine link | Opens Data with that machine searched, 3 rows |
| Reset on Dashboard | Back to `?tab=dashboard` with no filters |
| Search with no match | "No gearbox cases match these filters" |
| Monthly chart | Columns from sm; a list on phones |
| 360, 820, 1280px | Page overflow 0 |
| Theme toggle | Checked in light and dark |
| Console | No errors |

R-17 PASS: every number is counted from report rows, no deltas or trend claims. R-27 PASS: empty state for no data and for no filter match; the repeat-machine card has its own empty line. R-39 PASS: tabs are links with `aria-current`, month columns carry the full month name for screen readers. 63 related tests pass.

Renamed the Dashboard tab to Analysis (`?tab=analysis`, old `?tab=dashboard` links still open it): "dashboard" in this app means the daily monitoring page, while this tab ranks history. Matches the existing Problem Analysis Report.
