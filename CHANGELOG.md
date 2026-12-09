# Changelog — waffle-commons/pipeline

All notable changes to this component are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
Released in lockstep with the Waffle Commons umbrella tag.

## [Unreleased]

### Security
- S-B1-02 (MEDIUM, queue).
- S-B1-07 (LOW, queue).
- S-B1-08 (LOW, queue).
- S-A02-04 (MEDIUM, pipeline).
- S-A01-08 (LOW, pipeline).
- S-A10-07 (MEDIUM, pipeline).
- S-A02-03 (LOW, pipeline).
- S-A03-04 (LOW, pipeline).
- S-A04-04 (LOW, pipeline).

### Changed
- `CoreRoutingMiddleware` writes the route's arguments, path and name under contracts' `Constant::ATTR_ARGUMENTS`, `ATTR_PATH` and `ATTR_NAME`, the same `_arguments`, `_path` and `_name` keys as before (D-070). `MiddlewareStack::$middlewares` is typed `list<MiddlewareInterface>`, as `getMiddlewares()` promises (D-115).
- `ProbeMiddleware` refuses a bearer token that the framework's key-material rule refuses (`KeyMaterial::isStrong()` from `waffle-commons/utils`, with `ProbeMiddleware::MIN_TOKEN_BYTES`, 32): fewer than 32 bytes of key material once hex or base64 is decoded, fewer than 10 distinct bytes, a repeated 8-byte sequence or a `changeme` placeholder, the empty token included. `Exception\InvalidProbeTokenException` stops the construction with a message that states the rule, never the token, so a weak probe token fails at boot: `openssl rand -hex 32` passes, 32 hex characters (16 bytes) do not. No token (`null`, the default) is still accepted (S-A04-04).
- Requires `waffle-commons/utils`, for that rule: the one dependency besides contracts the perimeter permits.
- `SecureHeadersMiddleware` is a floor: `nosniff` always, `X-Frame-Options` only `DENY` or `SAMEORIGIN` (else `DENY`), and an empty `Content-Security-Policy` gets the default while a non-empty one is kept (S-A02-04, M-kernel-25).
- `RequestHandler` walks one shared middleware queue by position (a new optional `offset` argument, last) instead of copying the rest of the queue at every layer (M-kernel-24).
- `TrustedHostMiddleware` rejects a missing or untrusted Host with `Exception\UntrustedHostException` (an `InvalidArgumentException`, code 400) whose message no longer repeats the Host; the rejected value is on its `host` property (M-kernel-26).
- `CoreRoutingMiddleware` sets the controller class and method attributes through `Constant::ATTR_CLASSNAME` and `Constant::ATTR_METHOD`, the names the security middleware reads (M-kernel-18). The names are unchanged.
- `MiddlewareStack` marks the four methods it implements from `MiddlewareStackInterface` with `#[\Override]` (M-kernel-01).
- CI: TruffleHog v3.100.1 (pinned with its `version:` input), igor-php 0.11.0 (pinned for every step of the igor job), Composer 2.11.2 and the Codecov CLI v11.3.2, each a fixed release.
- Development dependencies: PHPUnit 12.5.45, psalm 6.21.4, igor-php `^0.11.0` and mago `^1.61`. `phpunit.xml` drops `cacheResult`, the PHPUnit 12.5 default.
- `igor.json`: `Psr\` is back among the safe namespaces, which igor's own defaults include.

## [0.1.0-beta7] — 2026-11

**Theme: orchestrator probes and graceful shutdown (OPS-01/02).**

### Added
- **Orchestrator probes (OPS-01, RFC-023).** `Middleware\ProbeMiddleware` serves `/healthz` (liveness: 200 while the worker can serve a request; it never checks a dependency) and `/readyz` (readiness: 200 when ready, 503 otherwise), with a minimal public body. The per-probe report goes only to the bearer token or an allow-listed `REMOTE_ADDR`, the access rule of `/waffle-metrics`. Mount it before `TrustedHostMiddleware`: kubelet probes carry the pod IP as `Host` (RFC-023 §5.2).
- `Health\ReadinessProbe` runs the registered `HealthCheckInterface` probes fail-closed: a required name with no probe, or a critical probe down, means not ready; a probe listed in `waffle.health.required` counts as critical; a probe that throws counts as down. It times every probe and exports `waffle_health_check_duration_seconds` and `waffle_health_check_up` (RFC-023 §5.4). Two probes with the same name are refused at construction.
- **Graceful shutdown (OPS-02, RFC-023 §5.1).** `ReadinessProbe` takes an optional drain marker (`waffle.health.drain_marker`): while that file exists, `/readyz` answers 503 without running any probe and the detailed report says `"draining": true`, while every other path is still served. The pod's `preStop` hook creates it and sleeps until Kubernetes stops routing; SIGTERM then follows and Caddy's `grace_period` drains the requests in flight. (Caddy's `shutdown_delay` was rejected at first because FrankenPHP 1.12.7 stopped PHP at SIGTERM, so every request during the delay got a 500. FrankenPHP 1.13.1 fixed that, and the skeleton now adds `shutdown_delay` as a second path for runtimes without a `preStop` hook, RFC-023 §5.1.)

### Changed
- `CoreRoutingMiddleware` sets the route-params attribute through `Constant::ATTR_PARAMS` (from `waffle-commons/contracts` 0.1.0-beta7). The name is still `_params` (CARRY-06).

### Dependencies
- `psr/http-factory` and `psr/http-message` are direct requirements; `nyholm/psr7` is a development dependency for the component's own tests.

## [0.1.0-beta6] — 2026-09

**Theme: documentation.**

### Documentation
- The README now links into the central Diátaxis documentation tree (DOC-02).

## [0.1.0-beta5] — 2026-07-08

**Theme: static-analysis hardening.**

### Changed
- `mago.toml`: enabled the `cyclomatic-complexity` linter rule with `threshold = 50` (previously disabled). Config-only — no source or behavioural changes in this component; the threshold ratchets future per-function complexity without flagging the current pipeline code.

## [0.1.0-beta4] — 2026-06-13

### Changed
- Lockstep version bump with the Beta-4 wave. No behavioural changes in this component since `0.1.0-beta3`; constructor-injected `Router` (ARCH-02) and the typed `405`/`OPTIONS` handling remain as shipped.

## [0.1.0-beta3] — 2026-06-07

**Theme: identity federation & stateless persistence (ecosystem wave).**

### Changed
- `MiddlewareStack` boot-time vs request-time behaviour documented inline (worker-safety clarity; no behavioural change).
- Lockstep version bump; `composer.lock` refreshed with the beta-3 dependency wave.

## [0.1.0-beta2.1] — 2026-05-30

### Changed
- Lockstep re-tag of `0.1.0-beta2` (umbrella housekeeping patch) — no source changes in this component.

## [0.1.0-beta2] — 2026-05-29

**Theme: HTTP correctness — `OPTIONS` preflight auto-response and `405` propagation.**

### Added
- `CoreRoutingMiddleware` constructor accepts an optional PSR-17 `Psr\Http\Message\ResponseFactoryInterface`. When wired, the middleware intercepts `Waffle\Commons\Contracts\Routing\Exception\MethodNotAllowedExceptionInterface` raised on an `OPTIONS` request to a known path and synthesises a **`204 No Content` response with an `Allow` header** — no controller dispatch required.
- README documents the OPTIONS auto-answer behaviour and the updated middleware-stack wiring snippet showing the new `$responseFactory` parameter.

### Changed
- `CoreRoutingMiddleware` catch block now includes `MethodNotAllowedExceptionInterface` alongside the existing `RouteNotFoundExceptionInterface`. Both bubble naturally to `ErrorHandlerMiddleware` as HTTP 405 / 404 respectively when no auto-response handler applies.

### Tests
- `testRespondsToOptionsRequestForKnownPath` — verifies the `204 + Allow` auto-response.
- `test405PropagatesWhenNoResponseFactoryWired` — verifies graceful degradation when the optional factory is absent.
- `testNonOptionsRequestsPropagateNormally` — verifies that GET/POST/etc. requests still surface 405 to the error handler.

### Dependencies
- `composer.lock` refreshed.

## [0.1.0-beta1]

See the umbrella [CHANGELOG](../CHANGELOG.md#010-beta1) for the full Beta-1 narrative.
