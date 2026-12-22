# GT-FRAMEWORK-023: Component Introspection 0.1.0 candidate

> **Retomada**
> - Feito e provado: biblioteca completa em `main` (código candidato `bb72c97`), CI run 51068124949 com os 24 jobs verdes (PHP 8.1–8.5 Ubuntu/Windows, MySQL 8.4 + PostgreSQL 17 com conta só de catálogo, consumidor Composer, instalação mínima, Code Audit e git-meta).
> - Decisões fechadas: só contratos públicos (o que não é exposto vira `unavailable`); metadados de segurança sempre `declared_metadata_only`; esquema do banco exige lista explícita e recusa conexão em transação; escopo de execução fica no contexto, fora do hash.
> - Bloqueio atual: nenhum. Aguardando auditoria independente; sem tag, Release ou Packagist.
> - Próximo passo: auditoria independente da candidata; depois, missão de release.

**Status:** candidate pushed to `main` of https://github.com/gouveatech/introspection; the complete CI matrix passed. Ready for independent audit. No tag, GitHub Release or Packagist registration was created. No other package and no production system was changed.

## Candidate

- Functional candidate: `bb72c97129ad6e45c6ac31a90073a8335cb0a050` (`feat: read-only application introspection library v0.1.0 candidate`), with the official identity and no co-authorship.
- This report is published in a documentation-only commit after the candidate (`docs/mission` is export-ignored, so it is not part of the distributed package).
- CI run for the candidate: https://github.com/gouveatech/introspection/actions/runs/51068124949. All 24 jobs succeeded:
  - quality on PHP 8.1, 8.2, 8.3, 8.4 and 8.5 × Ubuntu and Windows (10 jobs): composer validate --strict, lint, PHPUnit with no skips, PHPStan max, composer audit --locked online;
  - MySQL 8.4 + PostgreSQL 17 on PHP 8.1–8.5 (5 jobs);
  - Composer consumer on PHP 8.1 and 8.5 × Ubuntu and Windows (4 jobs);
  - minimal install on PHP 8.1 and 8.5 × Ubuntu and Windows (4 jobs);
  - Code Audit v1.1.0 scan and git-meta (1 job).

## Dependencies

- Required: `php >=8.1 <8.6` only.
- Optional, by collector (all stable Packagist releases, none of them a candidate):
  - `gouveatech/core` ^0.1.0;
  - `gouveatech/http` ^0.1.0;
  - `gouveatech/router` ^1.0.0;
  - `gouveatech/mvc` ^0.1.0;
  - `gouveatech/datalayer` ^0.2.0;
  - `gouveatech/console` ^0.1.1;
  - `gouveatech/events` ^0.1.0;
  - `gouveatech/multitenant` ^0.1.0.
- Development only: `gouveatech/authentication` ^0.1.1 and `gouveatech/authorization` ^0.1.0. A test proves that the middleware class names `HttpRouteCollector` recognises are the real published PSR-15 classes.
- Not used:
  - Persistence 0.2: the schema collector needs only the DataLayer connection.
  - Validator: no validation contract is involved.
  - Form Builder: referenced only for future integration, and it is not published.
- Contracts examined before writing code: Core `Container::inspect()`, `ServiceProvider`, `Module`/`ModuleMetadata`, `ExecutionScope`; HTTP `Router::routes()` and `Route`; Router 1.x `Route`; `MvcConfiguration`; DataLayer `Connection`; Console `CommandRegistry`, `CommandDefinition`, `OptionDefinition`, `ExitCode`, `Application`; Events `ListenerRegistry::describe()`; Multitenant `TenantScope`/`TenantId`; Authentication/Authorization middlewares.
- ROADMAP.md and SEQUENCIA-TECNICA.md in the ADM repository: this library is the foundation the DevTools MCP will consume. The MCP server itself, model clients, code generation and remote execution are out of scope and were not implemented.

## Functionality and public contracts

