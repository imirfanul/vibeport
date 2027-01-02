# VibePort 0.12.1 development preview

**Independent WordPress beta for staging.** VibePort runs inside your own site. WPVibe and Respira accounts are unnecessary. The plugin works on its own with no Node, Composer, payment server or AI key. A connected assistant or an API account supplies AI generation. Full feature parity and production readiness remain open.

## Install on a staging site

1. Start with a restorable copy of one WordPress site. Use WordPress 6.5 or later, PHP 8.1 or later, an administrator account and HTTPS.
2. Go to **WordPress Admin → Plugins → Add Plugin → Upload Plugin**. Choose **VibePort-0.12.1.zip**. Install and activate it on that site. If updating an earlier VibePort version, back up, finish pending reviews and use WordPress’s plugin replacement flow. Keep the toolkit outside the web root. Network activation is unsupported.
3. Open **VibePort → Overview → Try a sample draft**. This creates a pending local review, without sending a request to an AI service.
4. In **Reviews**, inspect the text and markup. Choose **Create draft** and open the result. Publishing is a separate action for this sample.
5. Return to its review and select **Move draft to Trash**. This needs an unchanged draft, enabled Trash and no conflicting editor lock.
6. Open **Settings**. Enable only the groups you need. Settings apply to all current and future clients. **Include unpublished content** gives clients access to drafts and private posts, subject to your WordPress permissions. Use separate tokens per client and short expiry periods.

## Try a real interactive feature

1. In **Settings**, enable **Interactive mini apps** and save. Your account must have the WordPress permissions for unfiltered markup and theme options.
2. Go to **Studio → Build calculator**. Read the proposed HTML, CSS and JavaScript. **Run isolated preview** runs that code inside a sandboxed frame. Check the sample website estimate at four pages. It should show ৳10,000, changing to ৳22,500 when you include a shop. The demo amounts are editable examples.
3. Choose **Approve and apply** to save the app. The first release makes its shortcode available. Updating the same slug replaces the app everywhere the shortcode is used.
4. Select **Create a draft page**, enter a title and propose the change. Choose **Create draft**, then **Preview page**. You can also use the shortcode in an existing WordPress Shortcode block.

    [vibeport_app slug="project-estimate"]

5. To build your own version, choose **Studio → Build an interactive mini app**. Try “Build a mobile-friendly delivery quote calculator in Bangla. Charge ৳80 in Dhaka and ৳150 outside. Make the rates easy to edit. Use the slug delivery-quote and show a total when quantity changes. Keep all data local.”
6. Open **Tools** and search for **app_history** or **app_rollback**. History retains six versions per app. Rollback creates a new version. Undoing the first deployment suspends the app. Disabling the group hides all app frames. Never paste secrets into source. Test untrusted code on an isolated site before using it with visitors. These frames are designed for local calculations, quizzes and similar tools. They provide no server-side storage, payments or PHP execution.

## Design a page in a native editor

1. Turn on **Builder layouts**. To edit drafts, also turn on **Include unpublished content**.
2. In **Run tool**, select **layout_guide** and click **Inspect**. Its engines list reflects this WordPress installation. Start with **gutenberg**. Use **elementor** or **beaver** if the relevant plugin is active.
3. Select **design_page**, supply the engine and a title, then paste this object into the **data** field.

    {"sections":[{"type":"heading","text":"Your first visit"},{"type":"text","text":"Book a studio tour and meet your coach."},{"type":"button","text":"Book a tour","url":"/contact/"}]}

4. Select **Propose change**, review the result and create the draft. **Edit draft** opens the WordPress editor. **Preview page** shows the site’s theme.
5. For Elementor, inspect the container ID with **layout_inspect**. Use **elementor_widgets** and **elementor_controls** to see which fields the installed widgets accept. For a button using **elementor_add_widget**, choose slug **button**, the page ID, the parent container’s node ID and this data.

    {"text":"See availability","link":"/contact/"}

6. For a block library, open **block_outline** and copy the exact dot-separated path. **library_block_text** edits one unique phrase and preserves the block’s supported text fields. Use **html_outline** and **html_page** to convert semantic HTML. Map each image source to a local attachment ID. **figma_outline** and **figma_page** accept a pasted frame or document object. These conversions simplify structure and styling. Check the result in the native editor.

## Pick a visual element

