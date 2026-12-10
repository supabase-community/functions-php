# Supabase `functions-php`

PHP client for invoking [Supabase Edge Functions](https://supabase.com/docs/guides/functions).

## Requirements

- PHP 8.3 or newer.
- A project that provides PSR-18 HTTP clients and PSR-17 request/stream factories. Install a package such as `nyholm/psr7` with `guzzlehttp/guzzle`, `symfony/http-client`, or any other compatible implementation. The client discovers installed implementations automatically through `php-http/discovery`.

## Installation

```bash
composer require supabase/functions-php
```

## Usage

### Create the client

Pass the base URL of your project's Edge Functions, including the API path:

```php
use Supabase\Functions\FunctionsClient;

$client = new FunctionsClient(
    'https://<project-ref>.supabase.co/functions/v1',
    ['Authorization' => 'Bearer <anon-or-service-role-key>'],
);
```

Update the bearer token at any time:

```php
$client->setAuth('<access-token>');
```

### JSON body

Arrays are JSON-encoded automatically, and JSON responses are decoded into PHP arrays:

```php
$response = $client->invoke('hello-world', ['name' => 'Supabase']);

echo $response->data['message'];
echo $response->status;
```

### String and stream bodies

Strings are sent as `text/plain`, and PSR-7 streams are sent as `application/octet-stream`:

```php
$response = $client->invoke('echo', 'raw text');
$response = $client->invoke('upload', $stream);
```

Provide a `Content-Type` header to override the default:

```php
$response = $client->invoke('echo', 'name,email', 'POST', [
    'Content-Type' => 'text/csv',
]);
```

### Custom methods and headers

```php
$response = $client->invoke('resource', null, 'GET');
$response = $client->invoke('resource', $payload, 'PUT', ['X-Custom' => 'value']);
```

Per-call headers override client headers case-insensitively. Pass a region to send the `x-region` header and the `forceFunctionRegion` query parameter:

```php
$response = $client->invoke('hello-world', $payload, 'POST', [], 'us-east-1');
```

The value `any` (or an empty string) disables the region header and query parameter.

### Reading responses

`FunctionsResponse` contains the decoded `data`, the HTTP `status`, and the raw PSR-7 response:

```php
echo $response->text();      // Raw response body as a string.
echo $response->status;      // HTTP status code.
echo $response->raw()->getHeaderLine('Content-Type');
```

### Error handling

```php
use Supabase\Functions\Exception\FunctionsException;
use Supabase\Functions\Exception\FunctionsFetchException;
use Supabase\Functions\Exception\FunctionsHttpException;
use Supabase\Functions\Exception\FunctionsRelayException;
use Supabase\Functions\Exception\InvalidOptionsException;

try {
    $response = $client->invoke('hello-world', ['name' => 'Supabase']);
} catch (FunctionsRelayException $exception) {
    echo $exception->status;
    echo $exception->responseBody;
} catch (FunctionsHttpException $exception) {
    echo $exception->status;
    echo $exception->responseBody;
    echo $exception->response->getHeaderLine('Content-Type');
} catch (FunctionsFetchException $exception) {
    echo $exception->getMessage();
} catch (InvalidOptionsException $exception) {
    echo $exception->getMessage();
} catch (FunctionsException $exception) {
    echo $exception->getMessage();
}
```

- `FunctionsHttpException` is thrown for non-2xx responses.
- `FunctionsRelayException` is thrown when the response contains `x-relay-error: true`.
- `FunctionsFetchException` is thrown for PSR-18 transport failures.
- `InvalidOptionsException` is thrown for invalid URLs or empty function names.

## Migrating from 0.0.x

Version `0.1.0` is a rewrite of the client. The constructor no longer accepts a project reference, API key, domain, or scheme:

```php
// 0.0.x
$client = new FunctionsClient($referenceId, $apiKey);

// 0.1.0
$client = new FunctionsClient(
    'https://<project-ref>.supabase.co/functions/v1',
    ['Authorization' => 'Bearer <key>'],
);
```

Other changes:

- `invoke()` now takes the HTTP method as the third argument, headers as the fourth, and the region as the fifth. The old `$options` array is gone.
- The method returns a `FunctionsResponse` object instead of the decoded body directly. Use `$response->data`, `$response->status`, or `$response->text()`.
- `__getUrl()`, `__getHeaders()`, and `__getLastResponse()` were removed. Use `$response->raw()` to access the raw PSR-7 response.
- The package now uses PSR-18/PSR-17 instead of Guzzle directly. Any discovered PSR-18 client works.

## Testing

```bash
composer test
composer analyse
composer format -- --test
```
