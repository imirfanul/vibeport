# VibePort website and optional services

The website and browser runner use Node.js 24 outside WordPress. Keep the repository and persistent data outside your public web root. Start in the service directory. The website reads the matching plugin archive and SHA256SUMS in the sibling dist directory, and stops on a checksum mismatch.

## Run a private preview

    npm ci --ignore-scripts
    umask 077
    export PUBLIC_URL=http://127.0.0.1:8787
    export LICENSE_DATABASE="$HOME/vibeport-preview.sqlite"
    export PREVIEW_MAIL_DIR="$(mktemp -d)"
    export OWNER_EMAIL=owner@example.invalid
    node server.mjs

Open the loopback address. Create a test account and open its verification link from the new JSON message in the private mail directory. These files contain single-use secrets. Delete the preview database and private messages when the exercise is over. Using the configured owner email grants access to the management screen after verification. Do not point a public website at this local setup.

The independent ZIP is public. The site provides account registration, password recovery, team invitations, roles, project notes, private support and account management. Owners control membership. Managers invite viewers and editors and manage projects. Editors write notes and viewers read them. Adding a project does not send any requests to its URL. Sign out on shared devices. Password recovery revokes existing sessions.

A workspace invitation is active for seven days even if the mail provider fails. The invitee can accept from the workspace after signing in with the invited email. **Email submitted** means the provider accepted the request. Inbox delivery is unconfirmed. If submission fails, use **Retry email** in the team panel. An interrupted attempt becomes eligible for retry after one minute. An unknown delivery status means another copy may arrive. Repeating the original form leaves the existing invitation and expiration unchanged. Withdrawal invalidates the invitation and attempts to cancel mail still in progress on the same service instance. An email already submitted or sent by another instance can still arrive. Withdraw the invitation before changing the role.

For hosted testing set PUBLIC_URL to a dedicated HTTPS origin, point LICENSE_DATABASE to a private persistent file, omit PREVIEW_MAIL_DIR and supply MAIL_ENDPOINT and MAIL_TOKEN. The trusted HTTPS mail adapter must accept a bearer-authenticated JSON POST with `to`, `subject` and `text`, returning a successful HTTP status only after accepting the message. Exclude query strings, verification URLs and cookies from logs. Use a reverse proxy that enforces TLS, request limits and per-client rate limits. The app binds to loopback. Database backups must include outstanding SQLite WAL changes.

Use a browser binary with Playwright. Run `node tests.mjs` for simulated payments and `node site-test.mjs` for account, permission, support, download and mobile/desktop browser checks. Run `node journey-test.mjs` for the Contact Form 7 mapping checks. VP_CHROMIUM optionally selects a Chromium executable. No payments or external emails are sent by these tests. The public policy pages are preview copy requiring review before trading. See [launch criteria](../LAUNCH.md).

## Invoice and license reports

Sign in with the verified owner address. Under **Manage → Invoice and license reports**, choose inclusive UTC dates and download either CSV. The default window covers 30 days. A custom window can include up to 366 days and each invoice export supports 10,000 rows. Choose a shorter range for larger exports. Invoice rows use the payment event time and provider minor units. The totals show gross payments by currency before refunds or fees.

For the first reporting upgrade, drain all older service instances before accepting verification requests on the new version. Earlier instances cannot count checks. Avoid a mixed-version rollout. Back up the database and use a maintenance window. With writers stopped, run `node prepare-reports.mjs` against the configured LICENSE_DATABASE to build the optional invoice index. On a new installation, initialize the service once on loopback and stop it before indexing. The command fails immediately on a busy writer and is safe to rerun after draining traffic. The migration verifies the index definition and refuses a conflicting index. The service can still run without this index. Invoice reporting requires a file-backed database. It runs in up to two child processes per service instance. Each retains its slot until it exits and stops when its parent disconnects. Allow Node to launch these processes. A third concurrent read returns HTTP 429. Queries exceeding five seconds are terminated and return HTTP 503. Narrow the date range or check storage and indexing before trying again. Its normal startup does not rebuild invoice history. Alert on the structured `report_query_failed` event in standard error.

