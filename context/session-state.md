# ns_all_sliders — Session state

## 2026-11-25 — Security: safe Owl JS options + height/width sanitise

- `OwlController::listAction()` builds Owl options as a typed PHP array (same FlexForm/TS fallbacks,
  including quirks like `mergeFit`→`Conmerge` and `dotsSpeed` emptiness→bool) and emits them with
  `json_encode(JSON_HEX_*)` instead of string-concatenated inline JS (stored XSS fix).
- Storage PID cast to `(int)`; template uses controller-sanitised `sliderHeight` / `imageWidth`.
- F-03: `jquery.min.js` bumped 3.3.1 → 3.7.1; removed unused `jquery-1.9.1.min.js`
  (demo changelog.html src updated).
- Live verified on DDEV Camino (`/camino/all-sliders-security-test`, page 16, gallery folder 15,
  CEs 64–68): defaults/custom/lightbox/thumbs markup+JSON OK; XSS probe escaped (`\u0027` etc., no
  `alert`); BE edit #65 Plugin tab shows premium strip + FlexForm (height 320, margin 10). Note:
  on this multi-extension site `ns_comments` reloads jQuery after Owl, so Owl only auto-inits after
  re-attaching the plugin — not caused by the security patch.

## 2026-10-16 — ns_license integration + premium strip + agent context

- Branch `feature/ns-license-premium-strip` from `master` (aa48a26).
- Added `nitsan/ns-license ^14.5.4` / `ns_license 14.5.4-14.9.99` (effective minimum TYPO3 12.4.18).
  Version 14.0.0 → 14.1.0.
- Premium strip with "Start Free Trial" → ns_license module `?trial=ns_all_sliders#free-section` in the Page
  module preview and above the single-sheet FlexForm, team-wide wording and design (see
  `features/premium-cta.md`). Resolver `flexFormNoTabsContainer` priority 49.
- Verified live on TYPO3 14.3.7 classic: extension temporarily added to `PackageStates.php`, gallery table
  created temporarily, `serverConnectionTime` cookie set before login, temporary system-maintainer admin and
  test element uid 90. All removed (table dropped); `PackageStates.php` and `settings.php` restored
  byte-identical; no other extension's files changed; the extension is **not active** in that install.
  PHP 8.4 and 8.1 lint clean.
- Created agent context (`AGENTS.md`, `CLAUDE.md`, `context/`, `tasks/`) and `.gitattributes`; no previous
  context existed. Added "ns_all_sliders 49" to the `flexFormNoTabsContainer` lists of sibling extensions.
- Open: ns_license 14.5.4 not yet published; v12/v13 not tested; frontend only code-read.
