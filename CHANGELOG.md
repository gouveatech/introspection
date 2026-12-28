# Changelog

All notable changes to this project are documented here. This project follows [Semantic Versioning](https://semver.org/); before 1.0, a minor version may contain breaking changes, which are listed explicitly.

## 0.2.0 — 2026-12-28

### Changed

- The license is now source-available under MIT + Commons Clause 1.0 + GouveaTech Commercial Integration and Attribution Addendum 1.0. The published `v0.1.0` release remains under its original MIT terms. Runtime code and public APIs are unchanged.

## 0.1.0 — 2026-12-22

First version of the GouveaTech PHP Framework introspection library.

### Added

- **Core pipeline:** `Introspector` runs explicitly selected collectors (`Selection`) and builds immutable `Snapshot`s through collection, normalization, central redaction and limits, in that order. A throwing collector becomes a `failed` section with a safe diagnostic; warnings make a section `partial`.
- **Model:** `Section` (complete, partial, failed), `Diagnostic`, the `Unavailable`, `Redacted` and `Truncated` markers, `Literal`, and `SnapshotContext` (label, tenant, execution scope type).
- **Snapshots:** schema `gouveatech.introspection.snapshot` version 1, deterministic order, and a structural SHA-256 hash that excludes the timestamp, generator and scope.
- **Collectors:**
  - Core container entries;
  - service providers and modules;
  - `gouveatech/http` routes with declared security metadata;
  - `gouveatech/router` 1.x routes;
  - MVC views, layouts, components and controller actions;
  - MySQL, PostgreSQL and SQLite schemas through DataLayer 0.2;
  - PHP classes, interfaces, traits and enums;
  - console commands;
  - event listeners.
- **Reflection:** `ClassMetadataReader` and `CallableDescriber`. They never evaluate default values or attribute arguments and never instantiate attributes. The `ClassLoadingPolicy::LOADED_ONLY` policy never triggers autoloading.
- **Redaction:** `RedactionPolicy` with name, secret and literal rules, `LiteralMode::REDACT_ALL`, and validated extra rules. Map keys are redacted too, and text is cleaned of invalid UTF-8 and control, bidirectional and zero-width characters.
- **Exports:**
  - `JsonExporter`, `ArrayExporter`, `MarkdownExporter` and `AgentContextExporter`;
  - `Limits` for elements, depth, string size and output size, with explicit truncation;
  - versioned JSON Schemas in `resources/schema`.
- **Diff:** `SnapshotDiffer` and `SnapshotDiff`. Keyed lists are compared by ID, and cross-tenant comparison is refused unless authorised.
- **Reader:** `SnapshotReader` reads untrusted JSON snapshots. Input is bounded in size and depth and validated field by field, markers are rebuilt only from their exact shapes, and all data is normalized, redacted and limited again. Truncated exports and documents whose hash does not match are refused.
- **Tenancy:** `TenantScopeContextProvider`, `FixedContextProvider` and `SnapshotAccess`.
- **Console:** `inspect:container`, `inspect:routes`, `inspect:schema`, `inspect:application` and `inspect:diff` on `gouveatech/console`.
  - Output formats: Markdown, JSON or agent context.
  - Sensitive categories need configuration plus `--sensitive`.
  - The commands refuse to run in production unless enabled.
- **Examples:** a synthetic application and six executable examples that also run from `vendor/`. Reproducible agent contexts are in `docs/ai/examples`.
