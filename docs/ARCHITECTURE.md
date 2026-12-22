# Architecture

GouveaTech Introspection turns the structure of a running PHP application into data without running the application. This document describes the pipeline, the components and the decisions behind them.

## Pipeline

~~~text
collectors ──> normalization ──> redaction ──> limits ──> Snapshot ──> exporters (JSON, array, Markdown, agent context)
  (discovery and                                            │
   metadata collection)                                     ├──> SnapshotDiffer ──> SnapshotDiff ──> exporters
                                                            │
JSON file ──> SnapshotReader (validate, normalize, redact, limit) ──> Snapshot
~~~

1. **Collection.** `Introspector::snapshot()` creates a fresh `CollectionContext` for the run and calls each selected `CollectorInterface::collect()`. A collector discovers its subject through a public contract (for example `Container::inspect()` or `Router::routes()`) and returns plain arrays, scalars, markers and `Literal` values. A throwing collector does not stop the run. Its section becomes `failed`, with a diagnostic that names only the exception class.
2. **Normalization** (`Normalization\Normalizer`, `Text`). Strings are cleaned: invalid UTF-8, C0 and C1 controls, DEL, bidirectional and zero-width characters, line separators and the BOM become U+FFFD, and CRLF becomes LF. Non-finite floats, resources, objects other than markers and `Literal`, and keys starting with `$` are refused as invalid metadata. Depth is capped.
3. **Redaction** (`Redaction\Redactor`, `RedactionPolicy`). Strings matching a secret rule become `Redacted`. A `Literal` is resolved with the rules that apply to its owner name and value. Keys containing a secret are replaced. Diagnostics are redacted too.
4. **Limits** (`Normalization\Limiter`, `Limits`). Lists, maps, depth and strings are bounded. A `Truncated` marker records what was cut.
5. **Snapshot** (`Model\Snapshot`). The sections are sorted, and the structural hash is the SHA-256 of the canonical JSON of the schema, version, label, tenant and sections. The timestamp, generator and execution scope are excluded, so equal structures hash equally on every run, machine and scope.
6. **Export** (`Export\*`). Exporters render a snapshot or a diff. Stricter export limits are applied again, and a changed document is flagged `truncated`. JSON output can be bounded in bytes.

The order matters. Redaction runs before limits, so a truncated preview never shows the part of a secret that a rule would have matched. Everything runs before the snapshot exists, so no code path can export unredacted data.

## Components

| Namespace | Responsibility |
|---|---|
| `Introspector`, `Selection`, `Limits`, `Version` | orchestration, explicit selection, bounds, schema versions |
| `Collector\*` | discovery and metadata collection, one adapter per published contract |
| `Reflection\*` | safe reflection: class and function metadata, callable descriptions, class-loading policy |
| `Normalization\*` | text cleaning, value validation, limits |
| `Redaction\*` | the central policy and its application |
| `Model\*` | immutable value objects: snapshot, section, diagnostic, markers, context |
| `Export\*` | JSON, array, Markdown and agent-context rendering, output budgets |
| `Diff\*` | structural comparison |
| `Serialization\SnapshotReader` | reading untrusted snapshot documents |
| `Tenancy\*` | snapshot context and cross-tenant hand-over guard |
| `Console\*` | the optional `inspect:*` commands |
| `Support\*` | class-name sanitization, path policy, canonical JSON, value helpers |

Required dependency: PHP only. Each collector imports the classes of the package it reads, so a consumer installs only the packages it uses. The minimal-install check in CI proves the core needs none of them.

## Decisions

**Public contracts only.** Collectors read what the published packages expose, never private properties. When a contract does not expose something, the value is `Unavailable` with a reason that names the gap, and nothing is inferred. Examples:

- Core `Container::inspect()` gives kinds, lifetimes, targets and parameter names. It gives no factory return types and no providers.
- `gouveatech/http` flattens route groups at registration and does not expose the kernel middleware queue.
- `AuthorizationMiddleware` keeps its permission private.
- `gouveatech/router` 1.x exposes only the method and middlewares of a route.

**No execution.** Reflection reads declarations only:

- `ReflectionParameter::getDefaultValue()` and `ReflectionAttribute::getArguments()` or `newInstance()` can run `new` expressions and constant lookups, so they are never called. Defaults are `default_not_evaluated` and attribute arguments are `attribute_arguments_not_evaluated`.
- Factories, constructors, actions, middlewares, components, command factories, listeners and provider or module hooks are described, never called.
- Templates are found by listing file names, without opening the files.
- With `ClassLoadingPolicy::LOADED_ONLY` the reader does not even trigger autoloading. A failing autoloader counts as "class not found" and does not stop the run.

