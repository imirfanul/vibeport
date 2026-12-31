# VibePort Sentinel — implementation progress

VibePort is **one WordPress plugin**. This roadmap describes Sentinel modules in that same plugin, not separate products. "Implemented" means working development scope, not production or marketplace certification.

| Milestone | Status | Delivered / remaining |
|---|---|---|
| Plugin foundation & source scanner | Implemented | Bounded token-based PHP reference extraction, file/line evidence, searchable index, admin tab and WP-CLI |
| ACF definitions & incremental analysis | Implemented | Key/name references, standard theme JSON differences, ambiguous selectors, SHA-256 reuse, cancellation |
| Direct dependency map & Impact Lab | Implemented, limited coverage | Direct reference map and bounded upstream hook traversal. AST ownership, wrappers and dynamic calls remain |
| Runtime intelligence & change history | Initial implementation complete | Opt-in selected hook entries, option/post-meta actions, bounded history and best-effort origin; full profiling, raw SQL and broader metadata remain |
| Regression studio | Initial implementation complete | HTTP status/text, post status and scalar assertions, run history, pause/resume; browser, form and WooCommerce tests remain |
| Deployment intelligence | Initial implementation complete | Git blob verification, prioritized full suites, CLI policies and staging workflow template. Manual signed staging reviews supported. Hosted workflow execution and live deployment orchestration remain |
| AI/MCP intelligence | Initial implementation complete | Local findings, per-client MCP summary and optional OpenAI explanations. Broader AI quality evaluation remains |
| Commercial hardening | Started | Broader MySQL/MariaDB matrix, licensed ACF Pro, shared-host browser QA, security review, pricing and marketplace submission |

## 0.8.0 implementation progress

- Impact Lab follows simple class callbacks. Git planning uses upstream hook evidence and the most recent outcome for the same test ID.
- Administrators can pin a staging public key, request a signed passing report and explicitly approve, reject or revoke that evidence on a separate installation. No automated deployment.
- A review is advisory. It cannot verify an artifact, prove a deployment or assert that the staging site is still unchanged.

## 0.7.0 implementation progress

- Impact Lab follows up to four levels of hook registrations, with file and line evidence, branch limits and repeat detection.
- Test Studio compares retained runs by test ID across reordered and changed suites.
- Release Gate and WP-CLI can run a fresh staging scan and all assertions together. External deployment and a private hosted runner remain separate.
- Packaging checks cover minimum version declarations, release notes, bundled documentation, license files, archive safety and source parity. Commercial release still needs human review.

## 0.6.0 implementation progress

- Review a previously passing test, possible writes and named global hook callbacks alongside observed same-key events.
- Grant or revoke read-only diagnostics per MCP client. An optional direct explanation requires a fresh report and separate confirmation.
- Verify plugin metadata, archive layout, source parity and checksum using `python3 verification/check-release.py`. This is the first release packaging check for commercial hardening.

## 0.5.0 implementation progress

- Git change reporting supports repository, wp-content and single-component layouts. Deleted files and renamed paths require review.
- Test Studio prioritizes direct key matches while preserving full-suite coverage. Dynamic dependencies and removed call sites still require review.
- WP-CLI reports a bounded summary with standard and strict policies. The optional GitHub Actions template is disabled by default.
- The 0.4.0 upgrade, sentinel suites, native MariaDB and Chromium checks are documented in DEVELOPMENT.md.

## Next engineering phase

- Test provider output quality, permissions and compatibility on additional staging installations.
- Extend the dependency map to indirect calls and improve test selection using previous scan evidence.
- Validate the private staging workflow with authorized infrastructure and real ACF Pro fixtures.
- Bind signed reviews to a release artifact and support a second reviewer with a separate role.

## Release status

0.8.0 remains a development preview for disposable or authorized staging sites. Marketplace validation remains pending.
