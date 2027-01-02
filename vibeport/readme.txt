=== VibePort — AI Workspace ===
Requires at least: 6.5
Requires PHP: 8.1
Stable tag: 0.12.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Propose and review WordPress edits, design pages, build interactive mini apps and collect feedback on drafts.

== Description ==

An independent beta for staging. Use the local workspace, a compatible MCP assistant or the optional OpenAI integration. Site administrators control permissions and review proposed changes in WordPress. Some changes cannot be undone. Keep a separate backup.

== Installation ==

1. Upload VibePort-0.12.1.zip on an isolated staging site. Activate it as an administrator. Use a single site with HTTPS.
2. Open VibePort in the admin menu and select Try a sample draft.
3. Read guide/START-HERE.md, guide/FEATURES.md, guide/TOOLS.md and guide/SENTINEL.md. Start with the minimum permissions you need.

== External services ==

Optional site health reporting sends the HTTPS home address, WordPress, PHP and VibePort versions, environment type, saved test count and latest completed suite outcome to the configured VibePort workspace. See guide/START-HERE.md for consent, credential storage, disconnect and expiration.

The sample draft, calculator and manual brief editor work locally. Copying a brief to a chat provider shares that text with the provider. A connected assistant receives the output of the tools it calls within its permissions. Guest links expose the snapshot and any associated discussion to anyone who has the link.

Sentinel Diagnostics can send a redacted report and a fixed review prompt to the OpenAI Responses API after administrator confirmation. This requires configured Studio credentials on an eligible non-production site. API charges may apply. Separately, a client with an explicit Sentinel grant can read the redacted report.

Optional direct generation sends the brief, site details, selected content or styles and workspace instructions to the OpenAI Responses API when requested with consent. See https://openai.com/policies/terms-of-use/ and https://openai.com/policies/privacy-policy/

Optional tools can request data about a published URL from Google PageSpeed, search terms from Pexels or file data from Figma. Requests can include server-side credentials for the respective provider. See https://developers.google.com/terms and https://policies.google.com/privacy , https://www.pexels.com/terms-of-service/ and https://www.pexels.com/privacy-policy/ , https://www.figma.com/legal/tos/ and https://www.figma.com/legal/privacy/

Software directory and installation tools use WordPress.org and the WordPress update system. See https://wordpress.org/about/privacy/ . Image import contacts the URL you select. Fleet requests send approved arguments and site-specific tokens to the WordPress sites configured by your operator.

Independent mode is the default. If an operator configures licensing, verification sends a site URL digest and the license credential to that operator's server. Optional checkout and billing use Stripe on that service. See https://stripe.com/legal and https://stripe.com/privacy . Check the operator's additional terms before use.

== Sentinel module ==
Sentinel is local to the existing VibePort admin workspace. It indexes supported PHP references, captures ACF definitions, compares standard active-theme ACF JSON, and reports potential change impact. Incremental scans reuse unchanged content hashes. Source files are never executed or modified by Sentinel. Module-owned indexes and options are stored in the local database; no source or reports are automatically sent to MCP or AI services. Read guide/SENTINEL.md for scope, privacy, limits and staging-only testing.

Runtime Monitor is disabled by default and can observe selected hooks and option/post-meta write events for the initiating administrator on local, development or staging sites. Regression Studio runs local assertions in batches; the release gate evaluates evidence and never deploys. The optional metadata manifest can compare two authorized source snapshots without modifying either site.

== Changelog ==

= 0.12.1 development preview =
* Recover interrupted pairing, retry disconnects, restore hourly events and show delivery failures. Upgrade the account service first.

= 0.12.0 development preview =
* Pair a site with your own VibePort website for opt-in, outbound hourly health summaries and per-site revocation.

= 0.11.0 development preview =
* Test WooCommerce blocks, variations, WPForms and navigation on disposable sites. Schedule suites in Test Studio.

= 0.10.0 development preview =
* Test WooCommerce cart and checkout pages and Contact Form 7 in disposable browser fixtures.
* Compare installed plugin files with a ZIP using WP-CLI and export a client QA report.
* Delegate pending release decisions to a VibePort Release Reviewer.

= 0.9.0 development preview =
* Bind signed reviews to a ZIP checksum and optionally require a second administrator.
* Check WooCommerce product prices and stock status on staging.
* Evaluate three viewport comparisons from the optional local screenshot service. No screenshot upload is required.

= 0.8.0 development preview =
* Recognize global class callbacks and rebuild the reference index on the next scan.
* Prioritize direct and indirect Git matches using recent test results.
* Add optional signed staging reviews with manual pairing, expiry and revocation. This requires PHP sodium on both sites. No automatic transfer or deployment occurs.

= 0.7.0 development preview =
* Follow multi-level hook paths with source references and cycle protection.
* Compare retained test runs and distinguish additions, removals, failures and recoveries.
* Run a fresh staging scan and test suite together in Release Gate or WP-CLI.

= 0.6.0 development preview =
* Relate failed checks to possible write paths, hook registrations and observed key events.
* Add per-connection MCP diagnostics and optional, confirmed OpenAI explanations.
* Rebuild the callback index on the first scan after upgrading.

= 0.5.0 development preview =
* Compare committed PHP changes with the active source index and prioritize related regression tests.
* Add local Git report generation, full-suite release checks and opt-in strict CI policy.

= 0.4.0 development preview =
Adds bounded runtime hook and change-event tracing, regression assertions, run history, release evidence gate, portable snapshot comparison, WP-CLI commands and upgraded test fixtures.

= 0.3.0 development preview =
Integrates Sentinel into the existing workspace with incremental scans, ACF inventory and definition audit, impact reports, source evidence, local admin session permissions and WP-CLI.

= 0.2.0 =
Adds a tool runner and Studio workflows, visual editing, builder integrations, design presets, mini apps, guest reviews, site management, commerce and optional agency tools. The feature matrix describes tested paths, limits and missing features.

= 0.1.0 =
First staging beta with a local review queue, MCP, content editing and project ZIP exports.