Open **Visual editor** and choose a page. Use **Find pages** to filter, then **Open selection**. Click a heading or paragraph. Try text color #145533 and a mobile size. Change the screen range separately from the viewport. A mobile viewport alone does not limit the CSS to mobile. Review the page-specific selector, then propose the style or text edit and approve it in **Reviews**.

The preview needs the same origin for your site and admin, permission to frame the page and standard WordPress body classes. Page scripts are disabled there. The selector can change if the theme or document structure changes. Check actual desktop and mobile pages. Text editing requires one supported, unambiguous field. Use the original editor for dynamic, repeated or protected content.

## Get feedback before publishing

Enable **Client feedback** and, for drafts, **Include unpublished content**. In **Feedback**, choose a read-only preview, a discussion or a two-version comparison. Enter page IDs and an expiry between one and 90 days. Check the full text snapshot, approve and copy the link yourself. No invitation is sent.

Anyone holding the link can see its fixed snapshot, plus display names and comments for discussion links. Guests can comment on sections. The site team can reply and resolve a note. A comparison collects informal preferences, with a browser-side repeat-vote check. It is unsuitable for verified ballots or live traffic analysis. **Revoke now** closes access. Changing the post later does not refresh or revoke a snapshot. Create a new one to show revised copy. Notes are retained until 30 days beyond the scheduled expiry when WP-Cron runs.

## Reuse a design

Turn on **WordPress administration**. In **Run tool**, choose **save_direction**, set a title and a short slug such as **studio**, then supply this data.

    {"colors":{"brand":"#116953","paper":"#F3F6F2"},"sizes":{"title":"2.5rem"},"spacing":{"card":"24px"},"notes":"Short headings, one main action per section."}

Approve it, then propose and approve **activate_direction**. Reopen the block editor to see the palette, font size and spacing presets. Existing blocks need a selected preset to use the new values. **deactivate_direction** removes this layer. The active direction is included in Studio prompts. **import_direction** accepts simple DTCG and Tokens Studio color and dimension objects or a palette array of hex colors. Other token types need conversion first.

## Use the advanced tools

Search **Tools** by keyword. **Open tool** gives you a form, and **Write a brief** prepares an AI request for an enabled change. A **data** field usually expects a JSON object. In the full arguments editor or MCP, pass it as a JSON-encoded string. **id** and **parent_id** are integers. **record**, **position** and **version** are text identifiers. A native controller can reject fields, permissions or routes unavailable in your installed version.

- **Content** · Use **register_type** to create a public type. A slug of **case-study** registers **vp_case-study**. **new_draft** accepts supported custom types. **set_front_page** changes the public homepage when approved. Omit the ID only when you want recent posts instead.
- **Theme projects** · Copy the active theme using **clone_theme**. Use **theme_drafts**, **draft_files**, **draft_read** and **draft_replace**. Review each file change and visit the preview while signed in. **activate_draft** switches themes. Keep the previous theme installed for restoration. Database overrides, theme mods and widgets can behave differently with another stylesheet slug. A theme draft is still a directory on the server. PHP and scripts must be trusted. PHP changes require Software maintenance and the native WordPress editor.
- **WooCommerce** · Enable **Enable WooCommerce products** and **Store administration** only on an isolated test store. Orders and customer records also need **Personal data**. Approved order, status, gateway, software and payment-related settings may trigger real notifications or business effects. Some changes have no automated undo.
- **ACF** · Add each approved public field name in Settings before editing values. Use **acf_field** to check the definition. Repeater changes require ACF Pro. Avoid allowing fields containing private nested data.
- **Media** · **upload_image** accepts PNG, JPEG or WebP files up to 170 KB in the picker. URL imports require public HTTPS. Crop, flip, rotate and resize create additional attachments.
- **External providers** · Pexels and Figma actions appear when their server-side credentials and the external services group are enabled. PageSpeed sends the selected published URL to Google. Providers can retain requests or charge for usage. Avoid sending client data without permission.

## Build with a chat assistant without an API key

Open **Studio**. Select the change type, write a brief and select **Prepare brief**. Read the generated text, remove anything confidential and copy it into your preferred assistant. Paste the JSON response into the second panel with the same change type and page ID. Choose **Create proposal**.

Try one of these briefs.

