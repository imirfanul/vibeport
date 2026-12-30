# VibePort

VibePort is a self-hosted WordPress plugin for building and editing sites with an AI assistant. Describe a change, review the proposed content or code in WordPress, then approve it locally. Undo is available for supported changes.

**Version 0.2.0 is a staging beta.** Requires WordPress 6.5 or later, PHP 8.1 or later and a single-site installation. Keep a restorable backup.

[Download the installable plugin](https://raw.githubusercontent.com/imirfanul/vibeport/master/dist/VibePort-0.2.0.zip) · [Setup guide](vibeport/guide/START-HERE.md) · [Tested features and limitations](vibeport/guide/FEATURES.md) · [Tool catalog](vibeport/guide/TOOLS.md)

## Try it on staging

1. Download [VibePort-0.2.0.zip](dist/VibePort-0.2.0.zip?raw=true). The repository archive also contains development tools, so choose the plugin ZIP inside **dist**.
2. Go to **WordPress Admin → Plugins → Add Plugin → Upload Plugin**, install the ZIP and activate VibePort.
3. Open **VibePort → Overview → Try a sample draft**. Inspect the proposal in **Reviews**, create the draft and try undo.
4. To try an interactive widget, enable **Interactive mini apps** in **Settings**, then select **Studio → Build calculator**. Inspect the code before running the preview.

The sample draft, calculator and manual brief editor work locally without an API key. For AI generation, connect an MCP client, paste a structured response from your assistant, or configure direct OpenAI requests. Give each client the smallest permission set it needs.

## Workflows

- Select a page element in the visual editor, preview mobile styles and propose a text or design change.
- Build layouts with supported WordPress blocks, Elementor widgets and Beaver Builder modules.
- Manage selected media, forms, custom fields, store records and site settings.
- Create a short-lived link for a client to comment on draft text without a WordPress account.
- Generate a starter theme or shortcode plugin, or embed a versioned HTML, CSS and JavaScript mini app.

The catalog contains 380 operations across all settings and integrations. The available set depends on the site. Native builder coverage varies. Consult the [builder matrix](vibeport/guide/FEATURES.md) before using a workflow on a client project.

## Development and testing

The [development guide](DEVELOPMENT.md) explains how to build the plugin, run the portable test suite and make a local staging copy. The [desktop bridge](companion/README.md) and [optional services](service/README.md) run outside WordPress. Independent mode requires no licensing server.

See the [verification notes](verification/README.md) for the tested versions, results and limitations. Direct AI and billing tests used simulated responses. The [SHA-256 checksum](dist/SHA256SUMS) covers the installable ZIP.

## License

[GPL-2.0-or-later](LICENSE)