| Area | Public API |
|---|---|
| Orchestration | `Introspector` (`snapshot()`, `collectors()`, `redactionPolicy()`, `limits()`), `Selection`, `Limits`, `Version` |
| Model | `Model\Snapshot`, `Section`, `SectionStatus`, `Diagnostic`, `Severity`, `SnapshotContext`, `Marker`, `Unavailable`, `Redacted`, `Truncated`, `Status`, `Literal` |
| Collectors | `Collector\CollectorInterface`, `CollectionContext`, `Core\ContainerCollector`, `Core\ProviderCollector`, `Http\HttpRouteCollector`, `Router\StandaloneRouteCollector`, `Mvc\MvcCollector`, `Database\SchemaCollector`, `Php\ClassCollector`, `Console\ConsoleCommandCollector`, `Events\EventListenerCollector` |
| Database readers | `Collector\Database\SchemaReader` (abstract), `SqliteSchemaReader`, `MySqlSchemaReader`, `PostgreSqlSchemaReader` (`queries()` exposes the fixed SQL for audit) |
| Reflection | `Reflection\ClassMetadataReader`, `CallableDescriber`, `ClassLoadingPolicy` |
| Redaction | `Redaction\RedactionPolicy`, `Redactor`, `LiteralMode` |
| Normalization | `Normalization\Normalizer`, `Text`, `Limiter` |
| Export | `Export\JsonExporter`, `ArrayExporter`, `MarkdownExporter`, `AgentContextExporter`, `DocumentBuilder`, `TextBudget` |
| Diff | `Diff\SnapshotDiffer`, `SnapshotDiff`, `Change` |
| Reader | `Serialization\SnapshotReader` |
| Tenancy | `Tenancy\ContextProviderInterface`, `FixedContextProvider`, `TenantScopeContextProvider`, `SnapshotAccess` |
| Console | `Console\IntrospectionCommands`, `CommandsConfiguration`, `OutputFormat` (`InspectCommand` and `DiffCommand` are internal) |
| Support | `Support\PathPolicy`, `ClassNames`, `Tree`, `Values` |
| Exceptions | `Exception\IntrospectionException`, `InvalidConfigurationException`, `InvalidMetadataException`, `InvalidSnapshotException`, `UnauthorizedSchemaException`, `CrossTenantSnapshotException` |
| Schemas | `resources/schema/snapshot-v1.schema.json`, `resources/schema/diff-v1.schema.json` |

Requirement coverage, mission section by section:

| § | Requirement | Where |
|---|---|---|
| 3 | Independent core; discovery, collection, normalization, redaction, snapshots, export and integrations separated; no AI or network at runtime | `src/` namespaces, `docs/ARCHITECTURE.md`, minimal-install check |
| 4 | Container metadata without instantiation, factories or autowiring; no private reflection; unavailable metadata marked | `ContainerCollector`, `ProviderCollector`, `NonExecutionProofTest` |
| 5 | Routes, handlers, middlewares, constraints, names; declared vs proven; no execution | `HttpRouteCollector`, `StandaloneRouteCollector`, `CollectorsTest` |
| 6 | Controllers, actions, views, layouts, components, route mappings; no constructors, no template loading or content | `MvcCollector`, `NonExecutionProofTest` |
| 7 | MySQL, PostgreSQL and SQLite structure; redacted defaults; no rows, writes, DDL or caller SQL; authorised schemas | `SchemaCollector` and readers, `SqliteSchemaTest`, `tests/Databases` |
| 8 | Classes, interfaces, traits, enums, public methods, parameters, return types, attributes; no attribute instantiation or evaluation | `ClassMetadataReader`, `ClassCollector`, `ReflectionTest` |
| 9 | Immutable, versioned, deterministic snapshots; selection; diff; diagnostics; four distinct states | `Snapshot`, `Selection`, `SnapshotDiffer`, `IntrospectorTest`, `DiffTest` |
| 10 | JSON, arrays, Markdown, agent context; versioned schema; limits with explicit truncation; untrusted text | `Export\*`, `resources/schema`, `ExportTest`, `SchemaConformanceTest` |
| 11 | Read-only; central redaction before export; leak prevention in exceptions, diagnostics and serialization; adversarial input | `RedactionPolicy`, `Redactor`, `Text`, `RedactionTest`, `TextTest` |
| 12 | Core and Multitenant integration; ExecutionScope; no cross-tenant sharing; no global caches; isolation across apps, tenants, instances, Fibers, runs | `Tenancy\*`, `TenancyTest`, `IntrospectorTest` |
| 13 | `inspect:container`, `inspect:routes`, `inspect:schema`, `inspect:application`, `inspect:diff`; JSON and Markdown; sensitive gating; no HTTP endpoints | `Console\*`, `ConsoleCommandsTest` |
| 14 | Contracts for the DevTools MCP; example contexts | `docs/ai/README.md`, `docs/ai/examples/*` |
| 15 | Synthetic application covering every area; runs from `vendor/` | `examples/`, `ExamplesTest`, `scripts/consumer-check.php` |
| 16 | CI matrix, quality gates, real databases, proofs | `.github/workflows/ci.yml`, this report |
| 17 | Documentation | `README.md`, `CHANGELOG.md`, `SECURITY.md`, `docs/ARCHITECTURE.md`, `docs/THREAT-MODEL.md`, `docs/ai/README.md` |

