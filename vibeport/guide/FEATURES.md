# VibePort coverage and gaps

## 0.12.1 development preview

- Test WooCommerce block checkout for simple and variable products on a disposable site.
- Check WPForms inline confirmation, local navigation destinations, page search and uncaught browser exceptions.
- Schedule saved tests through WP-Cron. External browser evidence still expires and needs a fresh capture.
- The optional VibePort website provides accounts, workspaces and invitations. Site projects hold notes and do not grant access to WordPress.

## 0.10.0 development preview

- Compare installed plugin files to a release ZIP with WP-CLI.
- Assign a VibePort Release Reviewer without granting workspace administration.
- Import classic WooCommerce and Contact Form 7 browser results. Export printable, redacted reports from Release Gate.

## 0.9.0 development preview

- Compare the selected ZIP at signing, verification and approval with SHA-256. The archive stays in the browser.
- Request a team review to require an administrator independent of both the requester and importer.
- Check WooCommerce active prices and stock. Import mobile, tablet and desktop screenshot measurements from the optional local capture tool.
- Follow the [Sentinel guide](SENTINEL.md) for setup, limits and upgrade behavior.

## 0.8.0 development preview

- Trace global class methods registered as string or literal array callbacks.
- Run direct Git matches first, followed by hook-related candidates. Previous failures and inconclusive results move up within each group. Every saved test runs.
- Manually pair a staging signer with a production reviewer on two disposable sites. Transfer a signed passing report, then approve, reject or revoke it. See [Sentinel setup](SENTINEL.md#signed-staging-reviews).

## 0.7.0 development preview

- Follow up to four levels of named callback and hook relationships in Impact Lab.
- Compare two saved regression runs by test identity and see regressions, recoveries and test inventory changes.
- Start a new scan, evaluate every saved assertion and check the matching release evidence in one validation run from Release Gate or WP-CLI.

## 0.6.0 development preview

- Diagnostics compares the latest suite against a previous run with the same definitions and highlights failed or inconclusive assertions.
- Inspect possible write and delete sites, named hook callbacks and recorded same-key events locally.
- Share an allowlisted summary with an individually approved MCP client or ask the configured OpenAI model for a review after confirmation.

## 0.5.0 development preview

- Review a Git change report against a completed PHP scan in Release Gate.
- Run matching option and post-meta assertions first, including possible ACF matches, then run every remaining test.
- Apply standard or strict WP-CLI checks with a minimum test count. See the [Sentinel guide](SENTINEL.md#git-change-review-050) for setup and the optional GitHub Actions template.

## 0.4.0 development preview: runtime and regression

- Local, time-limited hook tracing for the initiating administrator, with option/post-meta change events and best-effort source origin.
- No-code regression suite, cancellation/resume, result history and privacy-conscious scalar assertions.
- Evidence-based release readiness with machine-readable WP-CLI exit status.
- Metadata-only comparison of two authorized environment source snapshots.

See [Sentinel](SENTINEL.md) for limits and required testing.

## 0.3.0 development preview: Sentinel module

The existing workspace gains a local-only Sentinel tab for PHP reference discovery, ACF definitions and standard theme JSON comparison, incremental scan snapshots, source evidence, direct reference maps and hypothetical change impact. See [Sentinel guide](SENTINEL.md) for verified scope and known limitations.

## Existing 0.2.0 feature matrix

**Staging beta. Full WPVibe and Respira feature parity is unfinished.** Use this matrix to decide what you can demonstrate, what still needs a licensed installation and where a different workflow is required. The scope references are the public [WPVibe plugin listing](https://wordpress.org/plugins/vibe-ai/) and [Respira tool catalog](https://www.respira.press/tools). Neither provider is required to operate VibePort.

The bundled guide/TOOLS.md indexes 381 declared operations, including 187 reads and 194 proposal actions. Listing, fetching, creating and editing a record are counted separately. A client sees only tools enabled by site settings, WordPress capabilities, available integrations and its permission to propose edits. These numbers do not measure equivalent coverage. The verification logs cover selected workflows.

## Builder support

| Editor | Available in this beta | Boundary of the evidence |
| --- | --- | --- |
| Gutenberg and Site Editor | Inspect and edit blocks, insert supported blocks, draft layouts and work with patterns, templates and navigation through WordPress APIs | Local native drafts and selected REST operations passed. Complex dynamic blocks need native editor verification. |
| Elementor | Create draft layouts, inspect controls, insert supported widgets in containers, edit supported fields and change global colors and typography | Tested using the public plugin, including a rendered button and kit restoration. Pro widgets, dynamic tags, loops and every widget control remain unverified. |
| Beaver Builder | Draft and inspect basic layouts, edit supported nodes | Tested using the public plugin. No full commercial module or responsive control coverage. |
| Kadence Blocks, Spectra, GenerateBlocks and Greenshift | Edit selected heading and text fields | Six block types passed WordPress editor parse and save-format checks. Other blocks and complex controls are outside these checks. |
| Brizy, SeedProd and Visual Composer | Inspect stored text and replace a supported matching phrase in a draft | Tested on stored example records with MariaDB and public plugins. Reopening and resaving them in the vendors’ visual editors remains unverified. |
| Bricks | Inspect structured metadata and change supported existing properties | Tested on example metadata. A real Bricks installation and frontend were unavailable. |
| Divi, WPBakery, Avada and Flatsome | Generate simple shortcode drafts when their matching shortcodes are registered | No licensed native editor tests. Existing complex layouts and arbitrary components need dedicated writers. |
| Oxygen and Breakdance | Recognize builder indicators | No dedicated layout writer. |
| Thrive Architect and YOOtheme Pro | Ordinary WordPress content operations only where the post is compatible | No dedicated native writer. Avoid editing builder-managed data as ordinary post content. |

Use a disposable copy and reopen changes in the page builder before trusting any conversion. Generic content editing cannot preserve every builder's private representation. No paid builders are supplied with this distribution.

## Workflows

| Area | What can be tried | Remaining limitations |
| --- | --- | --- |
| Studio and assistants | Prepare a brief, paste a structured reply, connect a bearer-token MCP client, use the Node bridge, or configure direct OpenAI requests | The HTTP and desktop bridge tests ran locally. Direct AI responses were simulated. Custom OAuth and WebMCP are experimental. Live client and vendor authentication remain unverified. |
| Visual changes | Choose rendered text or a style target, check phone and desktop widths, submit a proposal and undo supported changes | The same-origin preview disables page scripts. Dynamic and repeated content may have no editable source. A selector can become stale after a redesign. |
| Interactive mini apps | Review and preview HTML, CSS and JavaScript, save a version, embed a shortcode, create a draft, roll back or suspend | Six versions per app. The frame is intended for local interaction. No app backend, external dependencies, stored form submissions or arbitrary server code. Review every script before running it. |
| Design and imports | Activate color, size and spacing presets, import supported tokens, inspect semantic HTML or a pasted Figma frame and draft a layout | Structure and styles are simplified. Components, responsive rules, complex vectors and exact page replication are incomplete. Figma API use was not tested live. |
| Review and collaboration | Admin approvals, change comparisons, activity, expiring text snapshots, section comments, team replies, resolution, voting and revocation | Guest links are bearer links to fixed text. No live interactive visual annotations, verified voters, native split testing, invitation delivery or hosted client portal. |
| Content and site settings | Posts, pages, custom types, front page, terms, menu entries, comments, media, revisions, widgets and selected native settings | Native permissions and supported fields vary. Undo is per change. Translation workflows such as WPML and full site migration need more work. |
| Forms and fields | Contact Form 7, WPForms Lite, allowlisted ACF fields and field definitions | Only selected field types and operations. ACF Pro repeater paths need licensed testing. No full conditional logic builder or form delivery verification. |
| SEO and images | Audit page content, inspect links, edit supported metadata, manage redirects, import and transform images | Yoast was exercised locally. Rank Math and provider integrations need independent verification. Comprehensive schema generation and search ranking services are absent. |
| WooCommerce | Product, variation, coupon, stock, shipping, tax, report and selected order and customer API operations | Local product and bulk price changes, restore, coupon, shipping and report checks passed. Payments, live fulfillment, taxes, external side effects and every write route remain unverified. |
| Code and themes | Export a block theme or a fixed-template shortcode plugin, keep a code note, clone or start a theme, edit supported files, switch and restore | PHP theme edits use the WordPress file editor and require trusted code. No general WPCode manager, unrestricted shell or SQL console. Back up before activating or updating software. |
| Agency and maintenance | Branding, playbooks, allowlisted abilities, remote site reports, queued proposals, update requests and selected software actions | Each destination needs its own VibePort connection and approval. No universal rescue or restore service. Production upgrades have not been exercised. |
| Optional toolkit | Local staging clone, screenshot comparisons, automated accessibility checks and a three-plan licensing service | The service needs separate hosting. Billing used simulated Stripe responses. Production checkout, customer recovery, taxes, merchant eligibility and compliance need independent review. |

## What was tested locally

The toolkit includes text logs for the following checks. External accounts and customer sites were not used.

- WordPress 6.5.5 with PHP 8.1 and 8.3 in Playground, including ZIP activation, permission checks, admin forms, HTTP MCP, the desktop adapter and both generated project types.
- WordPress 7.2 and PHP 8.4 with the public plugins on a disposable site. The separate MariaDB checks use example records for three document builders.
- Chromium tests for the visual editor, review and undo, selected library blocks, mini app and guest feedback. The narrower layout checks use PHP-rendered admin views at 390 and 1150 pixels.
- Independent local clones for SQLite and MariaDB. Screenshot checks on a test page at 390, 820 and 1440 pixels detected an intentional styling change. The accessibility tool also flagged a list issue in the test theme at the two larger widths. No site-wide accessibility certification is implied.
- Simulated Stripe Checkout, subscription checks, seat limits and release, the billing portal and a locally signed cancellation webhook. No subscription or payment was created.

## Before a commercial launch

First verify native save, reopen, render and undo in each builder you intend to advertise. Then test your chosen AI provider, permission boundaries, sensitive data handling, upgrades, backups and recovery on a dedicated staging account. For paid plans, test the complete purchase, cancellation, renewal, refund and support flow in the payment provider's test environment. Review externally hosted services and backups before processing client data.
