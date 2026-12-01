# Delivery Gate: AI Machine Problem Predictor (2026-12-01)

Scope: `maintenance-intelligence/problem-predictor.blade.php`, its accuracy partial, and the predictor card on the Maintenance Intelligence Center page.
Design Read (from `DESIGN.md`): CMMS admin screen, ENERGY 2 / RHYTHM 2 / MOTION 1.
Browser check: headless Chromium on a local SQLite copy of the data.

## Clicked in the browser
- Center card button opens the predictor page.
- Run prediction: success message, 972 of 1339 machines.
- Filter with "Machines with oil evidence": filtered list. "Not enough data": explanation shown. Unknown machine number: no-match state.
- Reset filters (empty state): back to the unfiltered URL.
- "How accurate is it?": jumps to Accuracy. Back button: returns to the Center.
- Scrolling to the end of the list: 20 to 40 cards.
- First Tab: focus on the back button with a solid outline. No console errors.
- Widths 360, 820, 1440 px: 0 px horizontal overflow, no button or field under 44 px.

Checked by code only, not clicked: the busy label on Run prediction, the Reset link next to Filter (same URL as Reset filters), the shared infinite-scroll retry button. The failed-run state is covered by a feature test.

## Hard gate
| Rule | Result | Evidence |
|---|---|---|
| R-02 | PASS | grep for em dash in the new predictor files and added lines: none |
| R-03 | PASS | 360 / 820 / 1440 measurements above |
| R-17, R-38 | PASS | every number comes from the saved run or live queries |
| R-18, R-28 | PASS | no testimonials, no FAQ |
| R-23 | PASS | no new assets |
| R-24, R-26 | PASS | each link and button has a route or form |
| R-25 | PASS | existing theme tokens only (AA per `DESIGN.md`); contrast not measured again |
| R-27 | PASS | empty, no-match, insufficient, failed, busy states; busy checked by code only |
| R-32 | PASS | native controls, visible focus on first Tab |
| R-33, R-34 | PASS | written in source; no theme toggle |
| R-35 | PASS with the code-only exceptions listed above | click list above |
| R-36 | PASS | page states there is no machine-learning model and that base rate is not a tested probability |
| R-37 | PASS | `DESIGN.md` loaded |
| R-39 | PASS | labelled fields via `x-ui.field`, native elements, no new motion; page shell comes from the existing layout |
| R-40 | PASS | no media, no new scripts; performance not measured |

## Purpose gate
R-01, R-04, R-06, R-07, R-08, R-09, R-10, R-12, R-13, R-19, R-22: PASS, no gradient, icon, pattern, new badge on the predictor page, blur, glow, extra shadow, animation or illustration. R-14: PASS, machine cards are equal on purpose because each is the same kind of record.

## Liveliness
PASS. Dials declared. Focal point: the machine list; Run prediction is the one primary action in the header. Spacing separates run controls, list, and accuracy. Accent: amber marks oil evidence only (a real status). Motif: signage type for machine numbers and rates, as in `DESIGN.md`.

## Craftsmanship and quality locks
C-1 to C-5, R-05, R-11, R-15, R-16, R-20, R-21, R-29, R-30, R-31: PASS. Layout follows the data (list first, accuracy after); buttons name their action; "AI" appears only in the existing module name. Radius and palette come from the theme.