**Declared versus proven.** Security metadata on routes carries `evidence: declared_metadata_only`. The collector says that an authentication or authorisation middleware is declared. It does not claim the route is protected, and it does not deduce permissions.

**Honest status.** `complete`, `partial` (a warning or error diagnostic was reported) and `failed` (no data) are distinct. A failure is never an empty success. A missing database schema is a `partial` section with `found: false`, not an empty table list.

**Determinism.**

- Collectors sort their output by stable keys.
- Canonical JSON sorts map keys.
- The hash ignores volatile fields, including the active execution scope, which is recorded only in the context.
- Each run creates its own `CollectionContext`. Nothing is cached across runs, instances, tenants or Fibers, and there is no static mutable state.

**Databases.**

- Each dialect reader (`SqliteSchemaReader`, `MySqlSchemaReader`, `PostgreSqlSchemaReader`) holds its queries as constants with bound parameters, and `queries()` exposes them for audit.
- MySQL uses `information_schema`, without the statistics columns. PostgreSQL uses `pg_catalog` with `format_type`, `pg_get_expr` and `pg_get_constraintdef`. SQLite uses the `pragma_*` table-valued functions inside `SELECT`.
- The collector refuses a connection that is in a transaction, because a failing catalog query would abort a PostgreSQL transaction owned by the application.
- Dialect gaps are listed under `limitations`.

**Reading snapshots back.** A snapshot file is untrusted. `SnapshotReader`:

- bounds size and depth;
- validates every field;
- rejects duplicate object keys, including escaped spellings of the same key;
- rebuilds markers only from their exact shapes, so a forged marker is plain data, not a marker;
- runs normalization, redaction and limits again;
- requires and verifies the structural hash.

It refuses truncated exports, because comparing them would report false changes.

The SHA-256 structural hash is deterministic integrity metadata, not a signature or MAC. Anyone who can edit a snapshot can recompute it. Do not use an imported snapshot's tenant field as proof of tenant identity unless the consumer has authenticated the file through a trusted channel or an external signature scheme. `SnapshotAccess` guards accidental cross-tenant hand-overs of trusted in-memory snapshots; it does not authenticate imported files or replace authorization.

**Tenancy.** The snapshot context records the tenant that is active when the snapshot is taken (per Fiber, through `TenantScope`). The differ and `SnapshotAccess` refuse cross-tenant use unless the caller authorises it explicitly.

## Snapshot schema (version 1)

The full JSON Schemas are in [resources/schema](../resources/schema). In short:

~~~json
{
  "schema": "gouveatech.introspection.snapshot",
  "schema_version": 1,
  "generator": {"name": "gouveatech/introspection", "version": "0.1.0"},
  "generated_at": "2026-12-22T00:00:00Z",
  "structural_hash": "<sha256>",
  "context": {"label": "synthetic-app", "tenant": "text:tenant-alpha", "scope_type": "cli_command"},
  "sections": [
    {"id": "routes.http", "category": "routes", "status": "complete", "data": {"...": "..."}, "diagnostics": []}
  ],
  "truncated": false
}
~~~

A new major schema version will be introduced for any incompatible change. `SnapshotReader` refuses versions it does not know.

## Reflection limits

- Reflection describes declarations, not runtime values. Default values and attribute arguments are never evaluated, so they are reported as present but unavailable.
- Under `AUTOLOAD`, describing a class runs its autoloader, which includes its file. Under PSR-4 that file only declares the class, but a file with top-level code would run that code. Use `LOADED_ONLY`, or list only classes whose files have no side effects, when this matters.
- Closures are described by signature only (`{closure}`). Their bound variables are never read.
- Anonymous class names are reduced to `class@anonymous` or `<Interface>@anonymous`, without the file path PHP embeds in them.
- Enum backing values are literals and go through redaction.
- Trait methods are reported as declared by the class that uses the trait, because PHP's reflection reports them that way.

## Extending

Implement `CollectorInterface` and register it with the introspector. A collector must:

- read only public contracts and declarations;
- return arrays, scalars, markers and `Literal` values (owner name included), and never objects;
- report gaps as `Unavailable` and problems through `CollectionContext::report()`;
- throw `InvalidMetadataException` for malformed metadata;
- use `CollectionContext::reader()` and `describeClass()`, so the class-loading policy and the per-run memo apply.

Exporters can be added in the same way by consuming `Snapshot::toArray()` or `Export\DocumentBuilder`.