- **New page or post** — Create a page for a Dhaka web studio. Write in English. Use a clear headline, three services, a process in three steps, an FAQ and a contact link to /contact/. Use static Gutenberg blocks. Do not invent client names or statistics.
- **Build a block theme ZIP** — Create a spacious editorial design for a sports journal. Use a forest green accent, a short introduction, a feature story and a newsletter link. Give the slug trail-journal and use static Gutenberg markup.
- **Build a shortcode plugin ZIP** — Make a compact notice for holiday delivery times with the slug delivery-note. Use a heading, two lines of text and a link to /shipping/. The generated shortcode will be [vp_delivery_note].
- **Change an Elementor or Bricks field** — Change one existing hero heading to “Build a better storefront”. Preserve all other data.
- **Style the site with CSS** — Preserve existing rules. For screens narrower than 600px, make the .studio-cta button full width with comfortable padding.
- **Write a code suggestion** — Suggest a PHP filter to change the excerpt length for blog posts. Explain where the snippet belongs in comments. This produces a code note for human review.

Project ZIPs are downloads in Reviews. Inspect the files before installing on staging. A theme includes a homepage, archive, single, page, header, footer and theme.json. The shortcode plugin consists of a fixed PHP template and the sanitized static HTML. ZIPs are never activated by VibePort. Custom PHP and JavaScript notes cannot run inside the workspace.

A minimal manual reply for **New page or post** looks like this.

    {"title":"Our services","type":"page","content":"<h2>What we do</h2><p>We build accessible shops for growing brands.</p>"}

## Connect over MCP

1. Open **Connections** and copy the exact endpoint. Use a test site with HTTPS. Clients may see page markup, media URLs, software versions, notes and other enabled data.
2. Name a client, select the shortest useful expiry, and create its token. Start with read-only access. Check **Allow proposals** when you need editing tools. Tokens are displayed once. Store each in a secret manager. Never put one in a chat message, URL, screenshot, public repository or support ticket.
3. In a compatible client choose **Streamable HTTP**, enter the endpoint and configure an Authorization header with the Bearer scheme using its secret settings. For stdio-only clients use the Node bridge in the separate toolkit.
4. Ask the client to read site_context and list_content for pages. Then try an audit or request a narrowly scoped proposal. A client with proposal access returns a review link.
5. Review on the site. The server has no remote approval tool. Inspect the result and undo if needed. Revoke a connection in **Connections** when finished. For multiple sites, use separate instances, endpoints and tokens. The optional fleet configuration is in the toolkit.

The endpoint implements stateless JSON over HTTP POST. It supports initialize, ping, notifications, tools and prompts. An authenticated GET gives HTTP 405 because there is no SSE stream. A 401 without a token is expected. For unexpected 401 responses verify the endpoint, token expiry, admin account and forwarding of the Authorization header. Exclude the REST endpoint and OAuth routes from caching. If a request times out, check Reviews before retrying.

### ChatGPT OAuth preview

Only try this on a staging domain with WordPress at its root, pretty permalinks, HTTPS, working REST routes and no existing OAuth service that claims the same discovery paths. Your ChatGPT workspace must accept custom MCP servers. Live ChatGPT authorization has not been verified.

Enable OAuth in **Settings**. Supply the exact callback listed by ChatGPT. The default is https://chatgpt.com/connector_platform_oauth_redirect. For a callback-specific setup, paste the exact https://chatgpt.com/connector/oauth/… URL. Use the MCP endpoint with OAuth and public-client registration. The client ID is also shown in Connections.

The implementation accepts an authorization code, PKCE S256, and the exact MCP resource. It offers site:read and site:propose. The latter must be requested by the client and separately approved on the site. Only approve a connection you initiated. Tokens expire in 24 hours. Refresh tokens, general third-party OAuth clients and OpenID Connect are outside this release. If your provider cannot use this flow, use Studio or a compatible bearer-token client.

### Optional direct generation

Set VIBEPORT_OPENAI_KEY and VIBEPORT_OPENAI_MODEL as server-side constants in wp-config.php before WordPress loads. One example uses values supplied through a hosting environment.

    define('VIBEPORT_OPENAI_KEY', getenv('VIBEPORT_OPENAI_KEY') ?: '');
    define('VIBEPORT_OPENAI_MODEL', getenv('VIBEPORT_OPENAI_MODEL') ?: '');

