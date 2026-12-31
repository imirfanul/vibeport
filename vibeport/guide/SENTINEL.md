# Sentinel — VibePort change intelligence

**One plugin.** Sentinel is included in the VibePort 0.8.0 development preview as a local admin workspace tab. It is not a standalone installable plugin. Use a disposable/staging site with a restorable backup. The existing VibePort connections, Studio, reviews, proposals and licensing are independent of Sentinel.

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

Next: robust AST/symbol ownership and transitive graph traversal; richer real ACF adapters and confidence tests; real-world browser and checkout regression tests, broader dependency mapping and hosting validation.

## Runtime Monitor (0.4.0)

Tracing is **off by default**. On an authorized staging/local/development installation set the appropriate WordPress environment type using the host's configuration. Do not change production's environment classification to bypass this guard.

1. Open Runtime Monitor in Sentinel. Enter literal hook names, option keys and/or post-meta keys (up to 12 per category).
2. Start a ten-minute session. In another tab, reproduce the problem while authenticated as the **same** administrator.
3. Refresh the session history. A hook record means the observed hook was entered, not that every callback executed. Write events come from successful WordPress option/post-meta action hooks. The relative path and line of an external plugin/theme frame are best-effort evidence.
4. Stop the session when done. Use the event filter for write-only history. Clear trace history when no longer needed.

At most 20 eligible requests and 80 captured events per request; excess events counted. The last five sessions are retained, with seven-day age cleanup via VibePort's daily scheduled maintenance (cron must run). No argument values, request bodies, URLs, cookies, actual option/meta values, post IDs or credentials are stored. Sensitive-looking keys are rejected. Trace tables stay local and are created lazily. The pause setting stops further tracing and regression execution. Tracing excludes other users, VibePort workspace/bridge operations, REST, cron, CLI, login and XML-RPC; hooks before attachment at init, direct SQL writes, network options and arbitrary metadata tables are out of scope. It is not a complete function-level profiler.

## Test Studio

Create assertions for:
- Public same-site HTTP status (e.g., deleted profile returns 404).
- Literal public response text present or absent.
- Post status by ID.
- Scalar option or post-meta value equals an expected value.

HTTP checks are unauthenticated safe GETs, no redirects, query strings, unsafe/admin paths or private-host bypasses; 5-second timeout, 64 KiB body cap. A missed string in a capped response is inconclusive. Raw response bodies and actual scalar values are never persisted. Expected scalar values are keyed hashes; use only non-sensitive keys. Expected public text is stored locally. HTTP tests can be inconclusive on private/blocked staging domains. Test definitions can be saved on any environment but **execution is restricted to local/development/staging**. Run one assertion per batch, pause/resume or cancel. Up to 30 assertions and ten completed suite reports are retained. Tests do not save or change customer content.

## Release Gate and snapshot comparison

The gate evaluates a source scan and complete regression suite less than one hour old; both must match the current captured scan/test definition version. It blocks pending runs, failures, inconclusive responses, missing or stale evidence. An "evidence passed" result does not guarantee production safety. The gate is advisory; it does not deploy, merge databases or block external deployment by itself.

Export a snapshot manifest on one authorized environment and compare it on another. The portable JSON contains relative file paths, SHA-256 content hashes, reference counts and captured ACF key/name/type/parent definitions; no raw code or values. Maximum 2.5 MB. Missing files may be excluded, not deleted. Differences in coverage, parser version or available ACF APIs appear as warnings. Comparison does not save or import the baseline. Keep manifests private.

CLI:
```sh
wp vibeport sentinel scan
wp vibeport sentinel test run
wp vibeport sentinel release validate
wp vibeport sentinel snapshot export > baseline.json
wp vibeport sentinel snapshot compare --file=/path/to/baseline.json
```

Test run and release validate return nonzero for failures/blocked evidence, enabling a future CI quality gate. A GitHub workflow and automatic staging provisioning are not yet included.

## Upgrade and testing