Daily license counts begin after this update. The dashboard identifies the first recorded check day. Missing dates do not prove zero activity during outages or earlier versions. Each successful server verification adds one check to its current plan. Assigning a new site slot also increments the assignment count. Released and reassigned slots count again. The counters contain no site addresses or customer identifiers. Cached WordPress checks do not contact the service. These counts do not measure unique sites. Keep invoice exports private.

## Connect WordPress site health

Start with the [WordPress configuration and consent steps](../vibeport/guide/START-HERE.md#pair-a-site-for-health-reporting). Allow the three POST endpoints under /api/health/ through your HTTPS proxy, forward Authorization privately and never log headers, request bodies or pairing responses. Pairing is initiated by a workspace owner. Match the project URL to the canonical HTTPS WordPress home, including any installation path. Paste the one-time code only on the intended installation. A code authorizes a reporting client for the specified project. It does not independently prove domain ownership.

The service accepts only a small version and status summary. It makes no requests to the URL. Team members see the last reported data, while external project guests and reviewers do not. A fresh receipt does not mean the site is publicly reachable or that the last suite ran recently. WP-Cron needs incoming traffic or a host scheduler. Upgrade the service before installing 0.12.1. The service migrates its health table at startup and still accepts 0.12.0 clients. New clients submit a digest of an already encrypted local credential and a snapshot time. Keep clocks synchronized. Reports over ten minutes late, over five minutes ahead or older than the last accepted snapshot are rejected. A reporting failure appears in WordPress under Connections. Revoking or removing a project clears the grant and summary. Restoring an encrypted backup requires re-pairing.

Run `node health-test.mjs` for service permission, expiry and revocation tests. To exercise WordPress too, use the disposable guide in DEVELOPMENT.md.

## Project access

Owners and managers can open **Project access** on a saved site and enter the verified account email of a person outside the workspace. Choosing **Share project** gives immediate access. The recipient can find the site under **Projects shared with you** at sign-in. No invitation email is sent.

Viewers see the address and shared instructions. Editors can also change the instructions. If the notes changed while the editor was working, reopen the shared project to read the current version before saving. A grant does not include other projects, billing, team administration, client reviews or WordPress access. Keep sensitive information out of notes.

Team and guest edits both check for stale notes. Branding changes check for concurrent saves. Membership changes, guest permissions and edits commit with their activity entries. Owners and managers can change the role or revoke access. The recipient can leave. Accepting a workspace invitation replaces any individual grants in that workspace with the team role. Removing that member later does not restore their previous grants.

## Client review

A manager or workspace owner opens a site project and chooses **Request client review**. Enter an existing verified account other than your own, the SHA-256 of the release ZIP and a summary safe to share with the client. Send the ZIP through a trusted channel. The website stores the digest and does not host client ZIPs.

The recipient signs in to their own workspace and opens the request within seven days. The request shares the site address, release summary, digest and discussion. It grants no workspace membership, WordPress access or access to project instructions. Existing project members retain their normal team access. The reviewer can post comments and then enter the checksum computed from their own ZIP and a reason to approve or request changes. A decision is final for that request. Create a new request for a revision. Revocation removes external access and retains the record on the project. Deleting the project also deletes its reviews. These decisions are separate from signed WordPress release approvals.

### Print a client report

The workspace owner can choose **Client report branding** and set a name and accent color. New review requests keep a copy of that identity. Changing or clearing the setting affects future requests only. Older requests without an identity use a neutral heading.

Open **Print report** from the review, then choose Print or Save as PDF in the browser. Disable browser headers and footers to keep the page address off the printout. The report shows the project URL, summary, ZIP digest, request time and any recorded decision with its reason. Keep sensitive data out of these shared fields. Internal notes, discussion threads and account details are excluded. The page uses the same access rules as the review. Revoking access cannot recall a printed or saved copy.

## Service recovery

The readiness endpoint at /healthz checks the web process and core database tables. Monitor its HTTP status separately from outbound email, payment provider health, database write access and disk capacity. Run `node backup-test.mjs` to exercise recovery against an isolated SQLite database.

For a private Linux installation, use a filesystem with hard links and owner-only directories outside the web root. Keep the key in a separate backed-up secret store and mount it as a regular 0600 file. Generate a **new** 32-byte random key only for initial setup. Never overwrite a key needed by previous snapshots. Use unique snapshot names.

    umask 077
    mkdir -m 700 /private/recovery
    export VIBEPORT_BACKUP_SECRET_FILE=/private/secrets/vibeport.key
    node -e "require('node:fs').writeFileSync(process.env.VIBEPORT_BACKUP_SECRET_FILE,require('node:crypto').randomBytes(32),{flag:'wx',mode:0o600})"
    node backup.mjs backup "$LICENSE_DATABASE" /private/recovery/example.vpb
    node backup.mjs restore /private/recovery/example.vpb /private/recovery/isolated.sqlite

Backups use the SQLite online backup API with WAL support, integrity and foreign key checks, and AES-256-GCM authenticated encryption. Restore uses a new path and clears sessions, verification and password reset links, and pending team invitations. Both operations need temporary space for unencrypted data. Protect the disk and clean up any abandoned temporary files after interrupted operations. Test snapshots on a private instance with external delivery and billing disabled. Keep live service data separate. Before any cutover, stop writers, reconcile post-snapshot deletions, access revocations, passwords, keys, review permissions and billing events, test representative accounts, then switch the database path and restart. Schedule encrypted off-site copies, retention and regular drills on your own infrastructure. Back up service configuration, source and release artifacts separately.

## Compare page versions

For a public page on a trusted staging site, install Chromium and capture a baseline before editing. Use a new directory for each URL and keep the browser and operating system consistent.

    npx playwright install chromium
    node capture.mjs https://staging.example/page/ ./captures baseline
    node capture.mjs https://staging.example/page/ ./captures check

The check records PNGs, page measurements, selected axe-core findings and JSON reports at 390, 820 and 1440 pixels. Exit status 2 flags a change ratio above the threshold or horizontal overflow during comparison. The default threshold for changed pixels is 0.02. Set VP_MAX_CHANGE to a fraction from zero to one. VP_SAME_ORIGIN=1 blocks requests to other origins. This may also hide fonts or third-party assets. VP_CHROMIUM can point to a compatible local browser binary.

Inspect the changes and accessibility findings manually. Replace the baseline only after accepting the changes. Use pages without credentials, personal records or secrets in the URL. Restrict network access to trusted sites. Screenshots and reports can contain page data.

## Try the optional subscription server

Independent mode is active unless the operator explicitly enables licensing in WordPress. The optional service links a subscription to a site capacity and tool groups. It does not turn an open source plugin into a tamper-resistant licensing system.

| Tier | Site slots | Licensed operations |
| --- | --- | --- |
| Solo | 1 | Individual site tools except the two bulk operations and fleet tools |
| Studio | 5 | Solo plus product_batch and replace_many |
| Agency | 25 | Studio plus connected site reports and queued fleet requests |

A controlling site currently accepts 20 configured destinations and eight per batch. Those limits are independent of the Agency subscription capacity. Existing WordPress and per-connection permissions still apply. Provider price IDs determine the amounts charged. Keep the proposed display prices consistent with the provider before enabling checkout.

1. Billing is disabled by default. Set BILLING_ENABLED=true only for an authorized test integration. Use a Stripe test account. Create three separate recurring Price objects in your chosen currency and enable the billing portal. Configure the service origin on an HTTPS host with no subpath. For development, loopback is accepted by the Node service. The WordPress client requires an HTTPS service.
2. Store PUBLIC_URL, STRIPE_SECRET_KEY, STRIPE_WEBHOOK_SECRET, PRICE_SOLO, PRICE_STUDIO, PRICE_AGENCY and LICENSE_DATABASE in the service environment. Use three different price IDs. Choose a private persistent absolute path for the SQLite database with a writable parent directory. Keep file permissions restrictive.
3. Start the server using the command below. It binds to 127.0.0.1 on PORT, which defaults to 8787. Put your own HTTPS reverse proxy in front of it. Preserve the public Origin header and the raw webhook body. Set TRUST_LOCAL_PROXY=true only when a trusted loopback proxy overwrites X-Real-IP with a validated single client address for every request and clients cannot access Node directly. The default uses the socket address. Rate-limit requests at the proxy, avoid logging sensitive headers and query strings, and secure database backups.

    node server.mjs

4. Configure the test webhook endpoint at POST /webhook for checkout.session.completed, checkout.session.expired, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed, invoice.paid, invoice.payment_failed and customer.subscription.deleted. Deletion removes the license and site assignments. Verification separately fetches subscription status from Stripe. Active and trialing subscriptions with a matching price are eligible.
5. Create a verified account, sign in, visit /pricing, choose a plan and finish test checkout in the same browser. A two-hour cookie ties the claim to that browser. Save the one-time license in a secure password manager. The service retains a digest of the license. Opening the billing portal requires the linked account session.
6. In the test WordPress site's wp-config.php, before WordPress loads, enable licensing only after you have the service and test key available.

    define('VIBEPORT_LICENSE_URL', 'https://billing.example');
    define('VIBEPORT_LICENSE_KEY', getenv('VIBEPORT_LICENSE_KEY'));
    define('VIBEPORT_LICENSE_REQUIRED', true);

7. Open VibePort Settings and verify the subscription. Verification sends the key and a digest of the home URL to the operator. Successful responses are cached for 15 minutes. A missing or unavailable subscription restricts tools in licensing mode. Release the site from its subscription before moving it to a new domain. Keep independent backups.

Each account can start one subscription. Use the provider portal to change plans. Retrying checkout resumes its recorded session. A completed but unsettled checkout keeps the account linked while access checks continue to require an eligible active plan. A customer can close an unpaid session under Billing. An unconfirmed creation after a network outage can be retried with the same plan for 23 hours. After that window, reconcile the account against provider records before clearing a pending reservation. Never start another subscription on the assumption that a timeout means the request failed.

A verified account can replace a lost key under Licenses & billing, review invoices and release site slots. A signed completed-session webhook can associate a purchase even if the redirect was lost. Replacing a key revokes the previous key. Existing WordPress caches may take 15 minutes to expire. Configure discounts and subscription settings in the provider dashboard. Refund administration and merchant approval remain external. Validate live checkout separately, including merchant availability, tax settings, renewal failures, plan changes, cancellations, support and lost-key recovery. Do not collect customer payments until those workflows and the deployment have been independently checked.

### Feed visual results to Sentinel

Capture a fresh baseline with this version of the runner. A check validates the URL and the digest of all three baseline PNGs. Both modes clear the previous `sentinel.json` before starting a capture. The current comparison writes this small summary when both captures cover the full page, each page is at most 10,000 pixels tall, and the final URL matches the supplied URL without queries or fragments. Use a final URL without redirects. Keep the baseline, full screenshot output and accessibility details private.

Import `sentinel.json` in Test Studio or run the following commands with the test UUID and an absolute file path accessible on the staging runner.

    wp vibeport sentinel visual import --test=UUID --file=/private/captures/shop/sentinel.json
    wp vibeport sentinel staging validate

A successfully completed comparison that detects a regression still writes a summary and returns exit code 2. In CI, preserve that code as a failure even when recording the result in WordPress. Do not import after a runner error. Set VP_MAX_CHANGE to match the Test Studio percentage divided by 100. The plugin evaluates its own limit and overflow, while the optional browser tool handles the page requests, image comparison and accessibility diagnostics.

## Disposable browser journeys

Use a fresh disposable WordPress clone only. See [fixture setup](../DEVELOPMENT.md#disposable-end-to-end-journey-fixture). Install the same browser dependencies as for screenshot comparisons. The runner accepts literal 127.0.0.1 URLs without credentials, queries or fragments. It requires a VibePort fixture response header, uses fresh browser state and blocks off-origin page requests. WordPress and CF7 mail are suppressed by the fixture. Disable other integrations independently.

    node journey.mjs cart http://127.0.0.1:18775/qa-cart/ /private/cart.json
    node journey.mjs form http://127.0.0.1:18775/qa-form/ /private/form.json

The cart case requires a simple product, a view-cart link and classic WooCommerce cart and checkout templates. It ends at checkout without placing an order. The form case expects one standard Contact Form 7 form with your-name, your-email, your-subject and your-message inputs. It checks invalid and valid submissions. No mail delivery is tested.

For a custom form, provide a JSON object mapping actual field names to fixed sample types. This replaces the default mapping. For example, save the following as `fields.json`.

```json
{"customer":"name","reply":"email","request":"message"}
```

    node journey.mjs form http://127.0.0.1:18775/qa-form/ /private/custom.json fields.json

Use one form with at least one required field and working post-name permalinks. Map 1–20 empty, visible fields. The `email` sample requires an email input. Use `name`, `subject` or `message` for text inputs and textareas. Names must begin with a letter and contain only ASCII letters, digits, underscores or hyphens, up to 64 characters. The mapping accepts no customer values or CSS selectors. File uploads, CAPTCHA, consent fields and multi-step forms are outside this check.

Use a new output path each time. The runner refuses to overwrite existing files. On a failed step the process exits nonzero and can still emit a failure result. Preserve that failure in CI. Import each new result into Test Studio or run `wp vibeport sentinel browser import --test=UUID --file=/private/cart.json` on the matching clone. Run the suite to evaluate it. Results expire after an hour.

For WooCommerce blocks, variable products, WPForms and navigation use the [0.11.0 fixture](../DEVELOPMENT.md#0110-acceptance-runs) and [browser command table](../vibeport/guide/SENTINEL.md#automated-checks-in-test-studio).

Run `node workspace-consistency-test.mjs` for failed activity writes, guest-only accounts and membership changes. Run `node report-maintenance-test.mjs` for migration and large report checks. Both use disposable databases.

## Audit internal links and SEO on a disposable site

Use the same dedicated loopback environment and mail suppression as the browser journeys. The copy must have no external integrations or private customer data. Supply the URL of a public HTML page on the fixture. Use a fresh private JSON path outside the web root. For example, from this directory run the following commands.

    node link-audit-test.mjs
    node link-audit.mjs http://127.0.0.1:18781/ /private/links.json 250

The final argument limits destinations to 1–1,000 and defaults to 250. The tool reads HTML without running page scripts. It follows eligible same-origin links through the copy, visits each path once and records referring paths for failed requests, redirects, skipped fixture markers and missing fragment targets. It compares normalized page titles and descriptions, counts H1 elements and flags images without an alt attribute. An empty alt attribute is valid for decorative images. The tool omits page text and query strings. Paths and anchor identifiers can still be sensitive.

- Exit 0 means no findings within the checked paths.
- Exit 1 means the runner could not finish or write the file.
- Exit 2 means the report contains findings. Review redirects and heading counts before changing the site.
- Exit 3 means a limit prevented full traversal. Review the JSON and run again from additional start pages.

The report covers reachable HTML links with clean ASCII paths. It skips other origins, credentials, query strings, WordPress system paths and selected account actions. It does not follow redirects or inspect scripts, externally hosted pages, unlinked content, file downloads or images themselves. Dotted filenames are eligible. Successful non-HTML destinations are skipped. HTML is limited to 2 MiB and each request to ten seconds, with a two-minute traversal budget. Oversize and timed-out pages mark coverage incomplete. The output directory must support hard links so a complete private file can be published without overwriting an existing report. The scan is also bounded to 1,000 references and 4,000 anchor IDs per page, 25,000 links and 50,000 stored anchors overall. This private report is independent of the Test Studio navigation assertion.
