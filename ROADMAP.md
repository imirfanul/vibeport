# VibePort Sentinel — implementation progress

VibePort is **one WordPress plugin**. This roadmap describes Sentinel modules in that same plugin, not separate products. "Implemented" means working development scope, not production or marketplace certification.

| Milestone | Status | Delivered / remaining |
|---|---|---|
| Plugin foundation & source scanner | Implemented | Bounded token-based PHP reference extraction, file/line evidence, searchable index, admin tab and WP-CLI |
| ACF definitions & incremental analysis | Implemented | Key/name references, standard theme JSON differences, ambiguous selectors, SHA-256 reuse, cancellation |
| Direct dependency map & Impact Lab | Implemented, limited coverage | Evidence map and risk report; transitive graph, AST ownership, wrappers/dynamic calls remain |
| Runtime intelligence & change history | Initial implementation complete | Opt-in selected hook entries, option/post-meta actions, bounded history and best-effort origin; full profiling, raw SQL and broader metadata remain |
| Regression studio | Initial implementation complete | HTTP status/text, post status and scalar assertions, run history, pause/resume; browser, form and WooCommerce tests remain |
| Deployment intelligence | Started | Freshness gate, portable source/ACF manifest comparison and CLI exit codes; Git diff integration, real environment orchestration and automatic policy gates remain |
| AI/MCP intelligence | Pending | Explicit source-index access/permission scope, evidence-grounded explanations |
| Commercial hardening | Pending | Native MySQL/MariaDB, licensed ACF Pro test matrix, browser UI/hosting QA, security review, pricing and marketplace submission |

## Next engineering phase: deployment intelligence

The 0.4.0 milestone already starts this phase with manifest comparison and the release evidence gate. Next backlog:

- Define stable source component identities and a richer semantic dependency graph.
- Map Git changed paths/commits to indexed reference edges and identify impacted test candidates.
- Add reproducible GitHub Actions staging QA example using the CLI with a redacted JSON artifact.
- Design production/staging pairing and authenticated export workflows without silently transmitting customer source metadata.
- Expand no-code assertion library to browser visual/state checks and real ACF Pro fixtures.
- Add a risk policy engine with explicit configuration, approval and clear insufficient-evidence states; keep all production writes separately authorized.

## Release status

0.4.0 remains a development preview for disposable or authorized staging sites. Do not infer marketplace readiness from test-suite completion. Consult the current PR and test runner results for exact verification.