A development upgrade from the 0.3.0 ZIP was verified on disposable WordPress, preserving an existing review and completed source index. The new runtime trace and request tables are lazy-created. Existing VibePort uninstall removes module-owned options and only the four Sentinel index/trace tables. No source content is sent to MCP or external AI providers.

The tests use PHP 8.1/8.3 WebAssembly, WordPress 6.5/SQLite, a real local authenticated diagnostic request, mocked HTTP responses, mock ACF definitions, and synthetic source fixtures. Native hosting databases, licensed ACF Pro, actual external staging HTTP responses, interactive browser controls and performance need staging validation.

## Git change review (0.5.0)

1. Install the candidate code on an authorized staging copy. Configure assertions in Test Studio and complete a new source scan. Keep the Git checkout and generated report outside the public web root.
2. From the root of the source repository, run the companion with Python 3.9+ and Git. For a single theme repository, supply its exact WordPress component label.

    ```sh
    umask 077
    python3 /path/to/companion/sentinel/changes.py HEAD~1 HEAD --prefix themes/clinic > /private/changes.json
    ```

    For a plugin use `--prefix plugins/my-plugin`. Omit the prefix for a repository rooted at WordPress or wp-content. Use the actual previous deployment commit instead of HEAD~1 when the deployment contains several commits. The helper compares two committed trees and ignores working copy changes. Renames appear as a deletion and an addition. It exports commit IDs, relative paths, change types and eligible PHP blob hashes. No source, credentials or remote Git connection is required by the plugin.
3. In **Sentinel → Release Gate → Git change review**, choose the JSON report. Check the verified file count against the original diff. Select **Run full suite with matches first**. The server recomputes candidates and Test Studio shows the run, including the candidate commit and priority count.
4. Review the full test results. A changed file can contain unchanged calls, removed calls can disappear, and indirect dependencies may be missed. Exact option and post-meta identifiers suggest related tests. ACF keys and names suggest possible post-meta assertions because storage varies. HTTP and post-status tests still run. Only the current file contents are indexed. This analysis does not prove which lines changed or whether the submitted diff is complete.

The helper accepts up to 200 changed paths and hashes regular PHP blobs up to 512 KiB. Analysis reads at most 4,000 reference rows. Reports are limited to 256 KiB. Recreate the report from trusted commits before CI. WordPress compares hashes with its last completed scan and cannot authenticate the report or detect later edits without a rescan.

### WP-CLI and GitHub Actions

```sh
wp vibeport sentinel scan
wp vibeport sentinel changes plan --file=/private/changes.json
wp vibeport sentinel changes check --file=/private/changes.json --policy=standard --min-tests=2
```

The plan includes paths and test names for local review. The check starts a fresh full run, emits a summary with commit IDs, counts, warnings and reasons, and exits nonzero on blocked evidence or command errors. Standard requires a matching PHP file, all changed PHP files verified, fresh evidence and a passing suite meeting the configured minimum (1–30). Deletions require review. Strict additionally blocks change warnings, including unindexed assets, scan exclusions, dynamic calls and files without candidates. Use the exit status of this command for CI. The general admin gate refers to the latest completed run and does not retain CI-specific thresholds.

An opt-in workflow is in `companion/sentinel/staging-check.yml`. Copy it into `.github/workflows/` in a private deployment repository. Configure a protected staging environment and a dedicated trusted runner labeled `sentinel-staging` with Git, Python, WP-CLI and a local checkout containing both commits. Set absolute paths in environment variables under GitHub Actions variables named `SENTINEL_REPO`, `SENTINEL_WP_ROOT`, and `SENTINEL_HELPER` (the trusted changes.py file). Optional variables are `SENTINEL_PREFIX`, `SENTINEL_POLICY` and `SENTINEL_MIN_TESTS`. Run manually on the default branch with two full commit IDs after staging has been prepared. Never run unreviewed PR code on that runner. No code deployment, production writes or automatic release decisions are performed.

### Optional AI review

