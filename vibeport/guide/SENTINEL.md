# Sentinel — VibePort change intelligence

**One plugin.** Sentinel is included in the VibePort 0.3.0 development preview as a local admin workspace tab. It is not a standalone installable plugin. Use a disposable/staging site with a restorable backup. The existing VibePort connections, Studio, reviews, proposals and licensing are independent of Sentinel.

## Start here

1. Upgrade the existing VibePort plugin with the combined ZIP through WordPress's plugin replacement flow.
2. Open **VibePort → Sentinel**. Start a full baseline scan.
3. Open **References** to find specific calls, paths and line numbers.
4. Open **ACF Intelligence** for captured fields and definition review candidates.
5. Open **Impact Lab**. Analyze an identifier such as `office_hours`, `field_123`, or a hook. It produces a direct source reference map, possible severity, evidence, unresolved calls and a JSON export.
6. Run another incremental scan after making code changes. Force a full rescan when needed.

## Local indexing

The index covers supported literal PHP API calls in active parent/child themes, active plugins and must-use plugins. VibePort itself is excluded. It reads source as data without executing it. The scanner distinguishes literal/inferred matches and unresolved calls. PHP method calls, dynamic selectors, wrappers, aliases, arbitrary SQL, JavaScript, page-builder database references and runtime dispatch are not resolved comprehensively.

Each scan reads and hashes selected files; unchanged complete per-file index rows are copied from the prior published snapshot. New, changed or previously capped files are parsed again. The scanner version is part of reuse eligibility. Files no longer in the discovered scope contribute no current evidence; "no longer indexed" does not prove deletion. A cancelled or interrupted scan does not replace the prior snapshot. ACF definitions and JSON are refreshed every scan regardless of file reuse.

## ACF review candidates

- Field selectors and keys captured from active ACF APIs can be matched to references.
- Duplicate keys and ambiguous names are flagged for review.
- JSON definition names and types in standard active-theme `acf-json/` folders are compared with active definitions.
- Unknown selectors and JSON keys absent from the captured inventory are reported as **candidates**, not proven errors.
- Nested fields and flexible content are traversed where the supported data structure exposes subfields.

Custom ACF JSON load paths, cloned fields, dynamic/programmatic field configuration and real ACF Pro compatibility need further coverage. Never treat "not indexed" as safe to delete.

## Permissions and storage

- The Sentinel screen is local admin only. REST routes require an authorized administrator (super administrator on multisite) and WordPress REST session nonce.
- The VibePort pause setting prevents new scans and further processing. Cancellation remains available.
- Existing MCP/AI tools **do not expose** Sentinel source evidence. No network calls or AI services are used for Sentinel scanning.
- Only module-owned DB tables `{prefix}vbp1_sentinel_refs` and `{prefix}vbp1_sentinel_files`, and `vbp1_sentinel_*` options are written. The existing VibePort uninstall policy removes owned options and those two tables. Back up before uninstall.
- Path and identifier metadata can be sensitive, even without full source or field values. Keep JSON exports private.

## WP-CLI

```sh
wp vibeport sentinel scan
wp vibeport sentinel scan --full
wp vibeport sentinel status
wp vibeport sentinel impact --kind=acf --target=office_hours
```

Kinds: acf, option, site-option, post-meta, term-meta, hook, shortcode, post-type, taxonomy, block.

## Current bounds

Up to 3,000 PHP files, 512 KiB per source file, 40,000 references per scan, 2,000 references per file, 1,500 active ACF fields, 100 theme JSON files, 1,500 JSON field definitions, and 300 visible impact references/review candidates. Test, cache, vendor, uploads, build and symlink paths are excluded. All counts are bounded observations; scans are not atomic filesystem snapshots. Browser polling or WP-CLI drives scan batches.

## Validation and remaining work

The development preview has automated scanner and ACF-audit unit fixtures, fresh WordPress/SQLite integration checks with mocked ACF APIs (including unchanged/changed/new/removed file behavior), and actual WordPress admin page/asset checks. Full licensed ACF Pro, native MySQL/MariaDB, browser interaction, shared hosting performance, security assessment and marketplace release checks remain required.

Next: robust AST/symbol ownership and transitive graph traversal; richer real ACF adapters and confidence tests; reusable business-rule regression tests, Git/CI release guard, then explicit opt-in MCP integration with separate data-scope controls.