Choose a model accessible to the API project that supports Responses API JSON mode. The Studio form asks for consent before sending a request. API usage may cost money. The request goes to https://api.openai.com/v1/responses and sets store to false. It includes the brief, site name, locale, active direction, workspace notes and the relevant selected markup, builder outline or stylesheet. Do not include credentials or confidential client information. OpenAI terms and privacy practices apply. The generation path was tested with a simulated response.

## Review and recovery

- Pending items do not edit published content. Approval of an existing item can change the public site immediately. The dedicated publish_draft tool has a separate approval. Native API proposals may include a status change in the same review.
- Before saving, the plugin compares the current target to the snapshot it reviewed. A mismatch blocks the action. Refresh the content and request a new proposal. These checks do not lock out other plugins or external database writers.
- Undo is per item. Reverting a publication returns it to draft status. It cannot retract emails, webhooks, caches or search indexing. Side effects of other plugins may persist. A failed or interrupted save needs manual inspection of the original and proposed values.
- Standard reviews expire 30 days after the last decision when WP-Cron runs. Failed or interrupted reviews remain for inspection. The queue accepts up to 100 reviews. Activity shows the latest 150 events. Limits include 15 proposal attempts per administrator and 90 MCP requests per connection per minute.
- Deactivation revokes connections and stops applying VibePort CSS. Deleting the plugin removes its options, notes, stored CSS, reviews and undo data on this site. Content already saved in WordPress remains. Definitions managed by VibePort, redirects, design directions and interactive shortcodes depend on the active plugin. Export or migrate those before deleting it. Keep independent backups.
- Do not grant theme inspection or custom fields until you have checked them for sensitive values. A permission change affects existing connections. Private content access also unlocks revisions and publication proposals. Treat tool output and AI replies as untrusted.
- A staging test is important for composer-based hosting, external caches, builder metadata, WooCommerce pricing rules and third-party plugins. Clear the relevant builder or page cache after testing a change. Compare the live editor, frontend and mobile layout.

See the feature matrix for tested scope and missing functionality. This is an independent implementation with no endorsement from any referenced product.

## Sentinel
Open the **Sentinel** tab in this same VibePort workspace to scan PHP references and analyze the possible impact of changing a field, option or hook. See [Sentinel module](SENTINEL.md). No second plugin or AI service is required.

The Sentinel tab now also contains **Runtime Monitor**, **Test Studio**, and **Release Gate**. Runtime/test execution requires an explicitly configured local, development or staging WordPress environment. See the [Sentinel guide](SENTINEL.md).

## Pair a site for health reporting

1. Upgrade the account service first. On your own VibePort website, create a project with the exact WordPress home address using HTTPS. As the workspace owner, open **Site health** and choose **Create pairing code**.
2. Configure the trusted workspace origin in wp-config.php, for example `define('VIBEPORT_WORKSPACE_URL', 'https://workspace.example.org');`. Use the origin only, with no path, query, port override or credentials. PHP sodium is required.
3. As a WordPress administrator on HTTPS, open **VibePort → Connections → Site health**. Check the address and destination, paste the single-use code within ten minutes, confirm the data shown and pair. Never send the code through chat or email.
4. The plugin sends a limited summary immediately and hourly through WP-Cron. Use **Send now** for a fresh report. The service labels a report stale after two hours. A fresh report only proves delivery. The last completed suite may be older. No test output, content, logs or admin credentials are sent.
5. The workspace stores a token digest. The plugin encrypts its reporting credential with a key derived from the WordPress authentication salt. The grant expires in 90 days. Pausing VibePort or removing administrator permissions stops reports. After a URL or salt change, revoke and pair again. Disconnect before cloning the database.
6. Use **Disconnect** in WordPress or **Revoke site health** in the owner workspace. During an outage, WordPress stops reporting and retains the encrypted credential to retry disconnect hourly while active. If deactivated, retries resume after reactivation. Before uninstall, confirm disconnection on the website. Uninstall attempts revocation and removes local data even if the service is unreachable. In that case revoke on the website. Revoking on the website rejects future updates and clears the saved summary. The plugin removes a rejected credential on its next attempt.

The credential can only publish the summary or disconnect its project. It cannot fetch data, edit the site, deploy code or grant MCP access.

If pairing is unconfirmed, use **Send now** to check whether the workspace received it. If the grant is inactive, repeat pairing. When a report fails, check the site clock, authorizing administrator, WP-Cron and configured workspace origin. If the site address or WordPress salts change, revoke the grant on the website before clearing the connection.
