# GT-FRAMEWORK-023-AUDIT — Independent audit of Introspection 0.1.0

> **Retomada**
> - Done and locally proved: Form Builder audit is approved; Introspection regressions, full PHPUnit, PHPStan, lint, Composer strict/audit, consumer and minimal install pass on the pushed fixes.
> - Closed decisions: strict snapshot imports; diagnostic messages are structural; context text is redacted; the unkeyed hash is not origin authentication.
> - Current blocker: none. CI run `51097939024` passed 24/24 jobs on `9473ad9580500ba85ced0c7bb5873ad0c5b55090`.
> - Next: commit and push this report, confirm the report commit CI, and release the governance reservation.

## Verdict

**APPROVED.** The candidate's source fixes are pushed to `main` at `9473ad9580500ba85ced0c7bb5873ad0c5b55090`. The full local checks, public-consumer scripts, and fresh CI passed. No tag, GitHub Release, or Packagist publication was created.

## Audit scope and evidence

- Original functional candidate: `bb72c97129ad6e45c6ac31a90073a8335cb0a050`.
- Original implementation report: `docs/mission/GT-FRAMEWORK-023.md`.
- Original CI runs: `51068124949` and `51068825453`, each reported as 24/24 jobs green before this audit.
- Independently reviewed snapshot serialization, schema validation, structural hashing, diff behavior, context redaction, tenant access semantics, reflection/autoload boundaries, database catalog readers, CLI paths, and existing regression coverage.
- Reused existing CI evidence for MySQL 8.4, PostgreSQL 17, Composer consumers, minimal install, PHP 8.1–8.5, Ubuntu and Windows. The new CI run must pass those checks after these source changes.

## Findings and corrections

1. **Snapshot import accepted ambiguous or incomplete documents.** The reader accepted a missing structural hash, defaulted a missing `truncated` flag, tolerated missing/unknown fields, and permitted null data for a non-failed section. `json_decode()` also silently collapsed duplicate JSON member names, including escaped spellings. The reader now requires the complete v1 contract, exact fields, `truncated: false`, a valid hash, status/data consistency, and unique decoded JSON keys. Regression cases cover missing and extra fields, malformed markers, duplicate keys, status/data inconsistencies, and tampering. JSON Schema conformance now rejects null data for complete/partial sections.

2. **Diagnostic text did not participate in integrity or diff results.** The structural hash included only diagnostic severity and code, and the differ ignored message changes. The hash and diff now include the full normalized diagnostic, including its redacted message. A regression proves message-only changes alter both the hash and diff.

3. **Context text bypassed central redaction.** Snapshot labels and scope types could contain a synthetic credential assignment in exports. Context text is now cleaned and checked by the configured redaction policy at capture and import. Tenant IDs remain present to bind tenant scope and are documented as internal metadata.

4. **Invalid snapshot errors echoed an untrusted section ID.** Reader wrappers now return generic validation messages without interpolating imported values. A regression verifies a duplicate attacker-controlled section ID is not echoed.

5. **Imported marker text bypassed redaction.** `Unavailable`/`Redacted` reasons and `Truncated` previews were normalized but the redactor returned marker objects unchanged. Synthetic credentials and personal data could therefore survive re-import. Marker reasons now pass through the literal policy, and sensitive truncation previews become `Redacted`. Direct and imported-snapshot regressions reproduce the pre-fix leak and verify redaction.

## Snapshot trust boundary

`structural_hash` is an unkeyed SHA-256 consistency check. It catches accidental edits when the hash is left unchanged; a party able to modify a snapshot can recompute it. It is not a signature, MAC, or proof of tenant identity. `SnapshotAccess` guards accidental cross-tenant handovers of trusted in-memory snapshots. Consumers must authenticate imported files through trusted storage or an external signature before trusting their tenant binding. Adding signed snapshot key management was outside this audit's existing contract.

Reflection in `AUTOLOAD` can invoke the consumer's registered autoloader, whose own file-loading code may have side effects; `LOADED_ONLY` avoids autoloading. Database visibility follows the selected database account and dialect. Schema readers issue fixed catalog SELECTs and do not read business rows; no new database changes were required.

## Verification

- Focused regression-first run: the new duplicate-key case failed before the reader fix; after correction, the snapshot reader tests passed.
- Full local suite: **191 tests, 1,493 assertions, 0 failures** on PHP 8.5.13.
- PHPStan maximum: passed with no errors and no baseline.
- PHP lint: 134 PHP files passed.
- `composer validate --strict`: passed.
- `composer audit --locked`: passed; no security advisories.
- Isolated Composer consumer: passed using public stable dependencies, default autoload and classmap-authoritative autoload; all distributed examples passed in both modes.
- Minimal installation check: passed.
- Code Audit `scan --changed`: 0 findings.
- `git-meta` for the functional fix: 0 findings.
- Public Composer consumer from the pushed `9473ad9` archive: passed with default and classmap-authoritative autoload; all distributed examples passed in both modes.
- Minimal install from the pushed archive: passed.
- New CI on the final functional fix: run [`51097939024`](https://github.com/gouveatech/introspection/actions/runs/51097939024), **24/24 jobs succeeded**: PHP 8.1–8.5 on Ubuntu/Windows, MySQL 8.4 + PostgreSQL 17, Composer consumer, minimal install, Code Audit and git-meta.

## Final references

- Functional correction commits: `9f4a44f7aa4712f7f8bf6ce24158f8697c4e1eb1` and `9473ad9580500ba85ced0c7bb5873ad0c5b55090` (final source SHA).
- CI run: https://github.com/gouveatech/introspection/actions/runs/51097939024 (24/24 succeeded).
- Report commit and final report SHA: pending.

## Independent verdict

**APPROVED FOR RELEASE.** The final 24-job matrix passed without failures or skipped required tests. This audit created no tag or release and did not register either package on Packagist.
