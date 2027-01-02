# VibePort release checklist

The first sales channel is VibePort's own website. WordPress still installs one plugin. The web service and Chromium runner are separate programs. A local pass covers the named fixture only. An unchecked item needs implementation or further verification before advertising that capability.

## Direct website and customer accounts

- [x] Public landing page, feature descriptions, expandable example report, integration directory, preview prices, setup guide, journal, change log, FAQ, support and policy pages. See `service/site/pages.mjs`.
- [x] Check the downloadable archive against the committed SHA-256 list and serve the identical public ZIP. Run `node service/site-test.mjs`.
- [x] Verify account email by single-use link. Test sign-in, sign-out, password recovery, old session invalidation and account removal using a private test mailbox.
- [x] Create workspaces, invite verified addresses, change roles, remove members and enforce project isolation. Store HTTPS site records and shared instructions.
- [x] Handle private support tickets, replies and closure. Test owner restrictions and customer isolation.
- [x] Simulate Checkout, three plans, invoice links, the Stripe billing portal, subscription deletion, replacement keys, site limits, paid invoices, duplicate notifications and delayed payment failures. Run `node service/tests.mjs`.
- [ ] Confirm a supported merchant account and currency, approved pricing, billing intervals, taxes, regional availability and actual test credentials. Run the complete provider sandbox lifecycle including failed renewal, upgrade, downgrade, discount, cancellation, refund, invoice, lost browser session and recovery.
- [x] Provide hosted client reviews for verified accounts. Verify checksum matching, comments, approve and request-changes decisions, access revocation and project isolation.
- [x] Implement database readiness and online encrypted SQLite backup. Restore to a separate local instance and verify stale session rejection, recovered project data, damage detection and overwrite prevention.
- [ ] Connect verified HTTPS hosting, persistent storage, scheduled off-site backups, production restore drills, monitoring, mail provider and sender domain. Test actual email verification, invitation and recovery delivery. Review link handling, retention, rate limits and account removal.
- [x] Provide private owner reports and CSV exports for recorded invoice payments and daily license checks by plan. Verify date boundaries, currencies, duplicate events and access restrictions.
- [ ] Finalize reviewed terms, privacy, refund and support policies, refund operations, plan administration, release publishing and customer notifications.
- [x] Share one project’s URL and notes with a verified account. Test read and edit roles, revocation, leaving, wider membership changes and stale saves without giving access to other projects.
- [x] Print agency-branded client release records with request-time branding and access checks. Verify PDF rendering and omission of private workspace fields.
- [x] Pair an actual WordPress fixture with a project using a single-use code and a scoped reporting credential. Check data limits, expiry, tenant isolation, stale reports and revocation in both directions.
- [ ] Verify site reporting on hosted HTTPS with real cron delivery. Add live page annotations, extended usage statistics and AI settings. Validate tenant isolation on the hosted instance.
- [ ] Test automatic WordPress updates from the release channel, backup and failed-update recovery. Validate multisite network activation before advertising it.

## Sentinel and deployment

- [x] Verify classic cart, Cart and Checkout blocks, the matching variation in the Store API, Contact Form 7, WPForms Lite, selected internal navigation links, WordPress search and uncaught JavaScript errors during new journeys. See `runtime/sentinel-store-fixture.php` and `service/flows.mjs`.
- [x] Opt in to hourly, twice-daily or daily suites. Verify nonce checks, overlapping manual runs, failure, recovery and disabling the schedule. Browser reports still expire.
- [x] Exercise disposable orders, coupon and duplicate rejection, calculated shipping and tax, bank transfer, simulated failed payment and retry, completion and cleanup. See [order checks](DEVELOPMENT.md#account-and-order-checks).
- [x] Test WordPress subscriber registration, password setup, login, password reset and replacement login with a local test inbox in Chromium.
- [ ] Test a gateway sandbox, asynchronous payment failures, refunds and actual fulfillment integrations without contacting customers.
- [x] Audit linked internal HTML pages on an opted-in copy. Exercise nested 404s, missing anchors, duplicate titles and descriptions, headings, image alt attributes, redirection, bounds and private output.
- [ ] Test Gravity Forms, Fluent Forms, conditional form rules, external test inbox delivery and unlinked, dynamic, multilingual and external link coverage.
- [ ] Extend PHP analysis to wrappers, aliases, dynamic calls, namespaced classes, object callbacks, closures, deeper dependency graphs and history-based selection. Cover JavaScript and builder database references, affected page discovery and a navigable graph. Measure false positives on representative sites.
- [ ] Add request and plugin profiling, memory, slow queries, AJAX, authorized REST, cron failures, broader metadata, PHP warnings and conflict analysis. Verify redaction, overhead and bounded retention.
- [ ] Verify remote staging provisioning, isolated CI, staging sync, selective database migration, pre-release backups, deployment, health checks, automatic and manual rollback, notifications and interrupted-job recovery. Practice failure and restore on an isolated host.

## Editing and integrations

- [ ] Validate ChatGPT OAuth, Claude and other MCP clients, live provider output, direct provider selection, conversation history, usage and budgets. Test AI-generated assertions, diagnostics, proposed repairs, release summaries, permissions and data minimization.
- [ ] Check licensed ACF Pro repeater paths, nested flexible layouts, relationships, conditional logic, migrations, orphaned fields and custom tables.
- [ ] For every builder, open, edit, save, reopen, render at mobile and desktop widths and undo. Use the [coverage matrix](vibeport/guide/FEATURES.md) for the actual implementation boundary.
- [ ] Expand Gutenberg dynamic blocks, Elementor Pro widgets, loops, dynamic tags, Beaver Builder commercial modules, Kadence, Spectra, GenerateBlocks and Greenshift controls.
- [ ] Verify Brizy, SeedProd, Visual Composer and Bricks in their native editors. Implement and test full native writers for Divi, WPBakery, Avada, Flatsome, Oxygen, Breakdance, Thrive Architect and YOOtheme Pro.
- [ ] Expand dynamic and repeated visual editing, selector recovery, responsiveness, animation controls, reusable components, design tokens and live Figma imports.
- [ ] Extend site-wide SEO, Rank Math validation, schema, sitemaps, keyword reports, duplicate detection, internal linking, Analytics, Search Console, WPML and Polylang.

## Release readiness

- [ ] Complete independent security, WordPress coding standards, accessibility and privacy review. Validate permissions, API access and handling of customer data with separate test tenants.
- [ ] Verify shared hosts, large installations, constrained memory, additional PHP, WordPress, MySQL and MariaDB versions, backups and recovery. Repeat on representative connected sites.
- [ ] Complete setup wizard, onboarding, documentation, screenshots, video, public sandbox, comparison material and external beta feedback.
- [ ] Release candidate sign-off requires traceable test results for the exact distributed package. Review any later marketplace's current submission rules, third-party licenses and support commitments before submission.
