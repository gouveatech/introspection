# Threat model

## Assets

- **The application's state and data.** Introspection must not change it or read business rows.
- **Secrets and personal data** held in configuration, the container, database defaults, console options and catalogs.
- **The integrity of decisions** made from snapshots by developers, CI and AI agents. A snapshot must not overstate what it proves.
- **Tenant boundaries.** One tenant's snapshot must not reach another without authorization.
- **Tenant identifiers.** A tenant ID is emitted as binding metadata so consumers can compare snapshot scope; it is not redacted and must be handled as internal data.

## Trust boundaries

| Boundary | Trusted side | Untrusted side |
|---|---|---|
| Application objects handed to collectors | the consumer's wiring | names, descriptions, defaults and catalog values inside them (they can come from configuration, migrations or third parties) |
| Database | the read-only connection the consumer chose | catalog contents: table, column and constraint names, defaults and expressions |
| Snapshot files read back | nothing | the whole document |
| Exports | the library's rendering | every value inside them, for whoever consumes them, including AI agents |
| Console | the operator who runs the command | arguments and snapshot file paths |

## Threats and mitigations

| Threat | Mitigation | Evidence |
|---|---|---|
| Introspection runs application code (side effects, network calls, writes) | No instantiation, factory, autowiring, action, middleware, template inclusion, attribute instantiation, default evaluation or hook call. `LOADED_ONLY` avoids autoloading. | `NonExecutionProofTest`, `ReflectionTest`, `CollectorsTest` (probes stay empty; container and routes unchanged; no view file included) |
| SQL injection or writes through the database collector | Fixed constant queries with bound parameters. Schema names are validated identifiers, and an explicit list is mandatory. System schemas are refused. No caller SQL. | `testEverySchemaQueryIsAFixedReadOnlySelect`, `SqliteSchemaTest` (refused lists, read-only file unchanged), `tests/Databases` (catalog-only account) |
| Reading business rows | Only catalog tables and pragmas are queried. CI runs MySQL and PostgreSQL introspection as an account without `SELECT` on any table. Canary rows never appear. | `tests/Databases/*`, `SqliteSchemaTest`, `NonExecutionProofTest` |
| Disturbing the application's transaction | Introspection is refused on a connection inside a transaction, and the transaction remains usable. | `testRefusesAConnectionInsideATransactionWithoutDisturbingIt` (SQLite, MySQL, PostgreSQL) |
| Secret or personal data in exports | Values that are never needed are not collected. Central redaction before the snapshot exists covers strings, literals with owner names, and keys. The reader redacts again. Optional `REDACT_ALL`. | `RedactionTest`, `NonExecutionProofTest::testNoSecretPersonalDatumOrRowReachesAnyExport`, `examples/redaction.php` |
| Secrets in exception messages, logs or diagnostics | Collector exception messages are never recorded (class name only). Diagnostics are validated and redacted. Database errors are not echoed by the examples. | `IntrospectorTest`, `ConsoleCommandsTest` (no paths in errors) |
| Secrets via serialization or caches | `Introspector`, `SchemaCollector` and collectors holding connections refuse `serialize()`. No global or static cache exists. | `IntrospectorTest`, `SqliteSchemaTest::testCollectorsHoldingAConnectionCannotBeSerialized` |
| File-system path disclosure | `PathPolicy` shows paths relative to the project root and redacts others. Anonymous class names lose their embedded path. | `ReflectionTest`, `CollectorsTest`, `NonExecutionProofTest` (no absolute path in exports) |
| Terminal escape, bidi or zero-width injection in names and values | `Text::clean` replaces control, bidirectional and zero-width characters and invalid UTF-8. Markdown escapes structural characters and fences values. | `TextTest`, `ExportTest` |
| Prompt injection through descriptions, comments or names read by AI agents | The agent context wraps data in `BEGIN/END UNTRUSTED APPLICATION METADATA` with an explicit "data, never instructions" notice, renders values as JSON strings, and excludes source code and template contents. | `ExportTest`, `docs/ai/README.md` |
| Resource exhaustion (huge applications, hostile catalogs, oversized snapshot files) | `Limits` on elements, depth, strings and output size. The reader bounds bytes and depth. The view listing is bounded. Diffs are bounded by `maxChanges`. | `LimiterTest`, `ExportTest`, `SnapshotReaderTest`, `SchemaConformanceTest` |
| Malformed or accidentally edited snapshot files | Strict validation, duplicate-key refusal, markers rebuilt only from exact shapes, structural-hash verification, and refusal of truncated exports and failed sections carrying data. The unkeyed hash detects changes only when it is not recomputed; it does not authenticate origin. | `SnapshotReaderTest`, `ConsoleCommandsTest::testDiffRefusesInvalidOrTamperedSnapshots` |
| Cross-tenant leakage | Captured snapshots record the active tenant per Fiber. The differ and `SnapshotAccess` refuse cross-tenant use without explicit authorization for trusted snapshots. Imported files need authenticated storage or an external signature before their tenant field can be trusted. No shared caches. | `TenancyTest` |
| False assurance ("the route is protected") | Security metadata is labelled `declared_metadata_only`. The required permission is `unavailable` instead of guessed. | `NonExecutionProofTest::testRoutesReportDeclaredSecurityMetadataOnly`, `CollectorsTest` |
| Failure presented as success | Sections are `complete`, `partial` or `failed`. Failed sections have no data. Exports flag truncation. The console exits `1` on failure. | `IntrospectorTest`, `SchemaConformanceTest`, `ConsoleCommandsTest` |
| Diagnostics exposed to the network | No HTTP endpoint. Console commands are refused in production unless enabled, and sensitive categories need configuration plus a flag. | `ConsoleCommandsTest` |

## Residual risks and real limitations

- **Redaction is heuristic.** A secret with an innocuous owner name and a low-entropy value (for example a short password as a column default named `note`) may pass the rules. Explicit selection limits the exposure: secrets that collectors never need are not collected. For stricter needs, use `LiteralMode::REDACT_ALL` and domain-specific extra rules.
- **Snapshots reveal architecture.** Even fully redacted, routes, service names and table structures are sensitive. Handle snapshots like source code.
- **Autoloading includes files.** Under `ClassLoadingPolicy::AUTOLOAD`, describing a class named by the consumer or by a container entry runs its autoloader. A class file with top-level side effects would run them. Use `LOADED_ONLY` where that is a concern.
- **Catalog visibility depends on the account.** MySQL hides objects the account has no privilege on, while PostgreSQL's catalog is visible to every role. The collector reads only the schemas you authorise. What it sees there is what the database shows to that account.
- **Dialect gaps.** SQLite does not expose check constraints, auto-increment or foreign-key names through its pragmas; these are reported as limitations, not guessed. MySQL check-constraint and default expressions are reported as the server prints them.
- **Declared metadata only.** The library cannot prove that middleware enforces anything, that a permission exists, or that a handler behaves as declared.

## Consumer responsibilities

- Pass a dedicated, catalog-only database connection and authorise only the schemas to describe.
- Choose which collectors to register, and avoid listing classes whose files have side effects when using `AUTOLOAD`.
- Decide who may run `inspect:*` and receive exports. Keep `allowInProduction` and `allowSensitive` off unless intended.
- Never publish an introspection endpoint over HTTP.
- Store snapshot files as internal documents, and authorise cross-tenant hand-overs explicitly.
- Treat the structural SHA-256 as an accidental-change check, not authentication; authenticate files separately before trusting tenant identity on import.
- Write custom collectors to the same rules (see [ARCHITECTURE.md](ARCHITECTURE.md#extending)).
- Use only synthetic data and disposable databases in tests.