Open **Release summary for AI review** under Release Gate to inspect or copy a short brief containing result counts, blockers and coverage warnings. It omits source paths, commit IDs, test names and actual values. Refresh evidence before copying. No external call is made. Sharing the copied text with a provider is a separate choice. MCP summary sharing requires a separate per-client permission.

## Diagnostics (0.6.0)

1. After upgrading, complete a new source scan. The first scan adds callback metadata and rebuilds the index even in incremental mode. Existing test definitions and prior completed results are retained.
2. Run the full suite in Test Studio. Open **Sentinel → Diagnostics** or **Release Gate → Explain results**. Diagnostics compares the latest completed suite to the previous run with the same definitions. A changed scan, edited suite, ongoing job or evidence older than an hour limits the analysis. Refresh after rescanning and retesting.
3. Inspect the line references. For example, a failed hours assertion may show a save callback writing the option, where that callback was registered, and a possible trigger in a second file. A reference is a candidate. It cannot establish which code ran. Runtime Monitor can separately show writes to the same selected key recorded between scan completion and the end of the suite. These events may belong to a different post. No retroactive history is collected.
4. Review each suggested check on a staging copy. The diagnostics feature cannot edit source, repair data, rerun checks or deploy.

Lookup covers the first eight failed or inconclusive option and post-meta assertions, up to eight write/delete sites each and three hook links per site. ACF associations use candidate field names and keys. Hook tracing covers global named functions and simple class methods registered through literal add_action/add_filter calls. Object callbacks, namespaces, nested callbacks, dynamic dispatch, database writes outside recognized APIs and full transitive graphs remain incomplete. Missing references or events do not guarantee safety.

### Connect an assistant

Open **VibePort → Connections → Registered clients** and select **Allow Sentinel access** for a connection you own. Refresh that client's tool list. Ask it to call `sentinel_diagnostics` and distinguish confirmed results from possible causes. The tool has no arguments. Granting proposal privileges alone never enables it. Select **Disable Sentinel access** to revoke the grant immediately. Removing the connection also removes the grant.

Inspect the outgoing summary under **Diagnostics → AI review**. It contains gate state, evidence freshness, result and warning counts, failure categories, test positions, trends, possible writer and hook counts, same-key event counts and fixed suggested checks. File and function names, test names, identifiers, actual values, raw results and trace payloads stay local to this feature. Other VibePort tools have separate permissions.

### Optional direct explanation

On a local, development or staging installation, configure the existing Studio server-side OpenAI key and model. Use HTTPS or a supported local loopback origin. Review the summary, choose **Ask OpenAI to explain** and confirm a single request. If evidence changes, refresh and review it again. VibePort sends the server-generated summary and a fixed prompt to the Responses API with storage disabled in the request. Provider terms and charges can apply. Output is displayed as plain text for human review. Verify hypotheses before making changes. A connected MCP client cannot invoke this paid action.

## Validate staging (0.7.0)

Configure at least one assertion in Test Studio on an authorized local, development or staging copy. Open **Release Gate → Validate staging**. Keep this screen open while VibePort scans the active source, runs the full saved suite and checks whether the gate refers to this scan and run. The first scan after upgrading rebuilds the parser index. Later scans can reuse unchanged files.

Use **Cancel validation** to stop after the current request. If a browser closes or loses connectivity, inspect Overview and Test Studio for an unfinished scan or suite. Resume or cancel it there, then start a new validation for fresh evidence. Cancellation creates no successful validation. The general gate can still describe a previous completed run. Check its warnings for excluded files and coverage limits.

For unattended local use, run `wp vibeport sentinel staging validate` from the WordPress installation. It writes outcome totals, gate reasons and warnings to standard output and exits nonzero on blocked evidence or errors. This command does not deploy, change the staging environment setting, make a Git comparison or enforce the separate Git policy. Keep using `changes check` when reviewing a specific commit. HTTP assertions may send same-site GET requests. No AI connection is needed.

### Compare completed runs

