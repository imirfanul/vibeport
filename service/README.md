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

For hosted testing set PUBLIC_URL to a dedicated HTTPS origin, point LICENSE_DATABASE to a private persistent file, omit PREVIEW_MAIL_DIR and supply MAIL_ENDPOINT and MAIL_TOKEN. The trusted HTTPS mail adapter must accept a bearer-authenticated JSON POST with `to`, `subject` and `text`, returning a successful HTTP status only after accepting the message. Exclude query strings, verification URLs and cookies from logs. Use a reverse proxy that enforces TLS, request limits and per-client rate limits. The app binds to loopback. Database backups must include outstanding SQLite WAL changes.

Use a browser binary with Playwright. Run `node tests.mjs` for simulated payments and `node site-test.mjs` for account, permission, support, download and mobile/desktop browser checks. Run `node journey-test.mjs` for the Contact Form 7 mapping checks. VP_CHROMIUM optionally selects a Chromium executable. No payments or external emails are sent by these tests. The public policy pages are preview copy requiring review before trading. See [launch criteria](../LAUNCH.md).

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

A controlling site currently accepts 20 configured destinations and eight per batch. Those limits are independent of the Agency subscription capacity. Existing WordPress and per-connection permissions still apply. No prices or billing intervals are hard-coded.

1. Billing is disabled by default. Set BILLING_ENABLED=true only for an authorized test integration. Use a Stripe test account. Create three separate recurring Price objects in your chosen currency and enable the billing portal. Configure the service origin on an HTTPS host with no subpath. For development, loopback is accepted by the Node service. The WordPress client requires an HTTPS service.
2. Store PUBLIC_URL, STRIPE_SECRET_KEY, STRIPE_WEBHOOK_SECRET, PRICE_SOLO, PRICE_STUDIO, PRICE_AGENCY and LICENSE_DATABASE in the service environment. Use three different price IDs. Choose a private persistent absolute path for the SQLite database with a writable parent directory. Keep file permissions restrictive.
3. Start the server using the command below. It binds to 127.0.0.1 on PORT, which defaults to 8787. Put your own HTTPS reverse proxy in front of it. Preserve the public Origin header and the raw webhook body. Rate-limit requests at the proxy, avoid logging sensitive headers and query strings, and secure database backups.

    node server.mjs

4. Configure the test webhook endpoint at POST /webhook for checkout.session.completed, invoice.paid, invoice.payment_failed and customer.subscription.deleted. Deletion removes the license and site assignments. Verification separately fetches subscription status from Stripe. Active and trialing subscriptions with a matching price are eligible.
5. Create a verified account, sign in, visit /pricing, choose a plan and finish test checkout in the same browser. A two-hour cookie ties the claim to that browser. Save the one-time license in a secure password manager. The service retains a digest of the license. Treat the original key as access to the billing portal.
6. In the test WordPress site's wp-config.php, before WordPress loads, enable licensing only after you have the service and test key available.

    define('VIBEPORT_LICENSE_URL', 'https://billing.example');
    define('VIBEPORT_LICENSE_KEY', getenv('VIBEPORT_LICENSE_KEY'));
    define('VIBEPORT_LICENSE_REQUIRED', true);

7. Open VibePort Settings and verify the subscription. Verification sends the key and a digest of the home URL to the operator. Successful responses are cached for 15 minutes. A missing or unavailable subscription restricts tools in licensing mode. Release the site from its subscription before moving it to a new domain. Keep independent backups.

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
