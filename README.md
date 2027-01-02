# VibePort

**A self-hosted WordPress workspace for AI-assisted editing, visual design and code review.**

Turn a brief into a page draft, adjust a heading on mobile or build an interactive quote calculator. Your assistant proposes the change. You inspect it in WordPress and decide what goes live.

[**Download VibePort 0.12.0 for WordPress (development preview)**](dist/VibePort-0.12.0.zip) · [Features](#features-and-capabilities) · [Install](#installation) · [How it works](#how-vibeport-works) · [Examples](#practical-examples) · [Tool catalog](vibeport/guide/TOOLS.md)

> [!IMPORTANT]
> **0.12.0 Sentinel development preview:** Test classic and block checkout, variations, Contact Form 7, WPForms, navigation and search on a disposable clone. Schedule saved suites in Test Studio. Export a printable QA report, assign a dedicated release reviewer and compare installed files with the approved ZIP. Signing requires native PHP sodium. Browser checks use the [optional local runner](service/README.md#disposable-browser-journeys), which supports custom text and email field names. Sentinel remains part of the single VibePort plugin. Read the [Sentinel guide](vibeport/guide/SENTINEL.md) and [development roadmap](ROADMAP.md).

> **VibePort is a staging development preview.** Start on a copy of your site with a restorable backup. Some actions affect published content immediately after approval. Check [builder compatibility](#builder-compatibility) before editing a client site.

| WordPress | PHP | Site | License |
| --- | --- | --- | --- |
| 6.5 or later | 8.1 or later | Single site with HTTPS | [GPL-2.0-or-later](LICENSE) |

## Self-hosted VibePort website

Use [Site health](vibeport/guide/START-HERE.md#pair-a-site-for-health-reporting) to pair a project for outbound WordPress status reports.

The [website and account service](service/README.md) runs separately from the single WordPress plugin. It includes the public site, verified accounts, project notes, client release reviews, role-based teams, invitations, private support, subscription management and a checksum-verified ZIP download. Billing is disabled by default. See the [launch checklist](LAUNCH.md) for remaining verification and product scope.

Run the [internal link and SEO audit](service/README.md#audit-internal-links-and-seo-on-a-disposable-site) on a disposable copy for a private report of broken links, missing anchors and metadata problems.

## Choose where to start

| I want to… | Start here | What I need |
| --- | --- | --- |
| See how approval and undo work | [Try a sample draft](#your-first-draft) | WordPress administrator access |
| Turn a prompt into a page | [Use Studio](#create-a-page-with-studio) | A chat assistant, or the example JSON below |
| Work from my AI client | [Connect over MCP](#connect-an-ai-assistant) | A compatible client and a site token |
| Generate directly in WordPress | [Configure OpenAI](#optional-direct-generation) | An API key and a compatible model |
| Build without an AI account | [Try the practical examples](#practical-examples) | The relevant tools enabled in Settings |
| Check a page builder | [See compatibility](#builder-compatibility) | The builder name and edition |
| Review access or remove VibePort | [Permissions and recovery](#permissions-and-recovery) | Administrator access and a backup |
| Build, test or run agency services | [Developer resources](#developer-and-agency-resources) | A separate development environment |
| Fix a setup problem | [Troubleshooting](#troubleshooting) | The error message and the affected tool |

## Installation

The core plugin runs on your WordPress server without Node.js or Composer. You can use the local examples and tool runner without an API key or subscription. No WPVibe or Respira account is required.

### WordPress dashboard

1. Download [VibePort-0.12.0.zip](dist/VibePort-0.12.0.zip). Keep it zipped.
2. Sign in to your staging site as an administrator. Open **Plugins → Add Plugin → Upload Plugin**.
3. Choose the file, select **Install Now**, then **Activate Plugin**.
4. Open **VibePort → Overview**. You should see **Open Studio** and **Try a sample draft**.
5. Leave the optional tool groups off until you need them. In **Settings**, add your brand colors under **Design notes** and your preferred voice under **Editorial instructions**. Select **Save settings**.

> [!TIP]
> GitHub’s **Code → Download ZIP** contains the whole repository. If you downloaded that archive, extract it and upload the plugin ZIP inside [dist/](dist/). Keep the developer tools outside your public web directory.

<details>
<summary><strong>Install with WP-CLI or copy the files manually</strong></summary>

Run these commands from your WordPress root, replacing the example path with the downloaded file’s absolute path.

```bash
wp plugin install /absolute/path/to/VibePort-0.12.0.zip --activate
wp plugin status vibeport
```

Check for **Active** and version **0.12.0**. To verify a repository checkout on Linux, run `sha256sum -c SHA256SUMS` from the [dist directory](dist/).

For SFTP, extract the plugin ZIP and upload the single `vibeport` folder to `wp-content/plugins/`. Confirm the main file is at `wp-content/plugins/vibeport/vibeport.php`. Activate it under **Plugins → Installed Plugins**. Network activation is unsupported.

</details>

## Your first draft

This exercise uses a built-in example. It runs locally without an AI connection.

1. In **VibePort → Overview**, select **Try a sample draft**.
2. In **Reviews**, check the title and content of **First visit · Studio sample**. The proposal is pending.
3. Choose **Create draft**. Find the unpublished page under **Pages → All Pages → Drafts**.
4. To try undo, leave the draft unchanged, close its editor if open and return to the same review. Choose **Move draft to Trash**. You can verify the result under **Pages → Trash**.

To keep a real draft, open it in the WordPress editor, check the layout and publish when ready. An assistant cannot approve its own proposal.

## How VibePort works

Studio, the visual editor, the tool runner and connected assistants use the same review queue. A read returns the requested information. A proposed edit waits for a local decision.

```mermaid
flowchart TD
    A["Studio, visual editor, tool runner or MCP"] --> B{"Allowed by this site?"}
    B -->|No| C["Stop and explain the missing access"]
    B -->|Yes| D{"Read or change?"}
    D -->|Read| E["Return the result"]
    D -->|Change| F["Save a pending proposal"]
    F --> G{"Administrator review"}
    G -->|Discard| H["Leave the target unchanged"]
    G -->|Approve| I{"Target still matches?"}
    I -->|No| J["Refresh and propose again"]
    I -->|Yes| K["Apply and record the result"]
```

| Review action | What happens |
| --- | --- |
| **Create draft** | Creates unpublished content. Publishing is a separate step for this workflow. |
| **Approve and apply** | Writes the approved change. A published page, store setting or active style can change immediately. |
| **Discard** | Closes a pending proposal without applying it. |
| **Undo change** | Restores a supported previous state after checking for conflicting edits. Some operations have no automatic undo. |
| **Download project ZIP** | Exports a starter project for inspection and separate installation. A code suggestion stays a reviewable note. |

**Activity** shows the latest 150 local events. **Reviews** holds up to 100 records. WP-Cron normally clears reviews and undo data 30 days after their last update. Failed or interrupted writes remain available for investigation.

## Create a page with Studio

Open **VibePort → Studio → Write your brief**, choose **New page or post**, and try this request.

> Create a page called “Book a studio visit” for a small training studio in Dhaka. Explain what happens at the first visit, list three things to bring and link to /contact/. Use short paragraphs. Leave out prices and testimonials.

1. Select **Prepare brief**. VibePort adds the expected response format, site language and saved instructions. For existing pages it may also include selected content or builder data.
2. Review the prepared text for private details. Copy it into your preferred assistant and ask for one JSON object.
3. In **Studio → Review the reply**, choose the same change type. For an existing page, use the same page ID. Paste the JSON without Markdown fences.
4. Select **Create proposal**, inspect the result in **Reviews**, then choose **Create draft** or **Discard**.

You can skip the assistant and paste this working example directly into **Assistant’s JSON reply** with **New page or post** selected.

```json
{
  "type": "page",
  "title": "Book a studio visit",
  "content": "<h2>Your first visit</h2><p>Meet a coach, try a few movements and plan your first week.</p><h2>What to bring</h2><ul><li>Comfortable clothes</li><li>Indoor shoes</li><li>A water bottle</li></ul><p><a href=\"/contact/\">Request a visit</a></p>"
}
```

Check that `/contact/` exists on your site before publishing. Use the [builder workflow](#build-a-page-from-sections) if you want native blocks or builder widgets.

## Connect an AI assistant

VibePort exposes the **Model Context Protocol (MCP)** from your WordPress site. For clients that support remote servers, use the HTTP endpoint. For clients that launch a local process, use the desktop bridge below.

### Streamable HTTP

1. In **VibePort → Connections**, copy the exact **MCP endpoint**. A typical URL is `https://staging.example.com/wp-json/vibeport/v1/mcp`.
2. Under **New connection**, enter a client name, choose an expiry and leave **Allow proposals** off for the first test. Choose **Create token**.
3. Save the token immediately in the client’s secret manager. WordPress displays it only once. Select **Streamable HTTP**, paste the endpoint and configure the private header `Authorization: Bearer <token>`.
4. Ask the assistant to **call `site_context` and report the site name, active theme and WordPress version**. Check **Activity** on the intended site.
5. When ready, issue a separate token with **Allow proposals** enabled. Ask for a draft, then review it in WordPress. Revoke unused tokens under **Connections → Registered clients**.

<details>
<summary><strong>Desktop clients, ChatGPT OAuth and browser tools</strong></summary>

For clients that launch a local process over standard input and output, use the [desktop bridge](companion/README.md). It was tested with Node.js 24 and has no npm dependencies. Adapt [example.json](companion/example.json) to the client’s configuration format.

```json
{
  "mcpServers": {
    "vibeport-staging": {
      "command": "node",
      "args": ["/absolute/path/to/companion/vibeport.mjs"],
      "env": {
        "VIBEPORT_URL": "https://staging.example.com/wp-json/vibeport/v1/mcp"
      }
    }
  }
}
```

Supply `VIBEPORT_TOKEN` separately through the secret environment of the spawned process. Restart your client and repeat the `site_context` test.

**ChatGPT OAuth** is experimental. It requires HTTPS, WordPress at the domain root, pretty permalinks and the exact callback supplied by the client. Follow the [OAuth setup guide](vibeport/guide/START-HERE.md#chatgpt-oauth-preview). Live ChatGPT authorization remains unverified.

**Browser tools** are experimental. When enabled in **Settings**, a compatible browser can discover available tools while the **Tools** tab is open.

</details>

### Optional direct generation

To send a request from Studio to OpenAI, supply `VIBEPORT_OPENAI_KEY` and `VIBEPORT_OPENAI_MODEL` through your host’s environment. Choose a model available to your API project that supports JSON output through the Responses API. Add these definitions in `wp-config.php` before WordPress loads.

```php
define('VIBEPORT_OPENAI_KEY', getenv('VIBEPORT_OPENAI_KEY') ?: '');
define('VIBEPORT_OPENAI_MODEL', getenv('VIBEPORT_OPENAI_MODEL') ?: '');
```

In **Studio**, write a brief, check **Send to OpenAI** and select the **Generate with …** button showing your model name. The request includes the prompt, site details, saved instructions and relevant selected content or styles. API charges may apply. The result still goes to **Reviews**.

## Features and capabilities

The [tool catalog](vibeport/guide/TOOLS.md) lists **381 operations in 26 groups**. It counts 187 reads and 194 proposal actions, including separate operations for listing, fetching and updating the same resource. The tools you see depend on WordPress permissions, active plugins, enabled groups and connection access.

Open **VibePort → Tools** and filter by **Read**, **Propose** or **Unavailable**. Choose **Open tool** to fill in the arguments yourself, or **Write a brief** to prepare a supported change in Studio.

| Area | What you can do | Where to start |
| --- | --- | --- |
| Pages and posts | Draft, duplicate or revise content, inspect blocks and restore a revision. Preview a text replacement across up to 30 items. | `new_draft`, `block_outline`, `replace_preview` |
| Site structure | Set the homepage, register a custom post type and manage supported menus, templates, patterns, taxonomies and navigation. | **WordPress administration** |
| Visual design | Pick a rendered element, change text or styling and preview phone, tablet and desktop widths. | **Visual editor** |
| Layouts and imports | Assemble sections, edit supported builder fields and convert semantic HTML or pasted Figma data into a simplified draft. | **Builder layouts** → `layout_guide` |
| Design presets | Import supported DTCG or Tokens Studio colors and dimensions. Activate a reusable palette, type scale and spacing presets. | [Design directions](vibeport/guide/START-HERE.md#reuse-a-design) |
| Images | Search the Media Library, set featured images, edit captions and alt text, import images or create cropped and resized copies. | `media_search` and **Media imports** |
| Content audits | Check heading order, missing alt text and saved links. Review unresolved internal links against WordPress records. | `content_audit`, `media_audit`, `inspect_links` |
| SEO and redirects | Estimate reading time, edit selected Yoast or Rank Math fields and manage redirects. | `content_metrics`, `seo_details`, `save_redirect` |
| Fields and forms | Manage ACF definitions and allowed values, edit Contact Form 7 templates or create and revise supported WPForms Lite fields. | **Advanced Custom Fields** or **WordPress administration** |
| WooCommerce | Inspect stock, preview a price or inventory change for up to 20 simple products and manage selected coupons, shipping, taxes and orders. | **Enable WooCommerce products**, then **Store administration** |
| Mini apps | Preview and embed custom HTML, CSS and JavaScript, inspect version history, suspend an app or roll back a release. | **Interactive mini apps** |
| Client review | Share expiring text snapshots, discuss sections, resolve comments or collect informal votes on two versions. | **Client feedback** |
| Themes and plugins | Export a starter block theme or shortcode plugin. Clone a theme, propose file edits and switch or restore themes. | **Studio** or **Draft theme workspace** |
| Site maintenance | Inspect site health, installed software and available updates. Propose selected installations, activation changes and updates. | `health_summary` and **Software maintenance** |
| Agency work | Customize the workspace name, logo and accent, save reusable instructions and queue proposals across connected sites. | **Client branding** and **Agency workspace** |

ACF value edits require the field name in **Settings → Additional public field names**. Repeaters require ACF Pro. Use the [advanced tool guide](vibeport/guide/START-HERE.md#use-the-advanced-tools) for media limits, theme file access and store permissions.

### Builder compatibility

| Editor | Scope in 0.2.0 |
| --- | --- |
| Gutenberg and Site Editor | Native block drafts, selected block edits and supported WordPress REST operations for templates, patterns and navigation. |
| Elementor | Native layout drafts, widget and control inspection, supported widget insertion, responsive styles and global colors and typography. Tested with the public plugin. |
| Beaver Builder Lite | Basic native layout drafts, inspection and supported node edits. |
| Kadence Blocks, Spectra, GenerateBlocks and Greenshift | Six heading and text block types passed editor validation. |
| Brizy, SeedProd and Visual Composer | Stored draft text replacement and undo tested on example records. Native editor reopening and saving remain unverified. |
| Bricks | Selected existing metadata fields tested on sample records. A licensed installation was unavailable. |
| Divi, WPBakery, Avada and Flatsome | Basic shortcode drafts when the matching shortcodes are registered. Licensed editors remain untested. |
| Oxygen and Breakdance | Builder detection only. |
| Thrive Architect and YOOtheme Pro | No dedicated native layout writer. |

Run `layout_guide` on your site to see available engines. Reopen a draft in its original editor and check the rendered page before publishing. See the [full compatibility matrix](vibeport/guide/FEATURES.md) for limits on premium widgets, responsive layouts, Figma conversion and other integrations.

## Practical examples

### Audit a page before changing it

Open **Run tool**, choose `content_audit`, supply a published page ID and select **Inspect**. Follow up with `inspect_links` for internal links. A connected read-only assistant can perform the same checks.

> Find the published Services page with `list_content`. If more than one page matches, ask me which ID to use. Check the heading order, image alt text and internal links. Give me the three most important fixes and quote the affected text. Keep this a read-only audit.

### Build a page from sections

1. In **Settings**, enable **Builder layouts** and save. Open **Run tool**, select `layout_guide` and choose **Inspect**.
2. Choose `design_page`. Enter `gutenberg` for **engine** and `Plan your visit` for **title**.
3. Paste the following object into the **data** field. Select **Propose change**, check the proposed sections, then **Create draft**.

```json
{
  "sections": [
    { "type": "heading", "text": "Meet your coach" },
    { "type": "text", "text": "Bring your questions and leave with a plan for your first week." },
    { "type": "button", "text": "Request a visit", "url": "/contact/" }
  ]
}
```

Choose **Edit draft** to inspect the blocks and **Preview page** to see them in your theme. To try another installed engine, use a name returned by `layout_guide`. In **Arguments as JSON** or MCP, the `data` argument is a JSON-encoded string. The individual **data** field handles that encoding for you.

### Adjust one heading on phones

Open **Visual editor**, use **Find pages** and **Open selection**, then click a heading. Set **Viewport** to **Mobile · 390**, **Text size in px** to `26` and **Screen range** to **Up to 600 px**. Choose **Propose style**, inspect the selector in **Reviews** and approve. Check the page again at desktop width.

**Viewport** controls the preview size. **Screen range** controls where the CSS applies. Text replacement also requires a unique, supported source field. Dynamic content may need the native editor.

### Embed a quote calculator

1. Enable **Interactive mini apps** in **Settings**. Your WordPress account needs `unfiltered_html` and `edit_theme_options`.
2. Select **Studio → Build calculator**. Inspect the HTML, CSS and JavaScript before choosing **Run isolated preview**.
3. With four pages selected, the example shows **৳10,000**. Selecting **Include a small shop** changes the estimate to **৳22,500**.
4. Choose **Approve and apply**. Use **Create a draft page** to test the app or paste this into a **Shortcode** block.

```text
[vibeport_app slug="project-estimate"]
```

Approving an update to the same slug changes every page using the shortcode. VibePort keeps six versions per app. Use `app_history` and `app_rollback` to restore an earlier version. The sandboxed frame supports local interaction. It provides no payment processing, server-side storage or PHP execution.

### Collect feedback on an unpublished draft

Enable **Client feedback** and **Include unpublished content**. Under **Feedback**, choose **Comment on sections**, **Read only** or **Compare two versions**. Enter the relevant page IDs and an expiry of 1–90 days. Choose **Review snapshot**, approve it in **Reviews**, then return to **Feedback** and copy the link. The client can open it without signing in to WordPress.

Anyone with the link can see the approved text snapshot and any shared discussion. VibePort sends no invitation. Changes to the original page do not refresh the snapshot. Use **Revoke now** to close access and issue a fresh link for the next revision.

## Permissions and recovery

- **Start small.** Settings apply to existing connections too. **Include unpublished content** exposes eligible drafts and private content. Orders and customer records require **Personal data** in addition to store access. Use a test store.
- **Protect credentials.** Create one token per client. Keep keys out of prompts, screenshots, source control and issue reports. Revoke an exposed token immediately.
- **Check what leaves the site.** Connected assistants receive the tool results they request. External tools can send a published URL to PageSpeed, a search query to Pexels or a file request to Figma. See [provider configuration](DEVELOPMENT.md#optional-provider-configuration).
- **Review side effects.** Undo cannot retract email, webhooks, external transactions or cached copies. Back up before software updates, theme switches, bulk edits or permanent deletions.
- **Pause access if needed.** **Settings → Pause workspace** blocks new workspace requests, proposals and approvals. Existing tokens can work again after resuming. Revoke individual tokens and feedback links when access should end permanently.

### Update or remove VibePort

Before upgrading, back up files and the database, finish pending reviews and test the replacement ZIP on staging. Use **Plugins → Add Plugin → Upload Plugin**, review the displayed versions and choose the replacement option. Confirm the version under **Installed Plugins** and repeat the [sample draft](#your-first-draft).

Deactivation revokes client connections and stops VibePort features from running. Deletion removes local settings, reviews, undo data and stored app definitions. Saved WordPress content remains. Migrate any shortcodes, redirects, custom types, design presets or styles that depend on VibePort before removal.

## Troubleshooting

| Symptom | What to check |
| --- | --- |
| WordPress reports that no valid plugin was found | Upload the versioned ZIP in [dist/](dist/). For a manual install, check the folder depth and main PHP filename. |
| A tool is missing or unavailable | Check **Tools → Unavailable**, the associated setting, required plugin, WordPress permissions and the client’s proposal access. |
| Studio rejects the response | Paste one JSON object without surrounding text. Match the change type and target ID. Try the [sample reply](#create-a-page-with-studio). |
| The OpenAI button is missing | Check both server constants, the model name and whether PHP receives the environment variables. Direct requests require HTTPS. |
| MCP returns `401`, `403` or `405` | Check token expiry and header forwarding, HTTPS and request origin. Use JSON POST requests. Opening the endpoint in a browser sends a GET. |
| The visual preview is blank | The site and dashboard must share an origin and allow the page to be framed. The preview disables page scripts. Check dynamic content in the native editor. |
| Approval or undo reports a conflict | Check for another editor or a newer save. Inspect the current version, refresh the source and create a fresh proposal. Avoid overwriting newer work. |
| The review queue is full | Clear closed records you no longer need. Check that WP-Cron runs. Inspect failed writes before retrying them. |

## Developer and agency resources

The [plugin source](vibeport/) ships in the installable ZIP. The [desktop bridge](companion/), [test suite](runtime/) and [optional services](service/) run separately. Start with the [complete setup guide](vibeport/guide/START-HERE.md) for site configuration.

| Resource | Contents |
| --- | --- |
| [Development guide](DEVELOPMENT.md) | Build the ZIP, run the portable suite and create a private local staging copy using SQLite or MariaDB. |
| [Multi-site configuration](DEVELOPMENT.md#manage-separate-wordpress-installations) | Connect up to 20 separate installations and queue up to eight destinations per request. Each destination approves locally. |
| [Visual regression checks](service/README.md#compare-page-versions) | Compare page screenshots at 390, 820 and 1440 pixels and inspect automated accessibility findings. |
| [Optional subscription server](service/README.md#try-the-optional-subscription-server) | Self-hosted Stripe integration for Solo (1 site), Studio (5 sites) and Agency (25 sites). Independent mode is the default. |
| [Verification summary](verification/README.md) | 168 workspace checks and 81 Sentinel validation checks on each of PHP 8.1 and 8.3, plus native WordPress 7.2 browser checks. Earlier testing used simulated OpenAI and Stripe responses. |

[Report an issue](https://github.com/imirfanul/vibeport/issues) with the WordPress, PHP, VibePort and builder versions, the tool name, steps to reproduce and expected result. Remove credentials, customer details and private links before posting.

## License

VibePort is distributed under [GPL-2.0-or-later](LICENSE). Third-party plugins and services retain their own licenses and terms.
