# Security Policy

## Supported versions

v0.1.0 is a release candidate under independent audit. Once released, security fixes target the latest published stable release. Pre-release candidate commits are not supported versions.

## Reporting a vulnerability

Do not post exploit details or sensitive information in a public issue. Use GitHub's private vulnerability reporting for this repository when it is available:

https://github.com/gouveatech/introspection/security/advisories/new

If it is unavailable, contact the GouveaTech maintainers through the organization profile and ask for a private channel. Include affected versions, reproduction steps and impact. Do not include real credentials, customer data, snapshots of real applications or credential-bearing DSNs.

## Scope

This library reads the structure of an application and exports it. Its security goal is that introspection changes nothing, reads no business data and exports no secret, and that its output cannot be mistaken for proof of behaviour. It is meant for development, CI and controlled diagnostics. It is not an access-control mechanism and not a vulnerability scanner.

## What the library guarantees

- **Strictly read-only.** No service instantiation, factory, autowiring, constructor, action, middleware, template, attribute instantiation, default-value evaluation or provider and module hook runs during introspection. Database collectors run only fixed, parameterised catalog `SELECT`s on explicitly authorised schemas, never read table rows and never accept SQL from the caller.
- **Central redaction before export.** Every string passes through the redaction policy before a snapshot exists, and again when a snapshot file is read back. Secret values that the collectors never need (container parameters, factory products, instance values, connection credentials, environment variables, session contents, table rows) are not collected in the first place.
- **No leaks through failures.** Exception messages from collectors are never recorded; diagnostics name the exception class only. `Introspector` and `SchemaCollector` refuse serialization, so a connection or a collector cannot end up in a cache or a log by accident.
- **No network.** Nothing in the package opens a connection except the database connection you pass in. There is no HTTP endpoint.
- **Untrusted input stays untrusted.** Names, descriptions and values from application code and catalogs are cleaned of control and bidirectional characters, bounded in size, and marked as untrusted data in the agent context.

## Operational security

- **Use a dedicated, catalog-only database account**, never the application's account:
  - MySQL: `GRANT REFERENCES ON app.* TO 'introspector'@'%';`
  - PostgreSQL: `GRANT USAGE ON SCHEMA app TO introspector;` with no table privileges.
  - SQLite: open the file with the read-only open flag (`Pdo\Sqlite::ATTR_OPEN_FLAGS => Pdo\Sqlite::OPEN_READONLY`, or `PDO::SQLITE_ATTR_OPEN_FLAGS` before PHP 8.4).
- **Authorise only the schemas you mean to describe.** The list is mandatory, and system schemas are refused.
- **Keep the `inspect:*` commands off production** unless you deliberately enable `allowInProduction`. Keep `allowSensitive` off where schema metadata should not be printed.
- **Treat snapshots as internal documents.** They describe your architecture (routes, services, tables) even when every secret is redacted. Store and share them like source code, never publicly, and do not hand a tenant-bound snapshot to another tenant without authorization (`SnapshotAccess`).
- **Never expose introspection over HTTP.** If you build a diagnostics page, put it behind authentication and authorization, and serve it only on internal networks.

## Consumer responsibilities

See [docs/THREAT-MODEL.md](docs/THREAT-MODEL.md) for the full list. In short:

- You choose the collectors, the database account, the authorised schemas and who receives the exports.
- Redaction is heuristic. Add `extraNamePatterns` or `extraValuePatterns` for your domain's secrets, or use `LiteralMode::REDACT_ALL`.
- Declared security metadata (`declared_metadata_only`) is not proof that a route is protected. Test authorization with real requests.
- Custom collectors you write must follow the same rules: no execution, no private state, and `Literal` for configured values.
