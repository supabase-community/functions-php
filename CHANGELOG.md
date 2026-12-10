# Changelog

All notable changes to this project are documented in this file.

## 0.1.0 - 2026-12-11

### Added

- PSR-18 and PSR-17 support with automatic discovery of HTTP clients and factories.
- `FunctionsClient` with bearer-token updates, JSON, string, and stream request bodies, custom methods and headers, and Edge Function region selection.
- `FunctionsResponse` exposing decoded data, the HTTP status, the raw PSR-7 response, and a text body helper.
- Typed exceptions: `FunctionsException`, `InvalidOptionsException`, `FunctionsFetchException`, `FunctionsHttpException`, and `FunctionsRelayException`.
- PHPStan level max, Laravel Pint, and PHPUnit 11.5 configuration.

### Changed

- The client constructor now accepts the Edge Functions base URL and an optional region instead of a project reference, API key, domain, and scheme.
- `invoke()` returns a `FunctionsResponse` object and accepts the method, headers, and region as separate arguments.
- Requires PHP 8.3 or newer.

### Removed

- The legacy Guzzle-based request layer and utility error classes.
- The `psr-0` autoload rule and the `0.0.x` test suite.
