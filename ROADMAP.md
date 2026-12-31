# VibePort Sentinel — implementation progress

VibePort is **one WordPress plugin**. This roadmap describes Sentinel modules in that same plugin, not separate products. "Implemented" means working development scope, not production or marketplace certification.

| Milestone | Status | Delivered / remaining |
|---|---|---|
| Plugin foundation & source scanner | Implemented | Bounded token-based PHP reference extraction, file/line evidence, searchable index, admin tab and WP-CLI |
| ACF definitions & incremental analysis | Implemented | Key/name references, standard theme JSON differences, ambiguous selectors, SHA-256 reuse, cancellation |
| Direct dependency map & Impact Lab | Implemented, limited coverage | Evidence map and risk report; transitive graph, AST ownership, wrappers/dynamic calls remain |
| Runtime intelligence & change history | Initial implementation complete | Opt-in selected hook entries, option/post-meta actions, bounded history and best-effort origin; full profiling, raw SQL and broader metadata remain |
| Regression studio | Initial implementation complete | HTTP status/text, post status and scalar assertions, run history, pause/resume; browser, form and WooCommerce tests remain |
| Deployment intelligence | Initial implementation complete | Git blob verification, prioritized full suites, CLI policies and staging workflow template. Hosted workflow execution, environment pairing and live deployment orchestration remain |
| AI/MCP intelligence | Started | Local release summary for manual review. Explicit MCP permission and interactive diagnostics remain |
| Commercial hardening | Pending | Broader MySQL/MariaDB matrix, licensed ACF Pro, shared-host browser QA, security review, pricing and marketplace submission |

## 0.5.0 implementation progress

- Git change reporting supports repository, wp-content and single-component layouts. Deleted files and renamed paths require review.
- Test Studio prioritizes direct key matches while preserving full-suite coverage. Dynamic dependencies and removed call sites still require review.
- WP-CLI reports a bounded summary with standard and strict policies. The optional GitHub Actions template is disabled by default.
- The 0.4.0 upgrade, sentinel suites, native MariaDB and Chromium checks are documented in DEVELOPMENT.md.

## Next engineering phase

- Add explicit read-only AI/MCP permission for redacted release summaries. Keep raw source and captured values out of the tool response.
- Extend the dependency map to indirect calls and improve test selection using previous scan evidence.
- Validate the private staging workflow with authorized infrastructure and real ACF Pro fixtures.
- Design authenticated environment pairing and explicit release approvals.

## Release status

0.5.0 remains a development preview for disposable or authorized staging sites. Marketplace validation remains pending.