## Security evidence (mission §16 proofs)

| Proof | Test |
|---|---|
| Factories are not executed | `NonExecutionProofTest::testAFullSnapshotRunsNoApplicationCodeAndChangesNothing` (probe `factory:InvoiceNumberer` absent), `testFactoriesInstancesAndParameterValuesAreNeverCollected` |
| Controllers are not executed (constructor or actions) | same test (probes `construct:CustomerController`, `action:*` absent) |
| Middlewares are not executed | same test; `CollectorsTest` (anonymous and real Authentication/Authorization middlewares) |
| Attributes are not instantiated | `ReflectionTest::testDescribesClassesWithoutRunningAnyOfTheirCode` (attribute arguments with `new`), synthetic `#[Audited(new SystemClock())]` |
| Business data is not read | canary rows absent from every export (SQLite, MySQL, PostgreSQL); MySQL and PostgreSQL introspection runs as an account that cannot `SELECT` any row (`testTheRestrictedAccountCanNeitherReadNorWriteRows`) |
| Secrets are not exported | `testNoSecretPersonalDatumOrRowReachesAnyExport` × JSON, Markdown, context, array; console and example subprocesses; consumer check; minimal check |
| No SQL write is performed | static audit of every reader query (`testEverySchemaQueryIsAFixedReadOnlySelect`); a SQLite file opened read-only is byte-for-byte unchanged and refuses writes; restricted MySQL/PostgreSQL accounts |
| Introspection does not change application state | container `inspect()` output, route count, active scopes and frozen state unchanged; no template file included; no output produced |

## Tests and results

- Default suite (`tests/Unit`, `tests/Integration`): 177 tests, 1427 assertions, 0 skipped. Green locally on PHP 8.5.13 and on PHP 8.1.25 (with a scratch `php.ini` that fixes `extension_dir`, without changing the installation), and in CI on PHP 8.1–8.5 on Ubuntu and Windows.
- Database suite (`tests/Databases`): 12 tests (6 per server) against MySQL 8.4 and PostgreSQL 17 service containers in CI, on every PHP version, with `GT_INTROSPECTION_REQUIRE_*=1` and `--fail-on-skipped`. A missing server or PDO driver fails, it never skips. The suite refuses any host other than localhost. It was not run locally: no local database was created, as governance requires.
- PHPStan level max on `src`, `tests`, `examples` and `scripts`: 0 errors, no baseline. Four inline `@phpstan-ignore argument.type` remain in tests, each on a deliberately invalid argument that exercises runtime validation (`new stdClass()` as a collector, an invalid route map, non-list schema lists). The same practice exists in `gouveatech/testing`.
- `composer validate --strict`: valid. `composer audit --locked` (online): no advisories.
- Lint: 134 PHP files, no errors.
- Code Audit 1.1.0 `scan . --fail-on low`: 156 files, 0 findings. `git-meta` with the git-guard policy: 0 findings.
- Consumer check (local, PHP 8.5, Windows): the `git archive` installed by Composer with only Packagist releases; the 12 example runs succeed from `vendor/gouveatech/introspection` with the default and the authoritative class-map autoloader; no warning, no synthetic secret and no consumer path in any output.
- Minimal check (local): installed with nothing but the package; a custom collector, the class collector, redaction, every exporter, the diff and the reader work; the examples explain which package to install instead of failing fatally.
- `docs/ai/examples` are reproducible: `scripts/generate-ai-examples.php --check` passes on PHP 8.1 and 8.5, and a test fails if they drift.

