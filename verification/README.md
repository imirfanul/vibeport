# Release checks

From the repository root, run `python3 verification/check-release.py` on the combined ZIP. The check compares the archive with the shipped directory, validates checksums and metadata and looks for missing license files and documentation. These checks do not establish acceptance by any marketplace.

## Manual release review

- [ ] Confirm the intended marketplace, its current submission rules, support terms and third-party license obligations.
- [ ] Test supported builders and licensed ACF Pro on representative shared hosts, including interrupted scans and recovery.
- [ ] Verify opt-in AI and billing with authorized test accounts. Check data disclosures and retention.
- [ ] Check keyboard accessibility and screen-reader feedback, run a security review and validate a backup restore.
- [ ] Verify CI on the authorized staging runner and retain the exact tested archive and checksum.

## VibePort 0.2.0 test summary

The checks used disposable local sites. The [portable suite](../runtime/) and the [optional service tests](../service/tests.mjs) are available here. See [DEVELOPMENT.md](../DEVELOPMENT.md) for the steps to run them. The larger integration environments require separate WordPress installations and plugins.

| Environment | Result and scope |
| --- | --- |
| WordPress 6.5.5 and SQLite | 167 checks passed on each of PHP 8.1.34 and 8.3.37. The installable ZIP, project exports, HTTP MCP, desktop bridge and admin forms were exercised. |
| WordPress 7.2 with PHP 8.4.29 and SQLite | 91 checks passed with selected public plugins, including WooCommerce, Elementor, Beaver Builder Lite and Advanced Custom Fields. |
| WordPress 7.2 with PHP 8.4.29 and MariaDB | Three tests passed using stored Brizy, SeedProd and Visual Composer examples. These covered text replacement, storage and undo. The vendor editors still require separate testing. |
| Chromium | Eleven admin views were checked at 390 and 1150 pixels. Browser checks covered visual text and style edits, approvals, undo, the interactive quote calculator, six library block types and mobile guest feedback. |
| Staging tools | SQLite and MariaDB clone tests passed. The screenshot comparison detected an intentional change at three widths. An accessibility check found a list issue on the test theme at tablet and desktop widths. |
| External services | OpenAI and Stripe responses were simulated. Live AI account access, checkout and billing remain unverified. |

The [feature matrix](../vibeport/guide/FEATURES.md) describes builder-specific limitations. This is a staging beta. Test backups, upgrades and recovery with the site configuration you intend to support.

## 0.7.0 focused checks

The local native smoke test used PHP 8.4, WordPress 7.2 and MariaDB 11.8.9. It upgraded 0.6.0, checked passing and failing WP-CLI validation, and checked upstream hooks, run comparisons and a blocked result in Chromium at 1280 and 390 pixels. A separate disposable installation loaded the combined ZIP and ACF Free 6.8.13.1. It verified field alias resolution, two levels of registered callbacks and the saved text value. ACF Pro coverage remains open.

Package preflight rejected five intentionally altered copies covering inconsistent PHP requirements, a stale installation link, missing external services disclosure, modified plugin contents and a checksum mismatch.

## 0.8.0 review checklist

- Confirm the first upgraded scan rebuilds the index and that older reviews survive.
- Match a changed hook emitter to a test two callbacks away. Check test order against the plan and ensure every assertion runs once.
- Use the disposable browser fixtures in DEVELOPMENT.md. Check confirmation, role boundaries, wrong review codes, altered signatures, repeated import, stale review revisions, approval, rejection, revocation, expiry, unpairing and key rotation.
- Verify the local production gate remains diagnostic and the staging report cannot be signed with a failing test. Never use a live site as a test fixture.

## 0.9.0 package and acceptance checks

1. Run `python3 verification/build-release.py` twice in a clean checkout. Compare the resulting SHA-256 values and verify the ZIP with `python3 verification/check-release.py`. Preserve the exact tested ZIP when creating a release.
2. Upgrade a disposable 0.8.0 installation. Check that the existing source index and reviews are retained. Request a new signed report for the current ZIP.
3. Run both administrator workflows from DEVELOPMENT.md. A different digest at import or approval must block the decision. A team review must reject the requester's and importer's approval.
4. Exercise the WooCommerce and three-width comparison fixtures. Confirm the absence of WooCommerce or a fresh comparison yields an inconclusive result. Check expiry and compare the rendered local diffs manually.
5. Retain the human marketplace review checklist above. Manual checkout, licensed products, actual hosting environments and independent security review remain outstanding.

## 0.10.0 acceptance checks

- Run `node service/journey-test.mjs` after installing the service dependencies and Chromium. Check the synthetic mapping, rejected inputs, missing fixture header and refusal to reuse an output file.
- Run `php runtime/sentinel-integrity-test.php` with PHP zip. The fixture changes a file after the first read to check that an interrupted comparison cannot report a match.
- Import a failing browser result immediately after a passing run. Check that both the gate and the exported report block release before the next run.

- Run the disposable journey fixtures from DEVELOPMENT.md. Confirm both real browser flows pass, an incomplete result cannot pass, a failed form blocks the gate and no order is created.
- Exercise the dedicated role in the two-site browser test. Confirm workspace endpoints deny access, the decision response omits the trusted key and history, and approval checks the selected ZIP.
- Run the integrity command with a matching approved ZIP. In a disposable copy only, change, add and remove a documentation file. Confirm the comparison exits nonzero and identifies all three differences.
- Check the exported HTML offline. Verify that test names, URLs and configured expectations are absent. Confirm blocked evidence remains visibly blocked.
