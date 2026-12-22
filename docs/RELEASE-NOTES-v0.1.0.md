# gouveatech/introspection v0.1.0

The first stable release provides explicitly selected, read-only application collectors; central redaction and bounded output; immutable snapshots; structural comparison; and JSON, Markdown, and agent-context exports. Optional adapters use stable GouveaTech packages only when installed. Runtime has no required Composer dependency besides PHP.

Requirements: PHP `>=8.1 <8.6`, Composer 2, and MIT license. The package opens no network connections and does not execute application services, factories, middleware, templates, or attributes.

Install after the owner registers the package on Packagist:

```sh
composer require --dev gouveatech/introspection:^0.1.0
```

Security note: snapshots can describe internal architecture and must be handled like source code. Structural SHA-256 detects accidental changes; it is not a digital signature or proof of authenticity. Redaction is heuristic and consumers must configure rules for their own secret formats.