## Defects found and fixed during the mission

Every defect has a regression test.

1. **The active execution scope changed the structural hash.** The container section carried `active_scope` and `active_scope_count`, which are runtime state. Two snapshots of the same structure taken inside and outside a Core scope hashed differently. Fixed: the scope type is recorded only in the snapshot context, outside the hash. Regression: `TenancyTest::testTheCoreExecutionScopeIsRecordedButNotHashed`.
2. **The output byte limit could hide a failure.** When a JSON export exceeded `maxOutputBytes`, sections were stubbed from the end. A failed section then received a `truncated` data marker, which contradicts "data is null exactly when failed", and its diagnostic was dropped. Fixed: failed sections are never stubbed, stubs keep their diagnostics, and the largest data is reduced first. Regression: `SchemaConformanceTest::testTruncatedFailedAndPartialSnapshotsConform`.
3. **`SnapshotReader` accepted a failed section carrying data.** Fixed: such a document is refused. Regression: `SnapshotReaderTest` case `failed with data`.
4. **The database tests could skip silently.** With the PDO driver missing, the `RequiresPhpExtension` attribute would skip them even when `GT_INTROSPECTION_REQUIRE_*` was set. Fixed: the requirement flag now makes a missing driver a failure too.
5. **`never` return type on arrow functions in tests is invalid on PHP 8.1.** Found by PHPStan with `phpVersion: 80100`. Fixed with regular closures.
6. **The synthetic module declared the constraint `^0.1`, which Core refuses.** The section came out `failed` with a safe diagnostic, which showed the error isolation working, but the example was wrong. Fixed to full semantic versions (`^0.1.0`, `^1.0.0`). `CollectorsTest::testAModuleWithInvalidMetadataIsReportedAsAFailedSectionNotAnEmptyOne` keeps the failure path covered.

## Real technical limitations

These are limitations of the published contracts, of PHP or of the database engines. They are reported as `unavailable` or `limitations` in the data and documented in the README and THREAT-MODEL.

- **Container:** Core does not expose factory return types or the application's providers and modules. Factory products are `unavailable`, and providers and modules come from `ProviderCollector` with the objects the application registered.
- **HTTP:** route groups are flattened at registration, the kernel middleware queue is not exposed, and `AuthorizationMiddleware` keeps its permission private. Group and permission are `unavailable`, and authorization is reported as declared metadata only.
- **Router 1.x:** the router does not list its routes and `Route` exposes only the method and middlewares. The consumer hands over the routes, and path, name, parameters and handler are `unavailable`.
- **Reflection:**
  - default values and attribute arguments cannot be read without evaluating code, so they are never read;
  - under `AUTOLOAD`, describing a class includes its file through the autoloader (use `LOADED_ONLY` to avoid that);
  - PHP reports trait methods as declared by the using class.
- **SQLite:** pragmas expose neither check constraints, nor `AUTOINCREMENT`, nor foreign-key names. These are listed as limitations, foreign keys get positional IDs (`fk_0`), and nothing is parsed from the `CREATE` statement text.
- **Catalog visibility** depends on the account: MySQL hides objects without privileges, while PostgreSQL's catalog is visible to every role. The collector reads only authorised schemas.
- **Redaction is heuristic.** Explicit selection is the first line of defence, and `LiteralMode::REDACT_ALL` is available.

## Out of scope (not implemented, by mission)

- The MCP server, LLM or model clients, code generation, remote execution and changes to applications.
- HTTP diagnostic endpoints.

## Directories changed

- Only `C:\xampp\htdocs\gouveatech\introspection`.
- Temporary directories created by the checks (consumer projects in `%TEMP%`, a scratch `php.ini` for PHP 8.1, debug scripts in the session scratchpad) were removed by the scripts or are in the session scratchpad.
- NTFS ownership of the created files was not checked; no permission anomaly was observed.

## Pending items and owner decisions

- Independent audit of the candidate.
- After approval, a separate mission for the tag, GitHub Release, Packagist registration and the ADM inventory entry.