Open **Test Studio → Compare completed runs** once there are two completed runs. Select the earlier baseline and later result. The ten most recent completed runs are retained. Tests use their saved IDs, even if Git prioritization changed execution order. Removing and recreating an assertion with the same display name produces a removal and an addition. A pass followed by a failure is a regression. A failure followed by a pass is a recovery. Inconclusive results never count as recoveries. Duration differences are observations, not performance guarantees.

### Trace upstream hooks

In **Impact Lab**, choose an identifier type and analyze the literal name. For example, an option write in a global function can be triggered by an action, which is emitted inside a second named callback. The upstream view connects registered callbacks and trigger locations. Select a hook to inspect its own impact. The JSON export includes this local evidence and may contain private paths and identifiers.

Traversal is limited to 100 selector variants, 20 named roots, 60 links and four upstream levels. Repeated callbacks are expanded once. Global functions, literal registrations and indexed emitters are candidates only. Dynamic hooks, object callbacks, closures, namespaced callbacks, external dependencies and code outside the scan can be missed. A missing trigger cannot establish safety.

## Class callbacks and test priority

After upgrading to 0.8.0, run a new scan. The first scan rebuilds older indexes. The scanner recognizes methods on top-level global classes with registrations such as `'Clinic::save'`, `[Clinic::class, 'save']`, `array('Clinic', 'save')` and `[self::class, 'save']` within the class. Resolution is approximate. Variable objects, namespaces, alias resolution, inheritance, dynamic dispatch and actual callability can be missed.

In Release Gate, load a Git report. A verified file with a direct selector match takes priority over a matching hook registration or emitter discovered upstream. Within each group, a failed or inconclusive result from the most recent completed run takes priority. Matching uses the saved test ID. Every test still runs once. Inspect the hook name and level in the report and confirm the path in Impact Lab. Only verified current PHP files contribute matches.

## Signed staging reviews

Use two isolated installations for this preview. One must be configured as `staging` and the other as `production` in WordPress. Use different site URLs, unique WordPress salts, private backups and trusted administrator sessions over HTTPS. Both need the native PHP sodium extension. Local and development environments still support validation. The signing controls only appear on staging. Never relabel a live site to run tests.

1. Open **VibePort → Sentinel → Release Gate** on staging. Select **Create signing key**. Copy the public key directly from the trusted dashboard.
2. On the production simulation, verify all 64 characters using a trusted channel, then **Pair staging** and **Request review**. Transfer the one-time review code to the staging administrator.
3. Create assertions in **Test Studio** and **Validate staging**. To include a Git head, use a fresh scan and the Git report’s full-suite action instead. The ordinary validation flow has no Git identity.
4. Paste the code on staging. Choose **Sign passing report** and copy the signed text privately to the reviewer. The code binds this report to one request. A still-fresh earlier run can be signed for a new request.
5. On the production simulation, paste it under **Signed staging report** and choose **Verify report**. Review the original tests and any coverage warnings on staging. Choose **Approve evidence** or **Reject review**. Approval records an administrator decision on this report only. The local production test gate remains blocked by design.
6. Use **Revoke approval** to withdraw a decision or **Unpair staging** to invalidate the review and remove trust. Key rotation on staging cannot notify the other site. Unpair the old key there and verify the new key before pairing again. Repeat after a URL or salt change, site restore or suspected compromise.

The request and the scan and test evidence each expire after one hour. The earliest expiry wins. There is no background connection, remote access, content transfer or deployment. The signature authenticates a statement from the paired signer. A compromised signer can make false claims. Verify code and data separately. The report cannot detect later changes or withdrawals on staging, establish production parity or prove which artifact is deployed.

The report includes a random request code, scan and run IDs, test count, timestamps, coverage flag, optional Git head and Git warning count. It is signed, not encrypted. Keep it private. The signing identity uses a random non-autoloaded option with the staging URL and WordPress auth salt. Production stores the public key, current review and up to 20 local activity entries with admin IDs, timestamps, action names, key prefixes and run IDs where available. Expired records remain historical. Uninstall removes the module options. No key material or review actions are exposed through the assistant tools.
