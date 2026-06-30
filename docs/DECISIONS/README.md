# Architecture Decision Records (ADRs)

Each ADR captures one **non-obvious** decision: the context that forced it, the
decision itself, and the consequences we accept. They are immutable once
accepted — to change a decision, write a new ADR that supersedes the old one
(note it in both). This is the project's institutional memory: read these before
re-litigating a settled call.

**Format:** Context · Decision · Consequences. Keep them short.

| ADR | Title | Slice |
| --- | --- | --- |
| [ADR-001](ADR-001-academic-year-as-dimension.md) | Academic year is a dimension, not duplicated data | 0 |
| [ADR-002](ADR-002-sequence-ledger-for-receipts.md) | Gapless numbers via a locked cursor + append-only ledger | 0 |
| [ADR-003](ADR-003-rbac-no-strict-set-equality.md) | RBAC migration proves no-loss + no-escalation, not strict set equality | 1 |
| [ADR-004](ADR-004-role-derivation-deny-direction.md) | Role derivation is deny-direction: quarantine, never guess | 1 |
| [ADR-005](ADR-005-username-is-the-credential.md) | Username is the canonical credential; login accepts email or username | 1 |
| [ADR-006](ADR-006-multi-school-primary-school.md) | Multi-school users get a primary school, full membership deferred | 1 |
| [ADR-007](ADR-007-legacy-fixture-schema-isolation.md) | The dirty-data fixture lives in a throwaway `*_fixture` schema | 1 (FU-1) |
| [ADR-008](ADR-008-api-token-auth.md) | Per-device Sanctum tokens, username login, lockout, structured events | 1 |
| [ADR-009](ADR-009-product-rebuild-posture.md) | Product-rebuild posture (Path B): legacy data is reference, not a migration target | cross-cutting |
| [ADR-010](ADR-010-student-identity-model.md) | Student identity: surrogate `id` + natural key `(school_id, gr_number)` | 2 |
| [ADR-011](ADR-011-cross-school-student-split.md) | Cross-school students split into separate identities, never auto-merge | 2 |
| [ADR-012](ADR-012-demo-seed-as-product-asset.md) | The demo-seed harness is a first-class product asset | 2 |
| [ADR-013](ADR-013-student-import-quarantine-scheme.md) | Student import: clean-path collapse + quarantine reason-code scheme | 2 |
