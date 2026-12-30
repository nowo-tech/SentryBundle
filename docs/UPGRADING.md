# Upgrade Guide

## Table of contents

- [Unreleased](#unreleased)
- [To 1.13.3](#to-1133)
- [To 1.13.2](#to-1132)
- [To 1.13.1](#to-1131)
- [To 1.13.0](#to-1130)
- [To 1.12.0](#to-1120)
- [To 1.11.3](#to-1113)
- [To 1.11.2](#to-1112)
- [To 1.11.1](#to-1111)
- [To 1.11.0](#to-1110)
- [To 1.10.3](#to-1103)
- [To 1.10.2](#to-1102)
- [To 1.10.1](#to-1101)
- [General Upgrade Process](#general-upgrade-process)
- [Upgrade Instructions by Version](#upgrade-instructions-by-version)
  - [Upgrading to 1.10.0](#upgrading-to-1100)
  - [Upgrading to 1.9.7](#upgrading-to-197)
  - [Upgrading to 1.9.6](#upgrading-to-196)
  - [Upgrading to 1.9.5](#upgrading-to-195)
  - [Upgrading to 1.9.4](#upgrading-to-194)
  - [Upgrading to 1.9.3](#upgrading-to-193)
  - [Upgrading to 1.9.2](#upgrading-to-192)
  - [Upgrading to 1.9.1](#upgrading-to-191)
  - [Upgrading to 1.9.0](#upgrading-to-190)
  - [Upgrading to 1.8.0](#upgrading-to-180)
  - [Upgrading to 1.7.0](#upgrading-to-170)
  - [Upgrading to 1.6.2](#upgrading-to-162)
  - [Upgrading to 1.6.1](#upgrading-to-161)
  - [Upgrading to 1.6.0](#upgrading-to-160)
  - [Upgrading to 1.5.0](#upgrading-to-150)
  - [Upgrading to 1.4.1](#upgrading-to-141)
  - [Upgrading to 1.4.0](#upgrading-to-140)
  - [Upgrading to 1.3.3](#upgrading-to-133)
  - [Upgrading to 1.3.2](#upgrading-to-132)
  - [Upgrading to 1.3.1](#upgrading-to-131)
  - [Upgrading to 1.3.0](#upgrading-to-130)
  - [Upgrading to 1.2.2](#upgrading-to-122)
  - [Upgrading to 1.2.1](#upgrading-to-121)
  - [Upgrading to 1.2.0](#upgrading-to-120)
  - [Upgrading to 1.1.1](#upgrading-to-111)
  - [Upgrading to 1.1.0](#upgrading-to-110)
- [Upgrade from Pre-1.0.0 Versions](#upgrade-from-pre-100-versions)
- [Need Help?](#need-help)

## Unreleased

## To 1.13.3

From **1.13.2**:

```bash
composer update nowo-tech/sentry-bundle
```

From **1.13.2**:

```bash
composer update nowo-tech/sentry-bundle
```

Nothing to do if you only use the services that the bundle registers.

If your application defines one of these classes itself (`SentryErrorReporter`, `SentryRequestListener`,
`SubRequestAccessDeniedContextListener`, `DefaultSentryUserContextProvider`) and chooses the hub with a binding, 1.13.2
could ignore it. After the update the service uses the hub you bound: check that its events arrive in the Sentry project you
expect. You can remove a workaround such as an explicit `$sentryHub` argument, but it keeps working.

## To 1.13.2

From **1.13.1**:

```bash
composer update nowo-tech/sentry-bundle
```

**On sentry-symfony 5.x** the events sent do not change and there is nothing to do.

**On sentry-symfony 6.x** update as soon as possible: up to 1.13.1 the bundle reported nothing there, with no error (see
the [changelog](CHANGELOG.md#unreleased)). After the update, clear the cache of every environment and check:

1. Errors that were missing arrive in Sentry again: those reported through `nowo_sentry.error_reporter` and SQL errors
   your code catches. Expect more events than before the update.
2. **Review the events received since you installed sentry-symfony 6.** With earlier versions of this bundle, they can
   contain the identifier of the logged-in user (often an e-mail), the one of an impersonating user and the IP address,
   whatever `set_user_info` and `send_user_identifier` said. Delete the user data that should not be there.
3. **Check what is sent from now on.** This bundle turns `sentry.options.data_collection.user_info` off unless you set it
   yourself, when `set_user_info` is `false`, `send_user_identifier` is `false`, or `data_collection` is not configured.
   - If you want sentry-symfony to collect user info, set `user_info: true`. Your value is always kept; if it contradicts
     one of those two settings, a debug build of the container triggers a notice. A production build shows nothing: check
     the value with `php bin/console debug:config sentry --env=prod`.
   - Behind a proxy, the `X-Forwarded-For` and `X-Real-IP` request headers contain the client's IP address. This bundle
     filters them when it turns `user_info` off and you did not set `data_collection.http_headers`. If you set `user_info`
     or `http_headers` yourself, filter them too: see [SECURITY](SECURITY.md#scrubbing-sensitive-data-before_send).
   - If you configure another key of `data_collection` but not `user_info`, and neither setting is `false`, the SDK
     default applies: user info is collected and `send_user_identifier: null` sends the identifier.
   - The body of a login request, with the submitted user name, is not user info: see
     [SECURITY](SECURITY.md#scrubbing-sensitive-data-before_send).
4. A custom `user_context_provider` that returns a `segment` key still works, but sentry-php 5 has no user segment and
   stores it as user metadata.

If you create one of the bundle's services yourself on 6.x, pass it the `Sentry\SentryBundle\Sentry` service where you
passed the hub.

If the build fails with "NowoSentryBundle would report nothing", SentryBundle is registered but this bundle does not know
its Sentry service: install a sentry-symfony version that `composer.json` allows.

## To 1.13.1

From **1.13.0**:

```bash
composer update nowo-tech/sentry-bundle
```

## To 1.13.0

From **1.12.0**:

```bash
composer update nowo-tech/sentry-bundle
```

Target: 1.13.0. **No configuration change; the Sentry user data sent is unchanged.**

| Deprecated (removed in 2.0) | Replacement |
|---|---|
| `User\SentryUserContextProviderInterface::getUserContext(UserInterface $user): ?array` | `User\UserContextProviderInterface::contextFor(UserRef $user): ?array` |

New port (no deprecation): type-hint `Service\ErrorReporterInterface` instead of the final `SentryErrorReporter`.

Migration of a custom user context provider:

1. Implement `UserContextProviderInterface`. `$user->getUserIdentifier()` → `$user->identifier()`, `$user->getId()`
   → `$user->id` (already normalised to a non-empty string or null), `$user->getRoles()` → `$user->roles`, your own
   user class → `$user->user()` (`instanceof` check).
2. Keep `request_listener.user_context_provider: <service id>`, or alias / decorate `UserContextProviderInterface`
   instead of the deprecated interface. Aliasing **both** interfaces to two different services fails the build: alias
   one service to both, or only the new interface.
3. During the transition a class may implement both interfaces; the listener then calls only `contextFor()`.
4. Never keep the `UserRef` in a property (worker mode).

`symfony/deprecation-contracts` is now a direct requirement (it was already installed through Symfony).

## To 1.12.0

From **1.11.3**: `composer update nowo-tech/sentry-bundle`.

**Behaviour change (privacy): the Sentry user id is no longer the user identifier by default.** Until 1.11 the request
listener sent `getUserIdentifier()` (usually the e-mail) as both `id` and `username` (affected: every release
`>= 0.0.1, < 1.12.0`). From 1.12 it sends only `id`:

- the user's `getId()` when the user class has one (int, string or Stringable, non-empty). If your `getId()` is itself
  personal data (an e-mail, a national id), implement the provider (below);
- else an HMAC-SHA-256 of the identifier. The key is `request_listener.user_id_hash_key` when set, otherwise a key
  derived from `kernel.secret` (`hash_hmac('sha256', 'nowo_sentry.user_id.v1', APP_SECRET)`; the secret itself never
  feeds an outgoing value). **Rotating `APP_SECRET` changes every hashed id**; set
  `user_id_hash_key: '%env(SENTRY_USER_ID_KEY)%'` (a stable, dedicated secret) to pin them. Without any secret, a plain
  SHA-256 is used.

Consequences: issues already in Sentry are attributed to the old ids (e-mails); new events use the new ids, so the
"users affected" count of an issue that spans the upgrade counts each user twice. Search Sentry by the new id instead of
the e-mail.

The listener also clears the scope user before setting the current one (`Scope::setUser()` merges): keys of the
previous request's user, and the `impersonator_username` that sentry-symfony adds, no longer carry over on a worker.
When sentry-symfony itself collects user info, its impersonation metadata is therefore replaced by your provider's data.

To keep the old behaviour, opt in explicitly:

```yaml
nowo_sentry:
  request_listener:
    send_user_identifier: true   # or leave null and let Sentry collect user info:
                                 # data_collection.user_info: true (sentry-php 4.34+) or send_default_pii: true
```

`send_user_identifier: null` follows Sentry's own policy: with sentry-php 4.34+ `data_collection.user_info` wins over the
legacy `send_default_pii`. `send_user_identifier: false` only governs this bundle: when Sentry collects user info,
sentry-symfony's own listeners may still put the identifier on the scope (this bundle overwrites it on the same request).

To send something else (an opaque domain id, no user at all for some roles), implement
`Nowo\SentryBundle\User\SentryUserContextProviderInterface` and set `request_listener.user_context_provider` to its
service id. It must be stateless: under FrankenPHP worker mode the same instance serves every request.
`set_user_info: false` still sends no user at all.

**What 1.12 does not cover.** The e-mail can still reach Sentry through other routes, outside this bundle's user context:

- request bodies: in sentry-php's legacy mode the body of a failing request is sent whatever `send_default_pii` says
  (a login form posts `_username`); set `max_request_body_size: none` or scrub it in `before_send`;
- exception messages (e.g. a unique-constraint violation quoting the e-mail) and the DBAL reporter's `sql` extra when
  the SQL has inline literals;
- `access_denied.uri` / `parent_uri` extras and Sentry's `query_string` (an e-mail or token in the query string);
- sentry-symfony's own `LoginListener` / `RequestListener` when user info collection is on, and breadcrumbs from
  Monolog if you forward security logs.

## To 1.11.3

From **1.11.2**:

```bash
composer update nowo-tech/sentry-bundle
```

## To 1.11.2

From **1.11.1**:

```bash
composer update nowo-tech/sentry-bundle
```

## To 1.11.1

From **1.11.0** — SECURITY.md documents the 1.11.0 security fixes; branch alias updated.

```bash
composer update nowo-tech/sentry-bundle
```

- No breaking changes. No application upgrade steps.

## To 1.11.0

From **1.10.3** — fixes - SQL dedup kept with ignore_pure_access_denied false, segment-bounded uptime paths, no PII in failure logs.

```bash
composer update nowo-tech/sentry-bundle
```

- `uptime_bot_listener.paths` no longer matches sibling paths sharing a prefix (`/health` does not cover `/healthz`); list each health path explicitly.
- `deduplicate_sql_exceptions` now keeps working when `ignore_pure_access_denied: false`.
- Failure logs from `setUser()`/`setContext()` contain only `user_data_keys`/`context_keys`.

## To 1.10.3

From **1.10.2** — dependency refresh and repository maintenance.

```bash
composer update nowo-tech/sentry-bundle
```

- No breaking changes. No application upgrade steps.

## To 1.10.2

From **1.10.1** — dependency updates.

```bash
composer update nowo-tech/sentry-bundle
```

No breaking changes. No application upgrade steps.

## To 1.10.1

From **1.10.0** — REQ-CS-008 Igor FrankenPHP worker audit (igor-php require-dev, igor.json, make igor).

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

- No application upgrade steps for require-dev Igor tooling (REQ-CS-008). Consumers do not pull `igor-php/igor-php` transitively.

This guide provides step-by-step instructions for upgrading the Sentry Bundle between versions.

## General Upgrade Process

1. **Backup your configuration**: Always backup your `config/packages/nowo_sentry.yaml` file before upgrading
2. **Check the changelog**: Review [CHANGELOG.md](CHANGELOG.md) for breaking changes in the target version
3. **Update composer**: Run `composer update nowo-tech/sentry-bundle`
4. **Update configuration**: Apply any configuration changes required for the new version
5. **Clear cache**: Run `php bin/console cache:clear`
6. **Test your application**: Verify that Sentry integration works as expected

## Upgrade Instructions by Version

### Upgrading to 1.10.0

**Release Date**: 2026-09-25

#### What's New

- `sentry/sentry-symfony` **5.10 or newer** is now required (`^5.10 || ^6.0`). 5.10 isolates the Sentry scope per HTTP request in long-running workers (FrankenPHP, RoadRunner), which the bundle relies on for user/session/tag attribution.
- `SentryErrorReporter::captureException()` / `captureMessage()` / `captureError()` now attach their `$context` (and `$message`) only to the captured event, using a temporary scope (`HubInterface::withScope()`). Use `setContext()` if you want extras on every later event of the request.
- `ReportedSqlExceptionRegistry` uses a `WeakMap` so SQL de-duplication stays correct even when FrankenPHP does **not** run `kernel.reset` between requests.

#### Migration Steps

1. If Composer refuses the update, upgrade Sentry first: `composer require sentry/sentry-symfony:^5.10`.
2. Custom `HubInterface` test doubles used with `SentryErrorReporter` must implement `withScope()` by invoking the callback with a `Sentry\State\Scope` and returning its result when context is passed.
3. Clear cache: `php bin/console cache:clear`.

See [`docs/FRANKENPHP-WORKER-AUDIT.md`](FRANKENPHP-WORKER-AUDIT.md) and [CHANGELOG.md](CHANGELOG.md).

### Upgrading to 1.9.7

**Release Date**: 2026-08-20

#### What's New

- **Flex recipe `when@prod`:** `set_user_info: false` and `set_session_id: false`. Review if you previously relied on user context in production Sentry events.

#### Breaking Changes

None for applications that already set these flags explicitly.

#### Migration Steps

1. **Update the bundle**:

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear --env=prod
```

2. Confirm Flex merged `when@prod` into your config (or copy the snippet from [SECURITY.md](SECURITY.md)).

### Upgrading to 1.9.6

**Release Date**: 2026-08-19

#### What's New

- **Maintainer:** `composer.lock` refresh after PHP CS Fixer CI. No application upgrade steps.

#### Breaking Changes

None.

#### Migration Steps

1. **Update the bundle** (if you use Composer):
   ```bash
   composer update nowo-tech/sentry-bundle
   ```

### Upgrading to 1.9.5

**Release Date**: 2026-08-19

#### What's New

- **CI:** `composer audit --locked` after dependency install (REQ-SEC / P3). No application upgrade steps.

#### Breaking Changes

None.

#### Migration Steps

1. **Update the bundle** (if you use Composer):
   ```bash
   composer update nowo-tech/sentry-bundle
   ```

### Upgrading to 1.9.4

**Release Date**: 2026-08-18

#### What's New

- No application upgrade steps. **Demos only:** Hot Reload Bundle `^1.4` (FrankenPHP Mercure/`hot_reload`, `dev`/`test`).

#### Breaking Changes

None for application consumers of `nowo-tech/sentry-bundle`.

#### Migration Steps

1. **Update the bundle** (if you use Composer):
   ```bash
   composer update nowo-tech/sentry-bundle
   ```

### Upgrading to 1.9.3

**Release Date**: 2026-08-03

Patch release: broader unit-test coverage for BeforeSend chains / handlers and README clarification that PHP line coverage is **≥99%** (not a hard 100% gate when Doctrine DBAL is absent). Dependabot bumps for CS Fixer, Rector, and `actions/stale`.

**No** configuration or API changes. Clear cache after upgrade:

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.9.2

**Release Date**: 2026-07-29

Patch release: FrankenPHP banner / demo PHP 8.5, Make targets, Packagist keywords, `NowoSentryBundle` marked `final`, and a fix so the deprecated `ignore_access_denied_listener` option no longer warns on every boot unless still present in config.

**Recommended:** remove any remaining `ignore_access_denied_listener` block and use:

```yaml
nowo_sentry:
    before_send_handler:
        enabled: true
        ignore_pure_access_denied: true
```

**Do not** extend `NowoSentryBundle` (class is `final`). Clear cache after upgrade:

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.9.1

**Release Date**: 2026-07-17

Patch release: fixes DBAL SQL exception reporting so events reach Sentry when `dbal_exception_reporter.deduplicate` is enabled (default).

**No** configuration changes required. Clear cache after upgrade:

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.9.0

**Release Date**: 2026-07-16

**New feature (non-breaking):** oversized transaction trimming is **enabled by default**.

1. No config change required for apps that already use `nowo_sentry` defaults.
2. Optional tuning in `config/packages/nowo_sentry.yaml`:

```yaml
nowo_sentry:
    before_send_transaction_handler:
        enabled: true
        register_automatically: true
        max_spans: 400
        max_breadcrumbs: 50
        max_string_length: 2048
        max_array_keys: 50
        max_array_depth: 3
```

3. If the app already defines `sentry.options.before_send_transaction`, the bundle handler runs first and then chains to yours (same pattern as `before_send_handler`).
4. To opt out:

```yaml
nowo_sentry:
    before_send_transaction_handler:
        enabled: false
```

5. Clear cache after upgrade: `php bin/console cache:clear`

Also recommended alongside this feature (in `sentry.yaml`, not this bundle): lower `traces_sample_rate` on heavy pages, avoid `max_request_body_size: always`, and consider disabling Twig tracing in production.

See [CONFIGURATION.md](CONFIGURATION.md#before-send-transaction-handler-configuration) and [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.8.0

**Release Date**: 2026-07-16

**Breaking platform requirements:**

1. **PHP >= 8.2** is required (PHP 8.1 is no longer supported).
2. **Symfony ^7.0 || ^8.0** is required (Symfony 6.x is no longer supported).

If you must stay on PHP 8.1 or Symfony 6, keep using `nowo-tech/sentry-bundle:^1.7`.

CI also installs `doctrine/doctrine-bundle` `^3.1` on the Symfony 8 matrix (dev/CI only; no change to the public bundle API).

```bash
# Ensure platform first, then update
php -v   # >= 8.2
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.7.0

**Release Date**: 2026-07-16

**Breaking / behavior changes:**

1. **`NowoSentryBundle::getParent()` removed** — register `Sentry\SentryBundle\SentryBundle` explicitly in `config/bundles.php` (Flex recipe now does this).
2. **No more config file auto-creation on boot** — if you relied on first-boot YAML generation without Flex, copy `config/packages/nowo_sentry.yaml` from the recipe or use built-in defaults.
3. **Uptime defaults** — without explicit config, only `SentryUptimeBot/1.0` on `/health` is handled. Re-add previous agents/paths in YAML if needed (`/`, `/login`, `Uptime-Kuma`, etc.).
4. **`error_reporter.enabled: false`** — removes public alias `nowo_sentry.error_reporter` (and the service if DBAL reporting is also off). Does **not** disable `dbal_exception_reporter`; toggle that node separately.
5. **`ignore_access_denied_listener` is deprecated** — migrate to `before_send_handler.ignore_pure_access_denied`. Remove any `priority` key under `ignore_access_denied_listener` (no longer accepted).
6. **Custom `sentry.options.before_send`** — the bundle now chains automatically (bundle filter first, then your callback). Set `before_send_handler.register_automatically: false` to opt out.
7. **Removed parameters** `nowo_sentry.*.priority` — read `priority` from the corresponding config array parameter instead.

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.6.2

**Release Date**: 2026-07-16

Patch release: git hygiene tooling (REQ-GIT-001), Code of Conduct, CI documentation, and additional unit tests. **No** configuration or public API changes for consumers of the bundle.

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.6.1

**Release Date**: 2026-07-14

Patch release: demo lockfile and generated config sync only. **No** configuration or public API changes for consumers of the bundle.

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.6.0

**Release Date**: 2026-07-14

Adds optional Doctrine DBAL SQL exception reporting so schema/query errors reach Sentry even when caught in application code.

1. Update the bundle and clear cache:

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

2. Ensure Doctrine is installed if you want SQL reporting (optional):

```bash
composer require doctrine/doctrine-bundle doctrine/dbal
```

3. Merge configuration (enabled by default; no Doctrine = middleware not registered):

```yaml
nowo_sentry:
    dbal_exception_reporter:
        enabled: true
        connections: []       # empty = all DBAL connections
        sql_states: []        # empty = all SQL exceptions; e.g. ['42S22'] for column not found only
        priority: 20
        max_sql_length: 2000
        deduplicate: true     # drop duplicate SDK events already reported by the middleware
```

4. **Behaviour:** failed `query` / `exec` / prepared `execute` report to Sentry with SQL, connection name, and SQLSTATE, then rethrow. Uncaught SQL errors are deduplicated via `before_send_handler` (the registry is marked only after a successful capture so the middleware event itself is not dropped).

5. **FrankenPHP / worker mode:** registry keeps a `kernel.reset` tag; since **1.10.0** it also uses a `WeakMap` so it stays correct when reset does not run.

6. **Disable** if not needed: `dbal_exception_reporter: { enabled: false }`.

See demo routes `/sentry/sql-caught` and `/sentry/sql-uncaught` in [`demo/README.md`](../demo/README.md).

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.5.0

**Release Date**: 2026-07-14

Fixes sub-request access denied being silently dropped from Sentry when it breaks the parent page (e.g. Twig `render(controller(...))` without a permission guard).

1. Update the bundle and clear cache:

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

2. Merge configuration (use the new option; do not keep `ignore_access_denied_listener`):

```yaml
nowo_sentry:
    before_send_handler:
        enabled: true
        ignore_pure_access_denied: true
        register_automatically: true

    sub_request_access_denied_listener:
        enabled: true
        priority: 256
```

**Behaviour:** pure 403 (main or sub) is ignored; parent-page failures that wrap a sub-request 403 are reported to Sentry.

3. If your app already defines `sentry.options.before_send`, chain `nowo_sentry.before_send_handler` with yours or set `before_send_handler.register_automatically: false`.

4. Remove custom workarounds added only to fix the old global `before_send` null callback bug.

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.4.1

**Release Date**: 2026-07-13

Patch release: dependency lockfile refresh, demo lockfile and generated config sync, and `.gitignore` tweak for Cursor sandbox. **No** configuration or public API changes for consumers of the bundle.

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.4.0

**Release Date**: 2026-07-09

#### Default change: session ID no longer sent to Sentry

Release **1.4.0** sets `request_listener.set_session_id` to **`false`** by default (was `true`). This reduces PII in error reports for new installs and for apps that rely on bundle defaults without an explicit `nowo_sentry.yaml` entry.

- **If you need session correlation in Sentry**, add or keep:

  ```yaml
  nowo_sentry:
      request_listener:
          set_session_id: true
  ```

- **If you already set `set_session_id` explicitly** in config: no change required.

No other configuration or public API changes. See [`docs/SECURITY.md`](SECURITY.md) for scrubbing guidance.

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.3.3

**Release Date**: 2026-06-30

Patch release: CI matrix and demo apps aligned with Symfony 7.4 and 8.1, dependency lockfile refresh, CodeRabbit tooling, spec-driven development docs, and Makefile `update-deps` targets for maintainers. **No** configuration or public API changes for consumers of the bundle.

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.3.2

**Release Date**: 2026-04-15

Patch release: demo lockfile refresh, generated `reference.php` sync, and code-style-only edits in `SentryErrorReporter`. **No** configuration or API changes for consumers of the bundle.

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.3.1

**Release Date**: 2026-04-14

Patch release: CI matrix correction, PHP 8.1 compatibility fix in `IgnoreAccessDeniedSentryListener`, dependency lockfile updates, and optional demo Docker DNS tweaks. **No changes** to bundle configuration shape or public API.

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

See [CHANGELOG.md](CHANGELOG.md) for details.

### Upgrading to 1.3.0

**Release Date**: 2026-03-30

#### PHP 8.1 supported again

Versions **1.2.0**–**1.2.2** required **PHP 8.2+**. Release **1.3.0** restores **PHP 8.1** as the minimum (see `composer.json` and [CHANGELOG.md](CHANGELOG.md)). There are no breaking changes to the bundle’s public API or configuration shape.

- **If you already run PHP 8.2+** (including on 1.2.x): upgrade as usual; no application code changes required.
- **If you remained on 1.1.x because you need PHP 8.1**: you can upgrade directly to **1.3.0** (the 1.2.x line required PHP 8.2).

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

Implementation detail (no action needed in apps): event listeners and `SentryErrorReporter` use `final class` with `private readonly` promoted properties instead of PHP 8.2 `readonly class` keywords; runtime behavior is unchanged.

### Upgrading to 1.2.2

**Release Date**: 2025-03-04

No configuration or code changes required. This is a patch release with demo and documentation updates (FrankenPHP-based demos, Twig Inspector in demos, doc renames and new guides). Upgrade as usual:

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

### Upgrading to 1.2.1

**Release Date**: 2026-03-13

No configuration or code changes required. This is a patch release with test reorganisation (Unit/Integration structure) and new integration tests. Upgrade as usual:

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

### Upgrading to 1.2.0

**Release Date**: 2025-03-06

#### Breaking change: PHP 8.2 minimum

- **Minimum PHP version is now 8.2.** If your project runs on PHP 8.1, upgrade PHP to 8.2 or higher before upgrading this bundle.
- No configuration or code changes are required if you are already on PHP 8.2+.

#### Upgrade steps

1. **Ensure PHP >= 8.2** (e.g. `php -v`).
2. Update the bundle and clear cache:

   ```bash
   composer update nowo-tech/sentry-bundle
   php bin/console cache:clear
   ```

#### Rollback

If you must stay on PHP 8.1, keep using `nowo-tech/sentry-bundle:^1.1.1`.

### Upgrading to 1.1.1

**Release Date**: 2025-03-06

No configuration or code changes required. This is a patch release with test and tooling improvements (PHPUnit bootstrap, PHPStan stub, 100% coverage). Upgrade as usual:

```bash
composer update nowo-tech/sentry-bundle
php bin/console cache:clear
```

### Upgrading to 1.1.0

**Release Date**: 2025-03-04

#### What's New

- **SentryErrorReporter Service**: New service for safely reporting errors to Sentry
  - Safe error reporting that never throws exceptions
  - Support for exceptions, messages, breadcrumbs, and context data
  - Automatic error logging if Sentry fails
  - Available via dependency injection in all controllers and services

- **Code Quality Improvements**:
  - Added PHP CS Fixer configuration (`.php-cs-fixer.dist.php`)
  - Added branching strategy documentation (`docs/BRANCHING.md`)

- **Symfony Flex Recipe**:
  - Added Flex recipe for automatic bundle registration and configuration
  - Automatically registers bundle in `config/bundles.php` when installing from Packagist
  - Creates default configuration file `config/packages/nowo_sentry.yaml` automatically
  - Recipe is ready to publish to `symfony/recipes-contrib`

#### Breaking Changes

None. This is a backward-compatible feature release.

#### Configuration Changes

**New Optional Configuration**:

The bundle now includes an `error_reporter` configuration section:

```yaml
nowo_sentry:
    # ... existing configuration ...
    error_reporter:
        enabled: true  # Enable/disable the error reporter service (default: true)
```

**Default Behavior**:
- The `error_reporter` service is enabled by default
- No configuration changes are required if you want to use the default settings
- The service is automatically available via dependency injection

#### Migration Steps

1. **Update Composer**:
   ```bash
   composer update nowo-tech/sentry-bundle
   ```

2. **Clear Cache**:
   ```bash
   php bin/console cache:clear
   ```

3. **Optional: Update Configuration**:
   If you want to explicitly configure the error reporter, add to `config/packages/nowo_sentry.yaml`:
   ```yaml
   nowo_sentry:
       error_reporter:
           enabled: true
   ```

4. **Start Using the Service** (Optional):
   The service is now available in your controllers and services:
   ```php
   use Nowo\SentryBundle\Service\SentryErrorReporter;
   
   class MyController extends AbstractController
   {
       public function myAction(SentryErrorReporter $errorReporter): Response
       {
           // Safely capture errors
           $errorReporter->captureException($exception, ['context' => 'data']);
           return new Response('OK');
       }
   }
   ```

#### What Changed Under the Hood

- New service `Nowo\SentryBundle\Service\SentryErrorReporter` registered in the container
- Service is public and available via dependency injection
- Configuration parameter `nowo_sentry.error_reporter` added
- No changes to existing event listeners or their behavior

#### Testing After Upgrade

1. **Verify Service is Available**:
   ```bash
   php bin/console debug:container SentryErrorReporter
   ```

2. **Test Error Reporting**:
   Create a test controller to verify the service works:
   ```php
   $errorReporter->captureMessage('Test message', 'info');
   ```

3. **Check Sentry Dashboard**:
   Verify that errors are being captured correctly in your Sentry dashboard

#### Rollback Instructions

If you need to rollback:

1. **Disable the Service** (if causing issues):
   ```yaml
   nowo_sentry:
       error_reporter:
           enabled: false
   ```

2. **Or Downgrade**:
   ```bash
   composer require nowo-tech/sentry-bundle:^1.0.0
   php bin/console cache:clear
   ```

#### Troubleshooting

**Service Not Found**:
- Clear cache: `php bin/console cache:clear`
- Verify bundle is registered: `php bin/console debug:container --bundles`

**Errors Not Appearing in Sentry**:
- Check Sentry DSN configuration in `config/packages/sentry.yaml`
- Verify `error_reporter.enabled` is `true`
- Check application logs for Sentry errors

**Service Throws Exceptions**:
- This should never happen - the service is designed to never throw
- If it does, please report as a bug
- Check that you're using the latest version

## Upgrade from Pre-1.0.0 Versions

If you're upgrading from a version before 1.0.0:

1. Follow the general upgrade process above
2. Review the [CHANGELOG.md](CHANGELOG.md) for all changes since your version
3. Check for any deprecated features or configuration options
4. Update your code to use the new service if needed

## Need Help?

If you encounter issues during upgrade:

1. Check the [CHANGELOG.md](CHANGELOG.md) for known issues
2. Review the [CONFIGURATION.md](CONFIGURATION.md) for configuration options
3. Open an issue on GitHub: https://github.com/nowo-tech/SentryBundle/issues
4. Contact maintainers at hectorfranco@nowo.tech

