# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## Table of contents

- [[Unreleased]](#unreleased)
- [[1.13.3] - 2026-12-30](#1133---2026-12-30)
- [[1.13.2] - 2026-12-21](#1132---2026-12-21)
- [[1.13.1] - 2026-12-13](#1131---2026-12-13)
- [[1.13.0] - 2026-11-12](#1130---2026-11-12)
- [[1.12.0] - 2026-11-10](#1120---2026-11-10)
- [[1.11.3] - 2026-10-28](#1113---2026-10-28)
- [[1.11.2] - 2026-10-22](#1112---2026-10-22)
- [[1.11.1] - 2026-10-13](#1111---2026-10-13)
- [[1.11.0] - 2026-10-13](#1110---2026-10-13)
- [[1.10.3] - 2026-10-13](#1103---2026-10-13)
- [[1.10.2] - 2026-10-09](#1102---2026-10-09)
- [[1.10.1] - 2026-09-27](#1101---2026-09-27)
- [[1.10.0] - 2026-09-25](#1100---2026-09-25)
- [[1.9.8] - 2026-08-24](#198---2026-08-24)
- [[1.9.7] - 2026-08-20](#197---2026-08-20)
- [[1.9.6] - 2026-08-19](#196---2026-08-19)
- [[1.9.5] - 2026-08-19](#195---2026-08-19)
- [[1.9.4] - 2026-08-18](#194---2026-08-18)
- [[1.9.3] - 2026-08-03](#193---2026-08-03)
- [[1.9.2] - 2026-07-29](#192---2026-07-29)
- [[1.9.1] - 2026-07-17](#191---2026-07-17)
- [[1.9.0] - 2026-07-16](#190---2026-07-16)
- [[1.8.0] - 2026-07-16](#180---2026-07-16)
- [[1.7.0] - 2026-07-16](#170---2026-07-16)
- [[1.6.2] - 2026-07-16](#162---2026-07-16)
- [[1.6.1] - 2026-07-14](#161---2026-07-14)
- [[1.6.0] - 2026-07-14](#160---2026-07-14)
- [[1.5.0] - 2026-07-14](#150---2026-07-14)
- [[1.4.1] - 2026-07-13](#141---2026-07-13)
- [[1.4.0] - 2026-07-09](#140---2026-07-09)
- [[1.3.3] - 2026-06-30](#133---2026-06-30)
- [[1.3.2] - 2026-04-15](#132---2026-04-15)
- [[1.3.1] - 2026-04-14](#131---2026-04-14)
- [[1.3.0] - 2026-03-30](#130---2026-03-30)
- [[1.2.2] - 2025-03-04](#122---2025-03-04)
- [[1.2.1] - 2026-03-13](#121---2026-03-13)
- [[1.2.0] - 2025-03-06](#120---2025-03-06)
- [[1.1.1] - 2025-03-06](#111---2025-03-06)
- [[1.1.0] - 2025-03-04](#110---2025-03-04)
- [[1.0.0] - Initial Release](#100---initial-release)

## [Unreleased]

## [1.13.3] - 2026-12-30

### Fixed

- **Definitions of the bundle's classes in the host application keep their own hub again** (regression of 1.13.2, on
  sentry-symfony 5.x and 6.x). Affected: your own definitions of `SentryErrorReporter`, `SentryRequestListener`,
  `SubRequestAccessDeniedContextListener` and `DefaultSentryUserContextProvider` that choose the hub with a binding in a
  child definition, with a binding in `_instanceof`, or with `_defaults: bind` when an `_instanceof` rule also matches.
  The container build failed with "A binding is configured for an argument …", or, when another service used the same
  binding, the default hub was used without an error. The bundle's own services are not affected.
- In such definitions, these forms work again too: an argument with the type as its key, an empty argument (`''`), a
  definition inside another one, and a child definition that is autowired only through its parent.
  See [UPGRADING](UPGRADING.md#to-1133).

[1.13.3]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.13.3

## [1.13.2] - 2026-12-21

sentry-symfony 6 is really supported. Before, the bundle could be installed with it but reported nothing. See
[UPGRADING](UPGRADING.md#to-1132).

### Fixed

- **sentry-symfony 6.x: the bundle silently reported nothing** (affected: every version that allows `^6.0`, up to
  1.13.1, once sentry-symfony 6.0.0 is installed; 5.10 to 5.18 are not affected). sentry-symfony 6 removes
  `Sentry\State\HubInterface`; the bundle's optional reference to it became `null` without an error, so
  `SentryErrorReporter` returned `false` and sent nothing (caught SQL errors included), and the request listener and the
  sub-request access denied listener set no tags, user or context. The services now use the Sentry service that is
  registered: the hub on 5.x, `Sentry\SentryBundle\Sentry` on 6.x (`SentryServicePass`, `Internal\SentryGateway`).
- **sentry-symfony 6.x: events contained user data that the bundle's settings exclude.** sentry-symfony 6 collects user
  info by default, so its own listeners send the identifier of the logged-in user (often an e-mail), the one of an
  impersonating user and the IP address, also with the bundle's defaults, `send_user_identifier: false` or
  `set_user_info: false`. The bundle now sets `sentry.options.data_collection.user_info: false` when the container is
  built, if the host did not set `user_info` and one of these holds: `set_user_info` is false, `send_user_identifier` is
  false, or `data_collection` is not configured (`SentryUserInfoPass`). A value set by the host is kept. When it does so
  and the host did not set `data_collection.http_headers`, it also filters the `X-Forwarded-For` and `X-Real-IP` request
  headers, which 5.x filters by default and 6.x does not; the SDK's own list of sensitive names still applies. Hosts
  already on sentry-symfony 6: see [UPGRADING](UPGRADING.md#to-1132) to review the events received since then.

### Changed

- With sentry-symfony 6, `request_listener.send_user_identifier: null` follows `sentry.options.data_collection.user_info`
  only when the host configures `data_collection`. The new SDK default does not make the bundle send the identifier,
  unless you configure `data_collection` without `user_info`.
- The constructors of `SentryErrorReporter`, `SentryRequestListener`, `SubRequestAccessDeniedContextListener` and
  `DefaultSentryUserContextProvider` accept the hub or the `Sentry` service. Same parameter names and positions. Host
  definitions of these classes keep working when they are autowired, bound by name or by type, built by a factory, or
  declare the class as a container parameter.
- If SentryBundle is registered but its Sentry service is not one this bundle knows, the container build fails instead of
  silently reporting nothing. If SentryBundle is not registered, the container build log of a debug build says so.
- With sentry-symfony 6, an explicit `data_collection.user_info: true` together with `set_user_info: false` or
  `send_user_identifier: false` triggers a notice in debug builds (container build log and deprecation log); a production
  build shows nothing.
- Dependency updates (2026-12) and the code/test fixes the new tool versions require; no runtime change.
- Demo lock: `twig/twig` 3.32.1 (security release).

### Documentation

- SECURITY: what `user_info` does not cover (the submitted login form) and a corrected `before_send` example (the request
  of an event is an array).

### CI

- New `Sentry SDK` cells run the suite on sentry-symfony 5.10.0, `^5.18` and `^6.0`, in light mode too.

[1.13.2]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.13.2

## [1.13.1] - 2026-12-13

### Changed

- PHP 8.6 and Symfony 8.2 support in CI (both stable, no allowed failures): `composer.json` allows PHP below 8.7 (was below 8.6) and a forward-compatibility workflow runs the suite on PHP 8.6 and on Symfony 8.2.
- Demo: runs in UiKit's demo platform shell (`nowo-tech/ui-kit-bundle` ^2.60); the demo's own header is gone and the pages use the shell page headers and section cards. Demo only, no bundle change.

### Demo

- The demo is built on UiKit (REQ-DEMO-014): `templates/base.html.twig` is UiKit's admin layout with its default theme and masthead instead of the Bootstrap CDN navbar, the pages use UiKit cards, badges, flashes and buttons, and no Bootstrap CSS/JS is loaded from a CDN. The demo requires `nowo-tech/ui-kit-bundle` `^2.53`. No bundle runtime change.

### Documentation

- README: PHP coverage figure is 99.78% (909/911, CI) and names the two uncovered lines (REQ-TEST-007); the private-recipes example in the Flex recipe README uses a `<your-org>` placeholder instead of a non-existent `nowo-tech/recipes` repository (REQ-DOCS-014).
- Spec Kit baseline: `code-inventory.md` maps all 31 `src/` files again (the 1.12–1.13 user context ports, `UserRef`, `HiddenValues` and `ErrorReporterInterface` were missing) and `spec.md` gains `FR-USER-001` (REQ-SPECKIT-001/003).
- Demo: Symfony 8.2.

[1.13.1]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.13.1

## [1.13.0] - 2026-11-12

REQ-ARCH-001 (rules 1 and 3): a reporter port and a framework-free user context port. The Sentry user data sent is
unchanged (equivalence matrix against the 1.12.0 provider). See [UPGRADING](UPGRADING.md#unreleased).

### Added

- `Service\ErrorReporterInterface` (rule 1): the port of `SentryErrorReporter` (`captureException`, `captureMessage`,
  `captureError`, `addBreadcrumb`, `setUser`, `setContext`); autowirable alias to the reporter, removed with it when
  `error_reporter.enabled: false`.
- `User\UserContextProviderInterface::contextFor(UserRef $user): ?array` (rule 3): the user context provider without
  Symfony's `UserInterface`. `UserRef` carries the stable id (`getId()`, same rule as the default provider) and the role
  names; the identifier (`identifier()`, often an e-mail) and the user object (`user()`) are kept in an internal
  `WeakMap`, never shown by a dump, `var_export()`, `(array)`, `json_encode()` or `serialize()`.
- `DefaultSentryUserContextProvider` implements both ports with the same answer. When `getId()` returns a
  Stringable whose `__toString()` throws, it sends the identifier when the identifier is sent and no user otherwise,
  as 1.12 did (where the exception reached the listener), never a hashed id; the deprecated port now returns `null`
  instead of throwing in that case.
- `UserContextProvidersPass`: the request listener uses the provider the host chose: `request_listener.user_context_provider`,
  else the interface alias the host changed (new or deprecated; both changed to different services fails the build);
  a provider on neither port fails the build. Each alias is kept only when its service implements it, so
  `lint:container` passes for new-only, deprecated-only, dual, configured and new-port decorator setups (kernel test).
- Tests: provider equivalence matrix (5 hubs × 3 opt-in values × 3 keys × 5 parameter bags × 13 users = 2,925
  cases, 1.12.0 vs deprecated port vs new port), listener equivalence across ports, a DDD-host kernel test on the new
  ports only (2,000 alternating requests in one kernel).

### Deprecated

- `User\SentryUserContextProviderInterface` (use `UserContextProviderInterface`), removed in 2.0. A provider
  implementing only it triggers a build-time deprecation and keeps working as in 1.12; a service implementing both is
  called through the new interface.

[1.13.0]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.13.0

## [1.12.0] - 2026-11-10

Privacy: the Sentry user id defaults to getId() or an HMAC of the identifier; the e-mail is sent only when you opt in; no user data carries over between requests. See [UPGRADING](https://github.com/nowo-tech/SentryBundle/blob/v1.12.0/docs/UPGRADING.md#to-1120).

### Security

- **The request listener no longer sends `getUserIdentifier()` (often an e-mail) as the Sentry user by default.** Since
  0.0.1 (affected `>= 0.0.1, < 1.12.0`) it set `id` and `username` to the identifier for every logged-in user. The new
  default (`DefaultSentryUserContextProvider`) sends only `id`: the user's `getId()` when it has one, otherwise an
  HMAC-SHA-256 of the identifier keyed with `request_listener.user_id_hash_key`, or by default with a key derived from
  `kernel.secret` (`hash_hmac('sha256', 'nowo_sentry.user_id.v1', secret)`, domain-separated; rotating `APP_SECRET`
  changes these ids). The identifier is sent only when the host opts in with `request_listener.send_user_identifier:
  true`, or leaves it `null` and the Sentry client collects user info (`data_collection.user_info: true` on sentry-php
  4.34+, which wins over `send_default_pii`; else `send_default_pii: true`).
- **No user data carries over between requests on a worker.** `Scope::setUser()` merges into the existing user, so the
  listener now clears the user before setting the current one: custom keys of the previous user and sentry-symfony's
  `impersonator_username` no longer reach the next user's events (FrankenPHP worker mode without kernel reset).

### Added

- `User\SentryUserContextProviderInterface` (port) and `request_listener.user_context_provider` (service id): build the
  Sentry user data yourself, e.g. an opaque domain id from a DDD host. Returning `null` clears the user; a provider that
  throws is treated as `null`.
- `request_listener.send_user_identifier` (`null` = follow `send_default_pii`) and `request_listener.user_id_hash_key`.
- Worker tests: one kernel serves user A, user B and an anonymous request 3,000 times (the scope user is always the
  current one, memory stays flat), and user A with custom keys / impersonation metadata followed by user B 500 times
  (nothing of A reaches B).
- `request_listener.user_id_hash_key` must be a string or null (validated).

[1.12.0]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.12.0

## [1.11.3] - 2026-10-28

Sentry: anonymous requests on a worker no longer inherit the previous user on the scope. See [UPGRADING](UPGRADING.md#to-1113).

### Fixed

- **Worker mode: no stale user on the Sentry scope.** `SentryRequestListener` set the user (and the optional
  `session_id` extra) on the hub scope, which outlives the request under FrankenPHP / RoadRunner workers, and never
  cleared them: errors of a later anonymous request on the same worker were attributed to the previous user. With
  `set_user_info` the user is now removed when the request has none, and with `set_session_id` the extra is reset when
  no session is started.

[1.11.3]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.11.3

## [1.11.2] - 2026-10-22

Dependency refresh, MySQL demo database, CI static analysis and 99% coverage gate, open-PR release gate, security guide. See [UPGRADING](UPGRADING.md#to-1112).

### Changed

- Demo: the DBAL exception reporter demo now runs against a MySQL 8.4 `db` service (no host port, `DATABASE_URL` in `.env.example`) instead of a SQLite file; the image installs `pdo_mysql`; the DNS override is commented (REQ-DEMO-011, REQ-DEMO-006, REQ-DEMO-009).
- CI: static-analysis job (PHPStan, Rector dry run, Igor) and a 99% coverage gate in the coverage job; `make coverage-check` gate raised from 95% to 99%; `release-check` starts with `ensure-up` and runs the new `check-open-prs` (REQ-CS-006, REQ-TEST-003, REQ-MAKE-002).
- `docs/SECURITY.md` adds attack surface, threat model and dependency policy (REQ-SEC-001); last docblock `@dataProvider` converted to `#[DataProvider]` (REQ-TEST-010); the co-author check accepts git worktrees.

### Changed

- Dependencies refreshed (Composer and pnpm/npm lock files of the bundle and its demos, campaign 2026-10-19).
- `.php-cs-fixer.dist.php`: `new ParallelConfig(2)` (REQ-CS-001).
- Documentation: wave-1 REQ compliance — README badges (Symfony 7.0 | 7.4 | 8.0 | 8.1+, GitHub stars, Coverage), section order (Version information after Requirements) and documentation list order, CONTRIBUTING Cursor Agent settings and post-release-commit trailer check, demo `.env.example` comments, doc TOCs, Spec Kit inventory refresh (23/23, FR-SENTRY-004/005).

[1.11.2]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.11.2

## [1.11.1] - 2026-10-13

### Changed

- `composer.json` branch alias `dev-main` moved from `1.10.x-dev` to `1.11.x-dev`.
- `docs/SECURITY.md`: new sections on the uptime bot listener (spoofable User-Agent, segment-bounded path matching since 1.11.0) and on the keys-only failure logs of `SentryErrorReporter`.

[1.11.1]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.11.1

## [1.11.0] - 2026-10-13

### Security

- `uptime_bot_listener.paths`: a configured path now matches only itself and its sub-paths on a `/` segment boundary (`/health` covers `/health/db`), no longer sibling paths sharing the prefix (`/healthz-admin`, `/health-admin`), which previously short-circuited to `200 OK` for any bot-like User-Agent.
- `SentryErrorReporter::setUser()` / `setContext()`: when Sentry fails, the error log now records only the keys (`user_data_keys`, `context_keys`) instead of the full user data / context values, so PII and secrets no longer leak into application logs.

### Fixed

- `BeforeSendHandler`: setting `ignore_pure_access_denied: false` no longer disables `deduplicate_sql_exceptions`; the flag now only gates the access-denied filter.

[1.11.0]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.11.0

## [1.10.3] - 2026-10-13

### Changed

- Development: `composer.json` pins `config.platform.php` to 8.2.0 so the committed lock stays installable on the minimum PHP; CI overrides the platform per matrix cell.

[1.10.3]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.10.3

## [1.10.2] - 2026-10-09

### Dependencies

- Runtime lock: `sentry/sentry` 4.34.0, `sentry/sentry-symfony` 5.14.0 (adds the `sentry.options.data_collection` node upstream), Symfony 7.4 patch releases, `doctrine/dbal` 4.5.0.
- Dev tooling: `igor-php/igor-php` ^0.10 (Dependabot #29), `phpstan/phpstan` 2.3.1, `phpstan/phpstan-phpunit` 2.1.1, `rector/rector` 2.7.0, `nowo-tech/phpstan-frankenphp` v1.2.3.
- Demo (Symfony 8): Sentry SDK 4.34 / sentry-symfony 5.14, `doctrine/dbal` 4.5.0, `twig/twig` v3.30.0, `twig/extra-bundle` v3.29.0, `nowo-tech/hot-reload-bundle` v1.5.5, `nowo-tech/twig-inspector-bundle` v1.1.7.

[1.10.2]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.10.2

## [1.10.1] - 2026-09-27

### Added

- **REQ-CS-008:** `igor-php/igor-php` (require-dev only), root `igor.json`, Composer/`Makefile` `igor` target, and `release-check` wiring for FrankenPHP worker-state audit.

### Changed

- **Worker safety (Igor):** justified `// @igor-ignore` annotations and/or `ResetInterface` / request-scoped fixes so `make igor` passes on package `src/`.

[1.10.1]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.10.1

## [1.10.0] - 2026-09-25

### Changed

- **Requirements:** `sentry/sentry-symfony` constraint raised to `^5.10 || ^6.0` (5.10 isolates the Sentry scope per request in long-running workers such as FrankenPHP).
- **`SentryErrorReporter`:** per-call `$context` / `$message` of `captureException()`, `captureMessage()` and `captureError()` are applied in a temporary scope (`withScope()`), so they no longer stick to later events.

### Fixed

- **`ReportedSqlExceptionRegistry`:** stores reported exceptions in a `WeakMap` instead of `spl_object_id()` integers. Entries disappear with the exception, so the registry cannot grow nor drop an unrelated SQL error whose object id was recycled when `kernel.reset` does not run (FrankenPHP worker without reset). See [`docs/FRANKENPHP-WORKER-AUDIT.md`](FRANKENPHP-WORKER-AUDIT.md).

### Notes

- Bundle is viable under FrankenPHP worker mode **without** `kernel.reset` / services resetter (scenario B). Keep `nowo_sentry.request_listener.priority` below `512` (default `0`).

## [1.9.8] - 2026-08-24

### Changed

- **Docs:** PHP-FIG PSR evaluation (REQ-CS-007).
- **Style:** PHP CS Fixer alignment.

### Notes

- **No API or configuration changes** for integrators unless noted above.

[1.10.0]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.10.0
[1.9.8]: https://github.com/nowo-tech/SentryBundle/releases/tag/v1.9.8

## [1.9.7] - 2026-08-20

### Security

- **Flex recipe `when@prod`:** force `request_listener.set_user_info: false` and keep `set_session_id: false` (PII). Prefer **`^1.9.7`**. REQ-SEC-004 re-audit **Pass (good)**.

## [1.9.6] - 2026-08-19

### Changed

- **Maintainer:** refresh `composer.lock` after PHP CS Fixer CI run.

## [1.9.5] - 2026-08-19

### Security

- **CI:** run `composer audit --locked` after dependency install (REQ-SEC / P3).

## [1.9.4] - 2026-08-18

### Changed

- **Demos:** pin `nowo-tech/hot-reload-bundle` to `^1.4` with FrankenPHP Mercure/`hot_reload` (`dev`/`test` only).

## [1.9.3] - 2026-08-03

### Added

- Unit tests for BeforeSend / BeforeSendTransaction chain edge cases, extension DBAL registration branches, handlers, and `EventPayloadTrimmer`.

### Changed

- README: document **≥99%** PHP line coverage (currently **99.87%**); the intentional uncovered statement is the Doctrine-DBAL interface guard when DBAL is not installed.
- Rector: skip `InlineIsAInstanceOfRector` on `SqlExceptionHelper` so `is_a(..., Driver\Exception, false)` stays (REQ-CS-006).
- CI / deps: `actions/stale` v11, `friendsofphp/php-cs-fixer` 3.95.18; lock refresh (`rector/rector` 2.6.0, `nowo-tech/phpstan-frankenphp` 1.0.3); demo Symfony 8.1.x bumps.

### Notes

- **No consumer action required.** Continue requiring `nowo-tech/sentry-bundle: ^1.9`.

## [1.9.2] - 2026-07-29

### Added

- FrankenPHP Friendly Worker Mode banner in README (REQ-DOCS-017).
- `make down-dev` and `make demo-smoke` (REQ-MAKE-007, REQ-TEST-011).
- PHPUnit `SYMFONY_DEPRECATIONS_HELPER=max[direct]=0` (REQ-SF-005).
- Packagist keywords `php` and `symfony-bundle` (REQ-PKG-004).
- **REQ-CS-005:** `nowo-tech/phpstan-frankenphp` in `require-dev` with classic + worker rulesets.

### Changed

- Demo Symfony 8 image bumped to FrankenPHP **PHP 8.5**; demo `require.php` `>=8.5,<8.6` (REQ-DEMO-010).
- `NowoSentryBundle` is `final` (REQ-PHP-001).
- PHPStan `ignoreErrors: []` (src only); `SqlExceptionHelper` uses `is_a()` for the driver interface (REQ-CS-006).
- `docs/COVERAGE_ANALYSIS.md` translated to English (REQ-DOCS-016).

### Fixed

- **`ignore_access_denied_listener` deprecation**: no longer fired on every boot. The deprecated node no longer uses `canBeDisabled()`/`addDefaultsIfNotSet()`, so the warning only appears when the option is still set explicitly. Prefer `before_send_handler.ignore_pure_access_denied`.

### Documentation

- [UPGRADING.md](UPGRADING.md), [RELEASE.md](RELEASE.md), README / CONFIGURATION examples cleaned of the deprecated listener block.

## [1.9.1] - 2026-07-17

### Fixed
- **`SqlExceptionReporter`**: mark the exception in `ReportedSqlExceptionRegistry` **after** a successful `captureException()`, not before. Marking first caused `BeforeSendHandler` (`deduplicate_sql_exceptions`) to drop the DBAL event itself, so SQL errors (e.g. SQLSTATE `42S22`) never reached Sentry; the Twig/`ErrorListener` wrapper was then dropped as a duplicate too.

## [1.9.0] - 2026-07-16

### Added
- **`before_send_transaction_handler`**: trims oversized performance transactions (span cap, breadcrumbs, request/extra/context truncation) so Relay does not drop them with `envelope exceeded size limits for type 'event'`
- `EventPayloadTrimmer` shared helper for payload truncation
- `BeforeSendTransactionChainPass`: auto-registers as `sentry.options.before_send_transaction` and chains with an app callback when present

## [1.8.0] - 2026-07-16

### Changed
- **Minimum requirements**: PHP **>= 8.2** (was 8.1) and Symfony **^7.0 || ^8.0** (Symfony 6.x dropped). CI matrix and Rector target aligned (PHP 8.2–8.5 × Symfony 7.0/7.4/8.0/8.1).

### Fixed
- **CI (Symfony 8.x)**: install step upgrades `doctrine/doctrine-bundle` to `^3.1` and updates `doctrine/*` with Symfony packages (2.x only allows Symfony 7). `require-dev` allows `^2.11 || ^3.1`.

## [1.7.0] - 2026-07-16

### Added
- `BeforeSendChain` + compiler pass: when the app already sets `sentry.options.before_send`, the bundle handler runs first and then chains to the app callback
- Stable public alias `nowo_sentry.error_reporter` for `SentryErrorReporter`

### Changed
- `error_reporter.enabled=false` removes the public alias / service for app injection; DBAL reporting stays independent (`dbal_exception_reporter.enabled`)
- Uptime bot defaults: `user_agents: [SentryUptimeBot/1.0]`, `paths: [/health]` (aligned with safer health-check path)
- Flex recipe registers both `SentryBundle` and `NowoSentryBundle`
- `ignore_access_denied_listener` marked deprecated via `setDeprecated()` (use `before_send_handler.ignore_pure_access_denied`); **`priority` key removed** from that node
- `error_reporter` uses `canBeDisabled()` like other feature nodes
- `Configuration::generateConfigFile()` marked `@internal`
- Packagist archive excludes SpecKit/Engram meta (`.specify`, `specs`, related docs)
- Empty/`non-string` `dbal_exception_reporter.sql_states` entries are ignored (empty string no longer matches every SQLSTATE)

### Fixed
- `SqlExceptionReporter` truncation/filter tests (UTF-8 ellipsis; invalid sql_states)

### Removed
- Runtime YAML generation in `NowoSentryBundle::boot()` (use Flex recipe or defaults)
- Obsolete `NowoSentryBundle::getParent()` (bundle inheritance is not used on Symfony 6+)
- Demo apps `demo/symfony7` and `demo/symfony8-php85`; remaining demo is `demo/symfony8`
- Duplicate DI parameters `nowo_sentry.*.priority` (priorities remain inside each listener config array)
- RedisException stub from production autoload (session failures caught via `Exception`)

## [1.6.2] - 2026-07-16

### Added

- **Repository tooling (REQ-GIT-001)**: `.scripts/check-no-cursor-coauthor.sh`, `.githooks/commit-msg`, CI job `git-hygiene`, Makefile targets `check-no-cursor-coauthor` / `strip-cursor-coauthor-from-history`; `release-check` runs the co-author check first.
- **Documentation**: [`docs/GITHUB_CI.md`](GITHUB_CI.md); [`CODE_OF_CONDUCT.md`](../CODE_OF_CONDUCT.md); CONTRIBUTING notes for hooks and trailers.
- **Tests**: Extended coverage for `NowoSentryExtension::prepend`, `SubRequestAccessDeniedContextListener`, `BeforeSendHandler`, and `AccessDeniedExceptionHelper`.

## [1.6.1] - 2026-07-14

### Changed

- **Demos**: synced generated `config/reference.php` from Symfony recipes (Doctrine-related keys).
- **Demos**: refreshed `composer.lock` path references for `nowo-tech/sentry-bundle`.

## [1.6.0] - 2026-07-14

### Added

- **`dbal_exception_reporter`**: Doctrine DBAL driver middleware that reports SQL/driver exceptions to Sentry **before** application `catch` blocks swallow them (e.g. column not found / SQLSTATE `42S22`).
- Optional **`sql_states`** filter, per-connection scoping, **`max_sql_length`**, and **`deduplicate`** toggle.
- **`BeforeSendHandler`** deduplicates events when the same SQL exception was already reported by the DBAL middleware.
- **`ReportedSqlExceptionRegistry`** with `kernel.reset` for FrankenPHP worker mode.
- Composer **`suggest`**: `doctrine/dbal`, `doctrine/doctrine-bundle`.
- **Demos**: Doctrine SQLite + routes `/sentry/sql-caught` and `/sentry/sql-uncaught`; `pdo_sqlite` in FrankenPHP Dockerfiles.
- **Tests**: unit tests for SQL reporter, middleware connection wrapper, and extension registration.

### Changed

- Flex recipe and generated config templates include `dbal_exception_reporter` (enabled by default when Doctrine is present).
- Baseline spec and code inventory updated to **18/18** production artifacts.

## [1.5.0] - 2026-07-14

### Added

- **`before_send_handler.ignore_pure_access_denied`** (default `true`): drops pure `AccessDeniedException` / `AccessDeniedHttpException` (main or sub-request). Keeps parent-page failures where the reported exception wraps a sub-request 403 (e.g. Twig template rendering error).
- **`sub_request_access_denied_listener`**: enriches Sentry scope when a sub-request access denied breaks the parent page.
- **`before_send_handler.register_automatically`**: prepends `sentry.options.before_send` when the app did not configure one.

### Fixed

- Removed the legacy `IgnoreAccessDeniedSentryListener` global `before_send` callback that discarded **all** Sentry events after any access denied in the same request.

### Changed

- **`ignore_access_denied_listener`**: no longer registers a kernel listener; kept as a BC toggle mapped to `before_send_handler.ignore_pure_access_denied`.

## [1.4.1] - 2026-07-13

### Changed

- **Dependencies**: Root `composer.lock` refreshed (transitive updates, including `guzzlehttp/psr7`, `friendsofphp/php-cs-fixer`, `rector/rector`).
- **Demos**: Refreshed demo `composer.lock` files; synced generated `config/reference.php` from Symfony recipes.
- **Repository**: `.gitignore` excludes `.cursor/sandbox.json` (local Cursor sandbox).

## [1.4.0] - 2026-07-09

### Added

- **GitHub Spec Kit**: `.specify/` scaffolding, Cursor Agent skills (`.cursor/skills/speckit-*`), baseline spec [`specs/001-baseline/`](../specs/001-baseline/) with 100% `src/` inventory.
- **Documentation**: [`docs/SPEC-KIT.md`](SPEC-KIT.md) (install, structure, usage); expanded [`docs/SPEC-DRIVEN-DEVELOPMENT.md`](SPEC-DRIVEN-DEVELOPMENT.md) with product scope and Spec Kit cross-links; [`docs/SECURITY.md`](SECURITY.md) — data sent to Sentry and `before_send` scrubbing guidance.

### Changed

- **Privacy default**: `request_listener.set_session_id` now defaults to **`false`** (was `true`) in `Configuration`, `SentryRequestListener`, Flex recipe, and generated config templates — session IDs are no longer sent to Sentry unless explicitly enabled.
- **Demos**: FrankenPHP Dockerfiles install `intl` extension; refreshed demo lockfiles and `reference.php` sync.
- **Dependencies**: Root `composer.lock` updated.

## [1.3.3] - 2026-06-30

### Added

- **Repository tooling**: CodeRabbit configuration (`.coderabbit.yaml`) and GitHub workflow `.github/workflows/coderabbit.yml`.
- **Documentation**: `docs/SPEC-DRIVEN-DEVELOPMENT.md` (product spec, user stories, `REQ-*` traceability); cross-link from `docs/ENGRAM.md`.
- **Makefiles**: `update-deps` / `update-deps-all` targets (`REQ-MAKE-008`) via `.scripts/Makefile.*-update-deps.mk` and `update-deps-demos.sh`.

### Changed

- **CI**: Test matrix extended with Symfony **7.4** and **8.1** (existing PHP exclusions unchanged: Symfony 7.x from PHP 8.2+, Symfony 8.x from PHP 8.4+).
- **Demos**: `demo/symfony7` targets Symfony **7.4**; `demo/symfony8` and `demo/symfony8-php85` target Symfony **8.1** (was 7.0 / 8.0). Refreshed demo `composer.lock` files; added `test` / `test-coverage` Composer scripts for `release-check`.
- **Dependencies**: Root `composer.lock` refreshed.
- **Documentation**: README Symfony badge and CI matrix; demo version references aligned with current demo constraints.

## [1.3.2] - 2026-04-15

### Changed

- **Code style**: PHP-CS-Fixer follow-up on `SentryErrorReporter` (formatting only; merged via automated PR).
- **Demos**: Refreshed `composer.lock` for Symfony 7 and Symfony 8 demo apps; updated `demo/symfony8/config/reference.php` from the framework recipe.

## [1.3.1] - 2026-04-14

### Fixed

- **CI**: Exclude PHP 8.1 + Symfony 7.0 from the test matrix (Symfony 7.x requires PHP >= 8.2; Composer cannot resolve that pair).
- **PHP 8.1**: `IgnoreAccessDeniedSentryListener` — use `static fn () => null` for `beforeSend` instead of `static fn (): null => null` (standalone `null` as a return type requires PHP 8.2+).

### Added

- **Repository tooling**: Cursor rules (`.cursor/rules/*.mdc`), `.cursorignore`; Dependabot; GitHub workflows `stale.yml`, `pr-lint.yml`; `.github/FUNDING.yml`, `copilot-instructions.md`.
- **Demos**: Optional DNS-related settings in `docker-compose.yml` files to improve resolution in some Docker/WSL setups.

### Changed

- **Dependencies**: `composer.lock` updated (root and demo apps).
- **Documentation**: `README.md` and `docs/STANDARDS_COMPLIANCE.md` — CI matrix wording (PHP 8.1 with Symfony 6.4 only; Symfony 7 from PHP 8.2+).

## [1.3.0] - 2026-03-30

### Added

- **CI**: PHP 8.1 in the test matrix with Symfony **6.4** (Symfony 7.x requires PHP 8.2+; Symfony 8.0 remains excluded below PHP 8.4).
- **README**: `## Version information` section (supported ranges match `composer.json` and CI).
- **Demos**: `demo/Makefile` target `update-bundle-all`; `release-check` runs `update-bundle-all` before `test-coverage-all` and `release-verify` (Nowo bundle standard: sync bundle code before demo tests).

### Changed

- **Minimum PHP is 8.1 again** (was 8.2 since 1.2.0). Public API is unchanged; listeners and `SentryErrorReporter` use `final class` with `private readonly` properties instead of `readonly class` for PHP 8.1 compatibility.
- **Composer**: `cs-check` / `cs-fix` pass `--config=.php-cs-fixer.dist.php`; `phpstan` uses `-c phpstan.neon.dist`.
- **Tooling**: PHPStan configuration file renamed to `phpstan.neon.dist` (replaces `phpstan.neon`).
- **Rector**: target PHP version set to `PhpVersion::PHP_81`.
- **Makefile (root)**: `coverage-check` runs the full `test-coverage` flow (tee + Lines % script) then `.scripts/check-coverage.php`; `clean` removes `coverage-php.txt`; `.gitignore` ignores `/coverage-php.txt`.
- **GitHub**: Issue templates aligned with the Nowo bundle standard (`---bug-report.md`, `---feature-request.md`).
- **Documentation**: `INSTALLATION.md`, `CONTRIBUTING.md`, `README` (CI matrix), `RELEASE.md` (release-check steps), `STANDARDS_COMPLIANCE.md` (FrankenPHP, PHPStan, CI, `release-check` chain).

### Documentation

- **README**: CI section documents PHP 8.1–8.5 matrix; requirements remain PHP >= 8.1.
- **STANDARDS_COMPLIANCE.md**: §2.4 FrankenPHP marked as satisfied; PHPStan/Rector/CI rows updated.

### Fixed

- **Bug report issue template**: Replaced placeholder content with the correct package and repository names (`SentryBundle`, `sentry-bundle`).

## [1.2.2] - 2025-03-04

### Added
- **Demo apps (FrankenPHP)**: Demos now run with FrankenPHP (Caddy + PHP) instead of Nginx + PHP-FPM. Each demo (symfony7, symfony8, symfony8-php85) has a FrankenPHP-based Dockerfile, Caddyfile, and Caddyfile.dev for development vs production. New documentation: `docs/DEMO-FRANKENPHP.md`.
- **Demos**: `nowo-tech/twig-inspector-bundle` v1.0.3 added to all demos (composer.json and `config/bundles.php`) for Twig inspection in development.
- **Documentation**: New or updated docs: INSTALLATION, RELEASE, SECURITY, STANDARDS_COMPLIANCE, USAGE; upgrade guide renamed to `UPGRADING.md` (from UPGRADE.md).

### Changed
- **Demos**: `.env.example` in each demo documents `SENTRY_DSN`: empty = Sentry disabled, or a DSN from sentry.io. Removed `.env.dev` from the repository (demos use `.env` copied from `.env.example`; `.env` and `.env.dev` remain in `.gitignore`).
- **Demos**: Removed `nginx.conf` from all demos in favour of Caddy/FrankenPHP configuration.
- **Documentation**: README and `demo/README.md` now describe demos as FrankenPHP (Caddy + PHP) instead of PHP-FPM and Nginx; added link to `docs/DEMO-FRANKENPHP.md`.
- **CI / tooling**: Makefile and workflow adjustments for the new demo layout and release checks.

## [1.2.1] - 2026-03-13

### Added
- **Integration tests**: New `tests/Integration/BundleIntegrationTest.php` (kernel boots, bundle services registered, SentryErrorReporter public), following the pattern of TwigInspectorBundle (§7.1.2).
- **Test kernel and fixtures**: `tests/Kernel/TestKernel.php` and `tests/Fixtures/app/` with minimal config (bundles.php, framework.yaml) for integration tests.

### Changed
- **Test structure**: Tests split into `tests/Unit/` and `tests/Integration/` per BUNDLES_STANDARDS (§7.1.1). Unit tests moved from `tests/` root and subdirs into `tests/Unit/` with namespace `Nowo\SentryBundle\Tests\Unit\*`.
- **PHPUnit**: Two testsuites in `phpunit.xml.dist` — `unit` (tests/Unit) and `integration` (tests/Integration).
- **PHPStan**: Added `tests/Fixtures/*` to `excludePaths` so generated container cache is not analysed.
- **README**: PHP badge updated to 8.2+ (was 8.1+).
- **PHP-CS-Fixer**: Excluded `tests/Fixtures` from formatting (generated/cache files).

## [1.2.0] - 2025-03-06

### Changed
- **Minimum PHP version is now 8.2** (was 8.1). PHP 8.1 is no longer supported so the bundle can use `readonly` classes (listeners and `SentryErrorReporter`).
- **CI**: Test matrix now runs on PHP 8.2, 8.3, 8.4, and 8.5 only (PHP 8.1 job removed).
- **RedisException stub**: Loaded via main Composer `autoload.files` with conditional definition (`class_exists`), so the stub is available in all environments (including CI with `--no-dev`) and does not conflict when phpredis is installed.
- **Documentation**: INSTALLATION, README, CONTRIBUTING, STANDARDS_COMPLIANCE, and RELEASE updated for PHP 8.2+.
- **Rector**: Target set to PHP 8.2 (`PhpVersion::PHP_82`).
- **Demo symfony7**: `composer.json` requires PHP >= 8.2.

### Fixed
- Test failures in CI (all PHP/Symfony matrix jobs) when RedisException stub was not loaded (bootstrap/cwd or `--no-dev`); stub is now always loaded via Composer autoload.

## [1.1.1] - 2025-03-06

### Added
- **PHPUnit bootstrap** (`tests/bootstrap.php`) so the RedisException stub is loaded before tests (fixes CI/Docker when autoload-dev files are not loaded in time)
- **PHPStan stub** (`phpstan-stubs/RedisException.php`) for static analysis when phpredis is not installed
- **Tests for 100% line coverage**: `Configuration::generateConfigFile` when YAML component is missing, `NowoSentryBundle::boot` when `kernel.project_dir` is not a string or when `config/packages` does not exist yet

### Changed
- **Configuration**: extracted `hasYamlComponent()` for testability; class is no longer `final` so the exception path can be covered via a test subclass
- **RedisException stub**: `tests/RedisExceptionStub.php` now defines the class `RedisException` (same as phpredis) so listener and tests resolve the class correctly

### Fixed
- Test failure in CI/Docker: "Class Redis\Exception\RedisException not found" by ensuring the stub is loaded in the PHPUnit bootstrap
- PHPStan: redundant null coalesce on `$userIdentifier` in `SentryRequestListener` when setting Sentry user

## [1.1.0] - 2025-03-04

### Added
- **SentryErrorReporter Service**: New service for safely reporting errors to Sentry without breaking the application
  - `captureException()`: Safely capture exceptions with context and custom messages
  - `captureMessage()`: Capture messages with different severity levels (debug, info, warning, error, fatal)
  - `captureError()`: Convenience method for capturing errors
  - `addBreadcrumb()`: Add breadcrumbs for tracking user actions leading up to errors
  - `setUser()`: Set user context for all subsequent error reports
  - `setContext()`: Set additional context data for all subsequent error reports
  - All methods are wrapped in try-catch blocks to ensure failures in Sentry never break the application
  - Automatic error logging if Sentry fails (when logger is available)
  - Service is automatically available via dependency injection
  - Configuration option `error_reporter.enabled` to enable/disable the service
  - Comprehensive test suite with 100% code coverage
- **Documentation**: Complete documentation for the new service
  - Usage examples in README.md
  - Complete configuration reference in docs/CONFIGURATION.md
  - Service methods documented with PHPDoc
- **Code Quality**: Added PHP CS Fixer configuration (`.php-cs-fixer.dist.php`), PHPStan level 8 with bootstrap for Redis stub
- **Branching Strategy**: Added `docs/BRANCHING.md` with Git Flow workflow documentation
- **Symfony Flex Recipe**: Added Flex recipe for automatic bundle registration and configuration
  - Automatically registers bundle in `config/bundles.php`
  - Creates default configuration file `config/packages/nowo_sentry.yaml`
  - Recipe location: `.symfony/recipes/nowo-tech/sentry-bundle/1.0.0/`
  - Ready to publish to `symfony/recipes-contrib` when bundle is on Packagist
- **Demo apps**: Bootstrap UI and navigation; Sentry demo routes with use-case labels and log/Sentry hints; `make down-all` in demo Makefile; `.env.example` and `SENTRY_DSN` in demos

### Changed
- Updated `src/Resources/config/services.yaml` to register the new `SentryErrorReporter` service
- Updated `src/DependencyInjection/Configuration.php` to include `error_reporter` configuration
- Updated `src/DependencyInjection/NowoSentryExtension.php` to pass error reporter configuration
- **Package distribution**: The `demo/` folder is no longer included when the bundle is installed via Composer (`.gitattributes` export-ignore and `composer.json` archive exclude). Demo apps remain in the repository for development and CI only.

### Fixed
- PHPStan level 8 compliance: type safety in `SentryRequestListener` (UserInterface, null checks), `NowoSentryBundle` (container/extension/projectDir/glob), `NowoSentryExtension::load()` configs type, `SentryErrorReporter::setContext()` array type, and test assertions

## [1.0.0] - Initial Release

### Added
- Initial release of Sentry Bundle
- Bundle extends the official Sentry Symfony bundle (`Sentry\SentryBundle\SentryBundle`)
  - Automatically registers parent bundle when `NowoSentryBundle` is registered
  - Inherits all configuration and services from SentryBundle
  - Full compatibility with existing Sentry configuration

#### Event Listeners
- **SentryRequestListener**: Enhanced request context listener with user and session information
  - Configurable domain and environment tags
  - Optional user information in Sentry scope
  - Optional session ID in extra data
  - Configurable priority (default: 0)
  - Can be enabled/disabled via configuration

- **IgnoreAccessDeniedSentryListener**: Access denied exception filter listener
  - Prevents `AccessDeniedException` from being reported to Sentry
  - Reduces noise in error tracking
  - Configurable priority (default: 255)
  - Can be enabled/disabled via configuration

- **SentryUptimeBotListener**: Uptime bot detection and handling listener
  - Handles requests from Sentry Uptime Bot, Uptime-Kuma, and kube-probe
  - Configurable user agents (default: `['SentryUptimeBot/1.0', 'Uptime-Kuma', 'kube-probe']`)
  - Configurable paths (default: `['/dashboard', '/', '/login']`)
  - Returns OK response for monitoring requests
  - Configurable priority (default: 255)
  - Can be enabled/disabled via configuration

#### Configuration System
- Complete configuration system for all event listeners
  - Enable/disable each listener individually via `enabled` option
  - Configure listener priorities
  - Customize listener behavior (tags, user info, session, etc.)
  - Configuration file: `config/packages/nowo_sentry.yaml`
  - All listeners enabled by default with sensible defaults
  - **Automatic configuration file generation**: The configuration file is automatically created during bundle installation if it doesn't exist
  - Smart detection: Won't overwrite existing configuration if already defined in any config file

#### Testing
- Comprehensive test suite with 100% code coverage
  - Bundle class tests
  - Dependency injection tests (Configuration, Extension)
  - Event listener tests (all three listeners)
  - Tests for enabled/disabled states
  - Tests for configuration options

#### Demo Projects
- Demo projects for different Symfony and PHP versions:
  - **Symfony 7.0 Demo** (PHP 8.2)
  - **Symfony 8.0 Demo** (PHP 8.4)
  - **Symfony 8.0 Demo with PHP 8.5**
- Each demo includes:
  - Docker setup with **FrankenPHP** (Caddy + PHP); see `docs/DEMO-FRANKENPHP.md`
  - Comprehensive test suite
  - Port configuration via `.env` file
  - Symfony Web Profiler for debugging (dev and test environments)
  - Properly configured routing with attribute-based routes
  - **SentryDemoController** with examples of all SentryErrorReporter use cases:
    - `captureException()` - Safe exception capture
    - `captureMessage()` - Message capture with different severity levels
    - `captureError()` - Error capture with context
    - `addBreadcrumb()` - Breadcrumb tracking
    - `setUser()` - User context management
    - `setContext()` - Additional context data
    - Complete examples combining all features
- Makefile commands for easy demo management
- Test commands for all demos (`test-symfony7`, `test-symfony8`, `test-symfony8-php85`, `test-all`)
- Access demo routes at `http://localhost:8001/sentry` (or configured port)

