# Security policy

## Table of contents

- [Attack surface](#attack-surface)
- [Threat model](#threat-model)
- [Dependencies](#dependencies)
- [Supported versions](#supported-versions)
- [Reporting a vulnerability](#reporting-a-vulnerability)
- [Data sent to Sentry](#data-sent-to-sentry)
  - [Production recommendation](#production-recommendation)
- [Scrubbing sensitive data (`before_send`)](#scrubbing-sensitive-data-before_send)
- [Uptime bot listener](#uptime-bot-listener)
- [Failure logs](#failure-logs)
- [Release security checklist (12.4.1)](#release-security-checklist-1241)
- [AI security audit (REQ-SEC-004)](#ai-security-audit-req-sec-004)

## Attack surface

| Input / output | Where | Notes |
| --- | --- | --- |
| Exceptions, request context, SQL extras | Sent to the Sentry DSN you configure (outbound HTTPS via the Sentry SDK) | Controlled by `set_user_info`, `set_session_id`, SQL extras and `before_send` (see below) |
| `SENTRY_DSN` / options | Application configuration | Secret: keep the DSN in env vars / secrets, never in the repository |
| HTTP requests from uptime bots | `uptime_bot_listener` (optional) | Short-circuits listed paths for listed User-Agent prefixes |
| DBAL exceptions | `dbal_exception_reporter` (optional) | Reports the failing SQL statement text (truncated to `max_sql_length`, default 2000) and SQLSTATE; bound parameter values are not sent |

The bundle exposes **no HTTP routes or admin UI**.

## Threat model

| Threat | Mitigation |
| --- | --- |
| PII leaking to a third party (Sentry) | `set_user_info` / `set_session_id` off in the prod recipe; `before_send` scrubbing hook; see [Data sent to Sentry](#data-sent-to-sentry) |
| DSN exposure | Configured through env vars; the DSN is never logged |
| Spoofed uptime bot User-Agent reaching the app | Only the configured paths are short-circuited (segment-boundary match since 1.11.0); nothing else is skipped |
| Sentry failures breaking requests | `SentryErrorReporter` catches every SDK failure and logs it instead of rethrowing into the request |
| Sensitive data in failure logs | Only keys are logged for `setUser()` / `setContext()` failures (since 1.11.0) |

## Dependencies

Runtime dependency on the official `sentry/sentry-symfony` / `sentry/sentry` SDK. `composer audit` runs in CI; Dependabot proposes updates; security fixes ship as patch releases of the supported minor.

## Supported versions

We release security fixes for the versions currently under maintenance. Check the [releases](https://github.com/nowo-tech/SentryBundle/releases) and [CHANGELOG](CHANGELOG.md) for supported versions.

## Reporting a vulnerability

If you discover a security vulnerability in this bundle, please report it responsibly:

1. **Do not** open a public GitHub issue for security-sensitive bugs.
2. Send an email to **hectorfranco@nowo.tech** (or the maintainers listed in [composer.json](https://github.com/nowo-tech/SentryBundle/blob/main/composer.json)) with:
   - A description of the vulnerability
   - Steps to reproduce
   - Impact assessment
   - Any suggested fix (optional)

We will acknowledge receipt and work with you to understand and address the issue. We may request additional information and will keep you updated on progress and any release that includes a fix.

Thank you for helping keep Sentry Bundle and its users safe.

## Data sent to Sentry

This bundle enriches Sentry scope with request context and optional SQL extras. Review these defaults in production (full table in [CONFIGURATION.md](CONFIGURATION.md#privacy-pii-sent-to-sentry)):

| Setting | Default | Notes |
|---------|---------|-------|
| `set_user_info` | `true` (dev); **`false` in Flex `when@prod`** | Sends authenticated user id/username when available |
| `set_session_id` | `false` | Disabled by default; prod recipe keeps it false |

### Production recommendation

Flex recipe ships:

```yaml
when@prod:
    nowo_sentry:
        request_listener:
            set_user_info: false
            set_session_id: false
```

With sentry-symfony 6.x, `set_user_info: false` also turns off the SDK's own collection of user info (identifier,
impersonating user, IP address), unless you set `sentry.options.data_collection.user_info` yourself. Behind a proxy, the
client's IP address is also in request headers: the bundle then filters `X-Forwarded-For` and `X-Real-IP`, unless you set
`data_collection.http_headers`.

Enable `set_user_info` / `set_session_id` in production only after an explicit privacy review. Prefer host-app `before_send` scrubbing for cookies/headers (see below) and Sentry project server-side scrubbing rules.


## Scrubbing sensitive data (`before_send`)

Configure scrubbing in the host application's `config/packages/sentry.yaml` (official Sentry Symfony bundle):

```yaml
sentry:
    options:
        before_send: 'sentry.callback.before_send'
        send_default_pii: false # sentry-symfony 5.x; removed in 6.x, where data_collection replaces it
```

With sentry-symfony 6.x, remove `send_default_pii` and choose what is collected. Cookies, headers and request bodies are
collected by default, with the values of sensitive names filtered:

```yaml
sentry:
    options:
        before_send: 'sentry.callback.before_send'
        data_collection:
            user_info: false
            cookies: { mode: off }
            http_headers:
                request: { mode: denyList, terms: [x-forwarded-for, x-real-ip] }
            http_bodies: []
```

`user_info: false` does not cover request bodies: an event of a login request contains the submitted form, with the user
name (often an e-mail) in clear and the password filtered. `http_bodies: []` leaves every body out.

`user_info: false` does not cover request headers either. Set the `http_headers` terms above when you configure
`user_info` or `http_headers` yourself: behind a proxy those headers contain the client's IP address. The terms add to the
SDK's own list, so `Authorization` stays filtered and `Cookie` is never sent as a header. If your proxy uses another
header, such as `Forwarded`, add its name.

Example callback service to strip cookies and headers from events:

```php
use Sentry\Event;
use Sentry\EventHint;

final class SentryBeforeSendCallback
{
    public function __invoke(Event $event, ?EventHint $hint): ?Event
    {
        $request = $event->getRequest(); // an array
        unset($request['headers'], $request['cookies']);
        $event->setRequest($request);

        return $event;
    }
}
```

Also configure server-side scrubbing rules in the Sentry project settings.

## Uptime bot listener

`uptime_bot_listener` answers `200 OK` without running the application for requests whose User-Agent starts with a configured bot prefix **and** whose path is listed in `paths`. User-Agents are trivially spoofable, so only list paths that are safe to short-circuit. Since **1.11.0** a configured path covers only itself and its sub-paths on a `/` segment boundary (`/health` matches `/health/db`, never `/healthz-admin` or `/health-admin`); earlier versions matched any path sharing the prefix.

## Failure logs

When Sentry itself fails, `SentryErrorReporter` logs the failure to the application logger. Since **1.11.0**, `setUser()` and `setContext()` failures log only the keys (`user_data_keys`, `context_keys`), never the user data or context values.

## Release security checklist (12.4.1)

Before tagging a release, confirm:

| Item | Notes |
|------|--------|
| **SECURITY.md** | This document is current and linked from the README where applicable. |
| **`.gitignore` and `.env`** | `.env` and local env files are ignored; no committed secrets. |
| **No secrets in repo** | No API keys, passwords, or tokens in tracked files. |
| **Recipe / Flex** | Default recipe or installer templates do not ship production secrets. |
| **Input / output** | Inputs validated; outputs escaped in Twig/templates where user-controlled. |
| **Dependencies** | `composer audit` run; issues triaged. |
| **Logging** | Logs do not print secrets, tokens, or session identifiers unnecessarily. |
| **Cryptography** | If used: keys from secure config; never hardcoded. |
| **Permissions / exposure** | Routes and admin features documented; roles configured for production. |
| **Limits / DoS** | Timeouts, size limits, rate limits where applicable. |

Record confirmation in the release PR or tag notes.

## AI security audit (REQ-SEC-004)

| Field | Value |
| ----- | ----- |
| Date | 2026-08-20 (re-audit; prior 2026-07-29) |
| Grade | **Pass (good)** — overall **Low** |
| Method | Static review; Flex `when@prod` disables `set_user_info` / keeps `set_session_id: false` |
| Open residuals | Host may re-enable user/session tags after privacy review; scrub `before_send` for cookies/headers |

