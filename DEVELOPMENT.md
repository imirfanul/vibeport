# VibePort development guide 0.10.0

Use **VibePort-0.10.0.zip** for WordPress installation. Keep the toolkit on your development computer outside the web root. The plugin runs on a single WordPress site. Its default independent mode requires no billing service, Node.js, Composer, WPVibe or Respira credentials.

- **vibeport/** contains the exact source shipped in the installable plugin. See **guide/START-HERE.md** for setup, **guide/FEATURES.md** for the test boundaries and **guide/TOOLS.md** for all 380 declared operations.
- **companion/** contains the optional Node.js MCP adapter and a staging copy utility.
- **service/** contains two optional programs for visual regression checks and Stripe-backed subscription licensing. Read **service/README.md** before configuring them.
- **runtime/** contains the local test suite for Playground and Chromium. **verification/** summarizes the results. The installation archive and its checksum are in **dist/**. The larger multi-plugin WordPress 7.2 environments, databases, licensed products, accounts and private site configurations are excluded.

## Build a fresh WordPress archive

From the repository root, run the build below. It normalizes ZIP metadata and file order, updates the checksum and runs preflight. Use the same Python and zlib versions when comparing rebuilt digests.

    python3 verification/build-release.py

The plugin loads namespaced PHP modules from inc. Its catalog defines the common tool arguments for Studio, the tool runner and MCP. Review snapshots use local non-autoloaded options. Proposals require a local administrator decision. Selecting a WordPress permission group grants the associated tools to existing eligible connections too. Revoke connections you no longer need.

## Repeat the portable suite

Use Linux and Node.js 24. Test fixtures are created on a disposable WordPress 6.5.5 Playground site backed by SQLite. Run these commands from the toolkit folder. Omit the export to verify the source directly.

    cd runtime
    npm ci --ignore-scripts
    export VP_ZIP=/absolute/path/to/VibePort-0.10.0.zip
    VP_PHP=8.1 node tests.mjs
    VP_PHP=8.3 node tests.mjs
    npm install --no-save --ignore-scripts playwright@1.62.1 @sparticuz/chromium@143.0.4
    node layout.cjs

The suite tests both generated project types, the MCP route, a loopback desktop adapter, admin forms and plugin-specific checks. WordPress network calls are blocked. OpenAI responses and selected builder records in Playground are fixtures. The Chromium layout test reads the rendered admin view files created by tests.mjs. It checks phone and desktop widths, form controls, filtering and preview text.

The WordPress 7.2 integration checks ran separately with actual public plugins, including WooCommerce and Elementor. The portable suite does not install or recreate those environments. The MariaDB document tests exercise stored fixtures. Review the distinction between these tests and full native editor coverage before using them in marketing.

## Make an isolated local staging copy

Use Python 3, PHP and a working WP-CLI executable. The utility reads the original WordPress installation, so start with an authorized, trusted single-site copy. Run inside a private development environment with outgoing connectivity restricted. The destination must be a fresh directory outside the source. These commands assume you are in the toolkit root.

    python3 companion/staging/clone.py /absolute/wp /fresh/private/clone --url http://127.0.0.1:8188 --wp /path/to/wp
    php -S 127.0.0.1:8188 -t /fresh/private/clone companion/staging/router.php

For SQLite, install the official SQLite Database Integration drop-in in the source first. For MySQL or MariaDB, append the following argument to the first command.

    --mysql-config /private/dedicated-staging-wp-config.php

Supply a complete staging wp-config.php pointing to a separate, empty database. Use the same table prefix, unique keys, no source credentials or fixed production URLs, and no absolute paths into the source. Omit WP_HTTP_BLOCK_EXTERNAL, DISABLE_WP_CRON, AUTOMATIC_UPDATER_DISABLED, WP_ENVIRONMENT_TYPE and WP_DEBUG from that config because the utility defines them. Use a database user restricted to the staging database and install the client programs required by WP-CLI for export, import and queries.

The utility rewrites site URLs, clears VibePort options, transients, login session tokens and application passwords, and blocks standard WordPress mail and HTTP calls in the copy. The copy may still contain user data, password hashes, personal uploads, plugin secrets and executable code. Other plugins can use their own network clients. Never expose this server publicly. Inspect your copy, replace sensitive integrations and remove the staging copy and its dedicated database when done. This is a one-way local cloning utility. It has no production synchronization function.

## Manage separate WordPress installations

Use a distinct VibePort token from each destination site. On the controlling site, add a server-side configuration such as the following before WordPress loads.

    define('VIBEPORT_SITES', [
        'client' => [
            'url' => 'https://staging.example/wp-json/vibeport/v1/mcp',
            'token' => getenv('VP_CLIENT_TOKEN'),
        ],
    ]);

Start with read access and enable the agency tools. Try team_sites, fleet_status and fleet_read. The controller uses the first 20 configured aliases and accepts up to eight destinations in one proposal. For a write, issue a separate proposal token at the destination and use fleet_propose or fleet_update. Approval on the controller queues requests at the destinations. Review each request on each site. If a request times out, check the destination queue before retrying.

To expose a specific public WordPress ability, assign VIBEPORT_ABILITIES an associative array mapping its registered name to 'read' or 'propose'. Read calls require an ability declared read-only. Check the implementation and its permissions first. Enabling third-party code can have effects outside WordPress.

## Optional provider configuration

Store secrets in your hosting environment. Set the corresponding PHP constants before WordPress loads. Enable the relevant tools in Settings. The plugin accepts VIBEPORT_OPENAI_KEY and VIBEPORT_OPENAI_MODEL for Studio, VIBEPORT_PEXELS_KEY for stock image searches, VIBEPORT_FIGMA_TOKEN for authorized frame retrieval and an optional VIBEPORT_PSI_KEY for PageSpeed. Never include tokens in briefs or source control. Each provider's terms, account permissions and usage limits apply.

This is an independent staging beta under GPL-2.0-or-later. See vibeport/LICENSE.txt. Native coverage is incomplete. Verify backups, access rules, integration compatibility and the specific commercial workflows you intend to offer before launch.

## Sentinel local QA (0.3.0 feature branch)
Run from runtime/ after installing the already declared dependencies: `VP_PHP=8.1 node sentinel-tests.mjs` and repeat for 8.3. The suite creates disposable WordPress instances, uses mock ACF functions, creates synthetic theme JSON and checks source indexing, incremental invalidation, cancellation, permissions, and admin tab rendering. Existing `node tests.mjs` remains the regression suite for the VibePort workspace.

## 0.4.0 runtime, regression and manifest QA

From runtime/ after installing the already declared dependencies:

```sh
VP_PHP=8.1 node sentinel-runtime-tests.mjs
VP_PHP=8.3 node sentinel-runtime-tests.mjs
VP_PHP=8.3 node sentinel-upgrade-tests.mjs
VP_PHP=8.3 VP_ENVIRONMENT=production node sentinel-upgrade-tests.mjs
VP_PHP=8.3 node sentinel-tests.mjs
VP_PHP=8.3 node tests.mjs
node --check ../vibeport/assets/sentinel/admin.js
```

The runtime fixture uses an actual anonymous/admin request to a disposable WordPress instance. All public-page HTTP assertions use an injected response fixture; no external traffic. Upgrade QA starts with the committed 0.3.0 distribution and verifies existing records remain after loading 0.4.0. Do not copy test fixtures into a live WordPress document root.

## 0.5.0 Git impact and release policy QA

From runtime/ with the locked dependencies installed, Git and Python 3.9+ available, run the following commands.

```sh
VP_PHP=8.1 node sentinel-changes-tests.mjs
VP_PHP=8.3 node sentinel-changes-tests.mjs
```

The fixture creates a temporary Git repository and compares committed PHP bytes with a disposable WordPress index. It exercises REST authorization, prioritization, a simulated ACF definition, rejected paths, mismatches and policy exit codes. The PHP fixture captures registered CLI callbacks. Set VP_SUMMARY to a private file path for the passing fixture summary. Repeat the runtime, scanner and workspace commands above. The upgrade runner now starts from the 0.4.0 ZIP.

Additional local smoke test for this milestone used native PHP 8.4, WP-CLI 3.0.1 and MariaDB 11.8.9 with an isolated WordPress install. Two assertions were configured, one for a changed MU plugin option and one for an unrelated post status. The CLI verified the committed blob and both results. On a full WordPress 7.2 core checkout, Chromium loaded Release Gate, uploaded the report, checked viewport widths of 1280 and 390 pixels and ran the prioritized suite. This manual test requires a separate disposable site. The GitHub Actions staging workflow needs an isolated runner and is supplied as a template only.

## 0.6.0 diagnostics and packaging

Run the following after installing runtime dependencies. Also repeat the existing scanner, changes, runtime, production guard and workspace suites on each supported PHP runtime.

```sh
(cd runtime && VP_PHP=8.1 node sentinel-diagnostics-tests.mjs)
(cd runtime && VP_PHP=8.3 node sentinel-diagnostics-tests.mjs)
(cd runtime && VP_PHP=8.3 node sentinel-upgrade-tests.mjs)
python3 verification/check-release.py
(cd runtime && VP_ZIP=../dist/VibePort-0.6.0.zip node tests.mjs)
```

The upgrade runner starts from the 0.5.0 archive, checks review and index preservation and exercises the first rescan with callback metadata. Diagnostics QA uses a real WordPress request to write a fixture option, two authenticated MCP clients and administrative form submissions. Provider responses and errors are intercepted locally. No live API key is needed. The native PHP 8.4/MariaDB smoke test upgraded a temporary 0.5.0 installation, reproduced a failed assertion and checked Diagnostics and summary redaction in Chromium at 1280 and 390 pixels.

## 0.7.0 validation and release checks

Run `VP_PHP=8.1 node sentinel-validation-tests.mjs` and `VP_PHP=8.3 node sentinel-validation-tests.mjs` from runtime/ alongside the existing test suites. The fixture uses a disposable WordPress installation with synthetic PHP sources. It exercises cyclic hooks, traversal limits, stale parser versions, historical test identity and cancellation. The 0.7.0 upgrade fixture started with the committed 0.6.0 ZIP.

Run `python3 verification/check-release.py` from the repository root and install the archive into the workspace test fixture with `(cd runtime && VP_ZIP=../dist/VibePort-0.7.0.zip node tests.mjs)`. See verification/README.md for manual review items.

### Optional ACF compatibility check

Use only a disposable local or development WordPress site with WP-CLI, VibePort and ACF active. Copy `runtime/fixtures/sentinel-acf.php` to that site's mu-plugins directory. From the repository root run the following, replacing the local path with the disposable site directory.

```sh
VPS_DISPOSABLE_TEST=1 wp --path=/absolute/disposable-site eval-file "$PWD/runtime/sentinel-acf-compat.php"
```

This replaces the disposable index, registers a local test field, adds a temporary draft, exercises the two callbacks and checks both ACF and post-meta values. The script deletes its own draft after the check. Discard the test installation afterwards. The fixture is outside the installable ZIP. This case covers a text field and does not exercise licensed ACF Pro features.

## 0.10.0 signed ZIP, visual and WooCommerce checks

Run the portable tests above against the new archive. From `runtime/`, run `node sentinel-upgrade-tests.mjs` for the 0.9.0 migration, `VP_ENVIRONMENT=production node sentinel-upgrade-tests.mjs` for execution restrictions, and `node sentinel-validation-tests.mjs` for class ownership, indirect Git candidates, stale hashes, history and complete suite ordering. Repeat with `VP_PHP=8.1` and `VP_PHP=8.3`. Compatible 0.9.0 index entries should be reused on the next scan.

Run `php runtime/sentinel-integrity-test.php` with PHP zip to check a stable match, an edit during comparison and separate lists of differing files. It creates and removes a private temporary plugin folder.

### Optional native browser test

Use only fresh disposable fixtures. The script changes the signer and approval records and forces expiry in the simulated production database. Do not supply existing credentials, real sites or a public server.

1. Install two independent empty WordPress sites under a private temporary directory, using subdirectories `site/` and `prod/`. Use separate databases or prefixes. Install the release ZIP on both. Configure `WP_ENVIRONMENT_TYPE` as `staging` and `production` respectively. Use PHP with sodium and zip. Disable external network calls and cron.
2. Serve them exclusively on loopback at `http://127.0.0.1:18775` and `http://127.0.0.1:18776` respectively. Use disposable admin ID 1 with login `admin`. Store the random test password shared by both fixtures in a private file named `admin` beside the two directories. Create a separate production fixture user named `reviewer` with the role `vbp1_reviewer`. Store its random password in the private file `reviewer` next to `admin`. Leave Test Studio empty. The test seeds and validates its own unique assertion on staging.
3. Install Python Playwright and Chromium. Set `VPS_QA_ROOT` to the private directory. Ensure a trusted `wp` executable is on PATH. Optionally set `VPS_CHROMIUM` to an explicit Chromium executable.
4. From the repository root run `VPS_DISPOSABLE_TEST=1 python3 runtime/sentinel-review-tests.py`. The fixture pairs the sites through the browser, verifies ZIP binding, compares solo and team review, exercises the Test Studio uploader and checks desktop and narrow viewport widths. The dedicated reviewer signs in separately, verifies the ZIP and approves from Release review. The fixture checks the approved archive against the installed plugin and downloads the QA report. Discard both installations and all temporary data afterwards.

No reviewer action publishes, deploys, syncs or queries the other site. Production keeps an advisory local decision. No hosted infrastructure or external AI account is necessary.

### Additional native tests

Use a fresh disposable installation in local or development mode with the current VibePort ZIP, WooCommerce and an empty Test Studio suite. Run the following from the repository root. The test creates and deletes a draft product and test definitions. It changes local run history.

    VPS_DISPOSABLE_TEST=1 wp --path=/absolute/disposable-site eval-file "$PWD/runtime/sentinel-woo-compat.php"

In `service/` install the locked dependencies and Chromium as described in the service README. Run `node capture-test.mjs` to verify a stable page, a deliberate background color change at three widths, baseline URL mismatch and stale result removal. Use a separate directory for each test. Follow the [Sentinel guide](vibeport/guide/SENTINEL.md#visual-comparison) to run the browser and import the summary through WP-CLI. Do not send browser captures or customer data to GitHub.

### Disposable end-to-end journey fixture

Create a fresh local WordPress fixture with a loopback home such as `http://127.0.0.1:18775`, working post-name permalinks, a default theme and only WooCommerce, Contact Form 7 and VibePort active. Use an isolated database and unique credentials. Disable external network calls and cron. Set `VIBEPORT_DISPOSABLE_JOURNEYS` to true only in this fixture. The following command creates a product, changes the cart and checkout pages, adds a form, registers two tests and flushes rewrite rules. Destroy the entire fixture after testing. If setup fails partway through, start with a fresh site and database. The fixture refuses repeat runs.

    VPS_DISPOSABLE_TEST=1 wp --path=/absolute/disposable-site eval-file "$PWD/runtime/sentinel-journey-fixture.php"

Run both commands in [the browser guide](service/README.md#disposable-browser-journeys). Import each output using its corresponding saved test UUID. Execute `wp vibeport sentinel test run` and confirm both checks pass and the order list is still empty. Keep reports and databases out of version control.

## 0.11.0 acceptance runs

Use a fresh, disposable, site-root WordPress installation bound only to 127.0.0.1 with an empty database, the default theme, activated WooCommerce with default Cart and Checkout blocks, WPForms Lite, and the 0.11.0 ZIP. Set `WP_ENVIRONMENT_TYPE` to `local`, `WP_HTTP_BLOCK_EXTERNAL`, `DISABLE_WP_CRON` and `VIBEPORT_DISPOSABLE_JOURNEYS` to true. Enable post-name permalinks. Do not supply payment credentials or other integrations. Use another isolated site for the classic cart fixture.

The fixture makes this disposable store visible to guest requests on loopback. It creates synthetic products, pages, a form and saved assertions. Discard the site after testing, including after interrupted setup.

    VPS_DISPOSABLE_TEST=1 wp --user=admin --path=/absolute/disposable-site eval-file "$PWD/runtime/sentinel-store-fixture.php"

Use the four commands in [Automated checks](vibeport/guide/SENTINEL.md#automated-checks-in-test-studio), adjusting the port. Import each JSON file into the matching Test Studio assertion and run the suite. Verify the cart contains the selected variation and that the store has no submitted orders. Check that an invalid form fails and that the results contain no submitted field values.

Run the 0.11.0 ZIP through `runtime/tests.mjs` with `VP_ZIP=../dist/VibePort-0.11.0.zip`. Repeat the upgrade, production guard, integration, diagnostics, runtime, changes and validation suites with PHP 8.1 and 8.3. The upgrade begins with 0.10.0. Use the two-site review procedure above for native verification. The site tests run independently following the [service instructions](service/README.md).

### Account and order checks

Prepare another empty, single-site WordPress installation in the same isolated local environment, with VibePort and WooCommerce as the only active plugins. Disable real network and mail delivery. Use the constants above, empty standard tax rates, no products or orders, registration off and the subscriber default role. The home URL must use HTTP on 127.0.0.1 with an explicit port. Use a real, writable wp-content/mu-plugins directory. Run the web server and WP-CLI as the same user. Keep the temp directory private and outside the web root. Install the service dependencies and Chromium, then run from the repository root.

    export VPS_DISPOSABLE_TEST=1 VPS_WP_ROOT=/absolute/disposable-site
    wp --path="$VPS_WP_ROOT" --user=admin eval-file "$PWD/runtime/sentinel-order-test.php"
    node service/sentinel-account-test.mjs

The order test uses a synthetic tax rate, flat shipping, a coupon, the built-in bank transfer gateway and simulated payment status changes. The browser account test creates a temporary must-use plugin to enable registration for the test browser and capture only the synthetic subscriber's password links. Keep all server logs private. These checks do not contact an external mail provider or settle payments. Destroy the entire temporary site, database and logs after the run even if a process exits unexpectedly.

## 0.12.1 health checks

Repeat the 0.11.0 acceptance runs with VibePort-0.12.1.zip. The upgrade fixture now starts from 0.12.0. For end-to-end health checks, install only the latest ZIP on a new disposable single-site WordPress installation under http://127.0.0.1:18781, with a disposable administrator named admin. Configure WP_ENVIRONMENT_TYPE as local, WP_HTTP_BLOCK_EXTERNAL, DISABLE_WP_CRON and VIBEPORT_DISPOSABLE_JOURNEYS as true. In this isolated fixture only, set WP_ACCESSIBLE_HOSTS to 127.0.0.1. Do not define VIBEPORT_WORKSPACE_URL for the fixture. Provide WP-CLI on PATH and install the service dependencies. Run from the repository root.

    VPS_DISPOSABLE_TEST=1 VPS_WP_ROOT=/absolute/disposable-site node service/health-test.mjs

This test runs deactivation and uninstall cleanup, removing VibePort options and tables. Never point it at an existing installation. The test launches a private service on a random loopback port, calls the WordPress administrator handler with a nonce and checks hourly reporting, encrypted storage, revocation and disconnect. It uses a synthetic HTTPS project identity and a loopback transport reserved for local development. Destroy the fixture afterwards. Check a real HTTPS proxy and cron delivery independently before a public launch.
