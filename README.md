# GouveaTech Introspection

The official read-only introspection library of the GouveaTech PHP Framework. It describes the real structure of a PHP application (container, routes, MVC, database schema, PHP classes, console commands and event listeners) without running the application, and turns it into immutable, versioned snapshots that developers, command-line tools and AI agents can read, export and compare.

It is the foundation of the future DevTools MCP server. It contains no MCP server, no model client, no code generation and no remote execution.

Version: **v0.2.0**. Install with Composer: `composer require --dev gouveatech/introspection:^0.2.0`.

## What it guarantees

- **Read-only.** It never instantiates services, runs factories, triggers autowiring, constructs controllers, calls actions or middlewares, renders or includes templates, instantiates attributes, evaluates default values, or calls provider and module hooks. The test suite proves each of these on a synthetic application (see [Proofs](#proofs)).
- **No business data.** Database collectors run fixed, parameterised catalog queries (`SELECT` only) on schemas you authorise explicitly. They never read table rows and never accept SQL from the caller.
- **Nothing is invented.** When a public contract does not expose a piece of metadata, the value is an explicit `unavailable` marker with a reason. Private properties are never read through reflection.
- **Central redaction before export.** Secrets, credentials, personal data and secret-looking values are replaced by `redacted` markers before a snapshot exists. Exceptions, diagnostics and serialization go through the same policy.
- **Honest results.** Every section is `complete`, `partial` or `failed`. A failure is never reported as an empty success, and a truncated export says so.
- **Deterministic.** Ordering is stable and the structural hash excludes the timestamp, generator and execution scope.

## Requirements

- PHP 8.1 through 8.5 and Composer 2. Source-available license: MIT + Commons Clause 1.0 + GouveaTech Addendum 1.0.
- No required Composer dependency besides PHP. No network access, no AI provider and no external service at runtime.

Each collector needs only the package it reads:

| Collector | Category | Needs |
|---|---|---|
| `Collector\Core\ContainerCollector` | `container` | `gouveatech/core` ^0.1 |
| `Collector\Core\ProviderCollector` | `providers` | `gouveatech/core` ^0.1 |
| `Collector\Http\HttpRouteCollector` | `routes` | `gouveatech/http` ^0.1 |
| `Collector\Router\StandaloneRouteCollector` | `routes` | `gouveatech/router` ^1.0 |
| `Collector\Mvc\MvcCollector` | `mvc` | `gouveatech/mvc` ^0.1 |
| `Collector\Database\SchemaCollector` | `schema` | `gouveatech/datalayer` ^0.2 and `pdo_sqlite`, `pdo_mysql` or `pdo_pgsql` |
| `Collector\Console\ConsoleCommandCollector` and the `inspect:*` commands | `console` | `gouveatech/console` ^0.1.1 |
| `Collector\Events\EventListenerCollector` | `events` | `gouveatech/events` ^0.1 |
| `Tenancy\TenantScopeContextProvider` | (context) | `gouveatech/multitenant` ^0.1 |
| `Collector\Php\ClassCollector`, exporters, diff, reader, redaction | `php` | nothing |

CI proves that the core works with no optional package installed.

## Installation

After the owner registers the package on Packagist, install it as a development dependency:

~~~sh
composer require --dev gouveatech/introspection:^0.2.0
~~~

To run this repository's checks from a source checkout:

~~~sh
composer install
composer check            # validate, lint, tests, PHPStan max, composer audit
composer consumer-check   # install the git archive in a clean project and run the examples from vendor/
composer minimal-check    # install with no optional package and use the core
~~~

## Quick start

~~~php
use GouveaTech\Introspection\Collector\Core\ContainerCollector;
use GouveaTech\Introspection\Collector\Database\SchemaCollector;
use GouveaTech\Introspection\Collector\Http\HttpRouteCollector;
use GouveaTech\Introspection\Export\AgentContextExporter;
use GouveaTech\Introspection\Export\JsonExporter;
use GouveaTech\Introspection\Export\MarkdownExporter;
use GouveaTech\Introspection\Introspector;
use GouveaTech\Introspection\Selection;
use GouveaTech\Introspection\Support\PathPolicy;

$introspector = new Introspector(
    [
        new ContainerCollector($container),
        new HttpRouteCollector($router),
        // A dedicated read-only connection and the schemas you authorise explicitly.
        new SchemaCollector($readOnlyConnection, ['app']),
    ],
    paths: new PathPolicy(__DIR__), // file paths are shown relative to the project root, never absolute
);

$snapshot = $introspector->snapshot();                              // every collector
$routes = $introspector->snapshot(Selection::categories('routes'));   // one category

echo (new JsonExporter())->snapshot($snapshot);          // schema gouveatech.introspection.snapshot v1
echo (new MarkdownExporter())->snapshot($snapshot);      // documentation
echo (new AgentContextExporter())->snapshot($snapshot);  // compact context for AI agents
~~~

Executable examples with a synthetic application live in [examples/](examples/). They also run from `vendor/gouveatech/introspection/examples` in a Composer project:

| Example | Shows |
|---|---|
| `php examples/inspect-application.php [--format=json\|context]` | container, providers, routes, MVC, console, events, PHP classes and a SQLite schema |
| `php examples/console.php inspect:routes` | the `inspect:*` commands wired on `gouveatech/console` |
| `php examples/diff-snapshots.php` | a structural comparison after a route is added |
| `php examples/two-tenants.php` | snapshots bound to two synthetic tenants; cross-tenant comparison refused |
| `php examples/redaction.php` | every planted synthetic secret and canary row is absent from the export |
| `php examples/database-metadata.php` | MySQL or PostgreSQL metadata of a disposable database given by environment variables |

## Snapshots

`Introspector::snapshot(?Selection $selection)` runs the selected collectors and returns an immutable `Model\Snapshot`:

- `sections()` sorted by ID; `section($id)`; `category($category)`; `hasFailures()`; `structuralHash()`; `toArray()`.
- `context`: label, tenant (canonical tenant ID or `null`) and the type of the active Core execution scope.
- `generatedAt` and `generatorVersion`. Neither is part of the structural hash.

Each `Model\Section` has an `id`, a `category`, a `status` (`COMPLETE`, `PARTIAL` or `FAILED`), `data` (`null` exactly when failed) and `diagnostics` (`info`, `warning` or `error`, each with a code and a safe message). A collector that throws produces a failed section whose diagnostic names only the exception class: exception messages are never recorded, because they may carry secrets.

Values that are not plain data are markers:

| Marker | JSON | Meaning |
|---|---|---|
| `Model\Unavailable` | `{"$status": "unavailable", "reason": "..."}` | the component or its contract does not expose this |
| `Model\Redacted` | `{"$status": "redacted", "reason": "<rule>"}` | removed by the redaction policy; the reason names the rule, never the value |
| `Model\Truncated` | `{"$status": "truncated", "limit": "...", "omitted": n}` | a limit cut this value |

`Selection::all()`, `Selection::categories(...)`, `Selection::collectors(...)` and `->excluding(...)` select collectors explicitly. An unknown collector ID is refused.

The JSON documents follow versioned JSON Schemas: [resources/schema/snapshot-v1.schema.json](resources/schema/snapshot-v1.schema.json) and [resources/schema/diff-v1.schema.json](resources/schema/diff-v1.schema.json). The tests validate every export against them.

## Comparing snapshots

~~~php
use GouveaTech\Introspection\Diff\SnapshotDiffer;
use GouveaTech\Introspection\Serialization\SnapshotReader;

$before = (new SnapshotReader())->fromFile('before.json');   // untrusted input: validated, re-redacted, re-limited
$diff = (new SnapshotDiffer())->diff($before, $introspector->snapshot());
$diff->identical();
$diff->changesIn('routes.http');
~~~

Lists whose elements have unique IDs are compared by ID (`data.routes[GET /health]`), so a reordered list is not a change. Snapshots bound to different tenants are refused unless you pass `allowCrossTenant: true`. `SnapshotReader` refuses exports that were truncated, documents whose hash does not match their content, failed sections that carry data, and oversized or too deeply nested input.

## Export limits

`Limits` bounds every snapshot and export: `maxElements` (5000 per list or map), `maxDepth` (24), `maxStringBytes` (2048) and `maxOutputBytes` (8 MiB). The introspector applies the limits before the snapshot exists, so the structural hash describes what was kept. An exporter given stricter limits marks the document `"truncated": true`. If a JSON export would exceed `maxOutputBytes`, the largest section data is replaced by `truncated` markers first; failed sections and their diagnostics are always kept.

## Redaction

`Redaction\RedactionPolicy` is applied to every string before a snapshot exists, and again by `SnapshotReader`:

- **Secret-looking strings** anywhere (private keys, JWTs, bearer tokens, credentials in URLs and assignments, AWS, GitHub, Slack, Stripe-style and Google keys, cookie headers) become `redacted`.
- **Literal values** (column defaults, enum backing values, console option defaults) are wrapped by the collectors as `Model\Literal` with their owner name. A literal is redacted when its owner looks sensitive (`password`, `token`, `secret`, `cookie`, `session`, `dsn` and similar) or personal (`email`, `phone`, `cpf`, `address` and similar), or when the value itself looks like an e-mail, CPF, CNPJ, phone number, high-entropy token or long hexadecimal secret.
- **Map keys** that contain a secret are replaced by `redacted_key_<hash>`.
- `new RedactionPolicy(LiteralMode::REDACT_ALL)` redacts every literal.
- Extra rules can be added (`extraNamePatterns`, `extraValuePatterns`). They cannot replace the built-in rules.

Redaction is a second line of defence. The first is explicit selection: collectors only read the metadata they are written to read. Container parameter values, factory results, instance values, connection credentials, environment variables, session contents and table rows are never collected at all.

Every string is also cleaned: invalid UTF-8, terminal control characters, bidirectional overrides, zero-width characters and line separators are replaced by U+FFFD.

## Collectors

- **Container** (`Container::inspect()`): IDs, kind (`class`, `factory`, `instance`, `alias`), lifetime, target class, interfaces, alias targets, constructor dependencies by reflection, and parameter names. Factory products, instance values and parameter values are `unavailable`. The container exposes neither providers nor modules: use `ProviderCollector` with the objects you registered.
- **Providers and modules**: provider IDs and declared dependencies, module metadata (ID, version, Core constraint, dependencies). `register()`, `boot()`, `configuration()` and `providers()` are never called.
- **HTTP routes** (`gouveatech/http`): method, path, name, parameters and constraints, handler (controller action, request handler class or callable signature), middleware classes in order, and declared security metadata. `security.evidence` is always `declared_metadata_only`: a declared authentication or authorisation middleware is not proof that access is enforced. The required permission, route groups and the kernel middleware queue are `unavailable`, because the contracts do not expose them. Pass your own middleware classes to `HttpRouteCollector` to have them recognised.
- **Standalone routes** (`gouveatech/router` 1.x): that router does not list its routes, so you pass the `Route` objects with labels. Only the method and middlewares are exposed; the rest is `unavailable`.
- **MVC**: view roots (relative), logical view names found by listing `*.php` file names (no file is opened, symbolic links are not followed, bounded count and depth), layout and not-found view, components, and controllers taken from routes with each action marked `declared: true|false`.
- **Database schema**: tables and views, columns (type, nullability, redacted default, auto-increment, generated), primary keys, foreign keys with rules, indexes, unique and check constraints, and the relationships the foreign keys declare in both directions. See [Database introspection](#database-introspection).
- **PHP classes** (`ClassCollector`, an explicit list): kind (class, interface, trait, enum), modifiers, parent, interfaces, traits, relative file, attributes (names only), public methods, parameters and return types, enum cases with redactable backing values.
- **Console commands**: names, descriptions, arguments and options. Defaults of options marked sensitive are redacted. Command factories are never called.
- **Event listeners**: event types, priorities, kinds and targets (`Class::method`, `{closure}`), from `ListenerRegistry::describe()`.

Anonymous class names never leak their file path (`class@anonymous`, `Psr\Http\Server\MiddlewareInterface@anonymous`). Paths outside the project root given to `PathPolicy` are `redacted`.

### Writing a collector

Implement `Collector\CollectorInterface` (`id()`, `category()`, `collect(CollectionContext $context)`). Return arrays of scalars, markers and `Model\Literal` values for anything that may hold a configured value. Report problems with `$context->report(Diagnostic::warning(...))`. Throw `Exception\InvalidMetadataException` for malformed metadata. Use `$context->reader()` for reflection that respects the class-loading policy. Never execute application code, never read private state, and never return objects.

## Database introspection

~~~php
$collector = new SchemaCollector($readOnlyConnection, ['app', 'billing']);
~~~

- The list of authorised schemas (MySQL databases, PostgreSQL schemas, SQLite attached databases such as `main`) is required and must contain plain identifiers. System schemas (`information_schema`, `mysql`, `performance_schema`, `sys`, `pg_catalog`, `pg_toast`, `pg_*`) are refused.
- An authorised schema that does not exist or is not visible makes the section `partial` with a `schema_not_found` warning.
- A connection inside a transaction is refused (`connection_in_transaction`): on PostgreSQL a failed catalog statement would abort the application's transaction. Use a dedicated connection.
- Queries are fixed constants with bound parameters. CI audits them statically (`SELECT` only, no statement separator, no interpolation) and runs them as an account that cannot read or write any table row.
- **Use a catalog-only account.** On MySQL, `GRANT REFERENCES ON app.* TO 'introspector'@'%'` exposes the structure through `information_schema` without `SELECT`. On PostgreSQL, `GRANT USAGE ON SCHEMA app TO introspector` is enough, because `pg_catalog` is readable by every role. On SQLite, open the file with the read-only open flag.
- Dialect limits are reported as `limitations` with reasons (for example, SQLite does not expose check constraints or foreign-key names through its pragmas).

## Tenants and isolation

`Tenancy\TenantScopeContextProvider` binds each snapshot to the tenant active in `gouveatech/multitenant`'s `TenantScope` (per Fiber) and records the type of the active Core execution scope. `SnapshotAccess::assertReadable()` guards your own hand-over points, and `SnapshotDiffer` refuses cross-tenant comparisons by default. The package keeps no global state and no cache: each `snapshot()` call starts from scratch. `Introspector` and `SchemaCollector` refuse serialization.

## Console commands

~~~php
use GouveaTech\Introspection\Console\CommandsConfiguration;
use GouveaTech\Introspection\Console\IntrospectionCommands;

IntrospectionCommands::register($registry, new CommandsConfiguration(
    introspector: $introspector,
    environment: 'development',
    allowSensitive: false,     // database schemas need this AND --sensitive on the run
    allowInProduction: false,  // refused in "production" unless enabled
));
~~~

| Command | Shows |
|---|---|
| `inspect:container` | container entries and providers |
| `inspect:routes` | routes |
| `inspect:schema --sensitive` | authorised database schemas |
| `inspect:application [--sensitive]` | every collector; sensitive categories only with `--sensitive` |
| `inspect:diff <before.json> <after.json> [--allow-cross-tenant]` | structural comparison of two snapshot files |

All commands accept `--format=markdown|json|context` and, except `inspect:diff`, `--collector=<id>` (repeatable). Exit codes: `0` success, `1` a collector failed, `64` usage error, `65` invalid snapshot file, `69` refused by configuration. The commands only write to the console output. The package provides no HTTP endpoint, and none should be added: diagnostics must not be reachable over the network.

## Proofs

The test suite runs the introspection on a synthetic application whose every constructor, factory, action, middleware, attribute, template, component, provider and module hook, command factory and listener records a probe. After a full snapshot the probe is empty, the container's `inspect()` output and route list are unchanged, and no template file was included. Other tests prove that:

- no planted secret, personal datum or canary row reaches the JSON, Markdown, agent-context or array export;
- a SQLite file opened read-only is byte-for-byte unchanged after introspection, and the connection really refuses writes;
- on MySQL 8.4 and PostgreSQL 17 in CI, the introspection runs as an account that can read neither the rows nor write to the tables, and still reads the whole structure;
- every schema query is a fixed `SELECT`;
- tenants stay isolated across interleaved Fibers, exceptions, successive runs and separate applications.

## Testing

| Kind | What it covers here |
|---|---|
| Unit (`tests/Unit`) | normalization, redaction, limits, reflection, snapshots, exports, diff and reader in isolation |
| Integration (`tests/Integration`) | the collectors against the real published packages, SQLite, the console, tenancy, schema conformance and the examples as processes |
| Database (`tests/Databases`) | real MySQL 8.4 and PostgreSQL 17 servers with a catalog-only account; needs disposable servers |
| End-to-end (`scripts/consumer-check.php`) | the distributed archive installed by Composer, every example run from `vendor/` |

The database suite reads `GT_INTROSPECTION_{MYSQL,PGSQL}_DSN`, `_ADMIN_USER` and `_ADMIN_PASSWORD`, refuses any host other than `127.0.0.1` or `localhost`, and skips without them unless `GT_INTROSPECTION_REQUIRE_{MYSQL,PGSQL}=1` is set (CI sets it, so a missing server fails). Use only disposable servers with synthetic data.

## Documentation

- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md): pipeline, components and the reasoning behind them.
- [docs/THREAT-MODEL.md](docs/THREAT-MODEL.md): trust boundaries, threats, mitigations and consumer responsibilities.
- [docs/ai/README.md](docs/ai/README.md): contracts for AI agents and the future DevTools MCP, with example contexts.
- [SECURITY.md](SECURITY.md): reporting vulnerabilities and operational security.
- [CHANGELOG.md](CHANGELOG.md).

## License

Starting with `v0.2.0`, this package is source-available under the MIT License,
Commons Clause 1.0 and GouveaTech Commercial Integration and Attribution
Addendum 1.0. The terms permit free use, modification and integration in
commercial software and SaaS, while restricting sale of the library itself or
a substantially equivalent derivative. Retain the included copyright,
license and attribution notices. This combined license is not approved by the
Open Source Initiative.

The published `v0.1.0` release remains under the MIT terms distributed with
that release. See [LICENSE](LICENSE) for the complete terms for this version.
