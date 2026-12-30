# VibePort 0.2.0 test summary

The checks used disposable local sites. The [portable suite](../runtime/) and the [optional service tests](../service/tests.mjs) are available here. See [DEVELOPMENT.md](../DEVELOPMENT.md) for the steps to run them. The larger integration environments require separate WordPress installations and plugins.

| Environment | Result and scope |
| --- | --- |
| WordPress 6.5.5 and SQLite | 167 checks passed on each of PHP 8.1.34 and 8.3.37. The installable ZIP, project exports, HTTP MCP, desktop bridge and admin forms were exercised. |
| WordPress 7.2 with PHP 8.4.29 and SQLite | 91 checks passed with selected public plugins, including WooCommerce, Elementor, Beaver Builder Lite and Advanced Custom Fields. |
| WordPress 7.2 with PHP 8.4.29 and MariaDB | Three tests passed using stored Brizy, SeedProd and Visual Composer examples. These covered text replacement, storage and undo. The vendor editors still require separate testing. |
| Chromium | Eleven admin views were checked at 390 and 1150 pixels. Browser checks covered visual text and style edits, approvals, undo, the interactive quote calculator, six library block types and mobile guest feedback. |
| Staging tools | SQLite and MariaDB clone tests passed. The screenshot comparison detected an intentional change at three widths. An accessibility check found a list issue on the test theme at tablet and desktop widths. |
| External services | OpenAI and Stripe responses were simulated. Live AI account access, checkout and billing remain unverified. |

The [feature matrix](../vibeport/guide/FEATURES.md) describes builder-specific limitations. This is a staging beta. Test backups, upgrades and recovery with the site configuration you intend to support.
