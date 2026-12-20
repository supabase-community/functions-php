<?php

declare(strict_types=1);

namespace Supabase\Functions\Tests\Unit;

use Http\Mock\Client as MockClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Supabase\Functions\Exception\FunctionsFetchException;
use Supabase\Functions\Exception\FunctionsHttpException;
use Supabase\Functions\Exception\FunctionsRelayException;
use Supabase\Functions\Exception\InvalidOptionsException;
use Supabase\Functions\FunctionsClient;

final class FunctionsClientTest extends TestCase
{
    private Psr17Factory $factory;

    private MockClient $httpClient;

    private FunctionsClient $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->factory = new Psr17Factory;
        $this->httpClient = new MockClient;
        $this->client = $this->createClient(null, [
            'Authorization' => 'Bearer default-token',
            'X-Default' => 'yes',
        ]);
    }

    public function test_invalid_url_throws_invalid_options_exception(): void
    {
        $this->expectException(InvalidOptionsException::class);

        new FunctionsClient(
            'ftp://example.functions.supabase.co',
            [],
            null,
            $this->httpClient,
            $this->factory,
            $this->factory,
        );
    }

    public function test_empty_function_name_throws_invalid_options_exception(): void
    {
        $this->expectException(InvalidOptionsException::class);

        $this->client->invoke('');
    }

    public function test_invokes_with_json_array_body_and_decodes_json_response(): void
    {
        $this->httpClient->addResponse(new Response(
            200,
            ['Content-Type' => 'application/json; charset=utf-8'],
            '{"message":"Hello Players!"}',
        ));

        $response = $this->client->invoke('/hello-world', ['name' => 'Supabase']);
        $request = $this->lastRequest();

        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://example.functions.supabase.co/hello-world', (string) $request->getUri());
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('Bearer default-token', $request->getHeaderLine('Authorization'));
        self::assertSame('{"name":"Supabase"}', $this->bodyOf($request));
        self::assertSame(['message' => 'Hello Players!'], $response->data);
        self::assertSame(200, $response->status);
        self::assertSame('{"message":"Hello Players!"}', $response->text());
    }

    public function test_invokes_with_string_body_using_text_plain_content_type(): void
    {
        $this->httpClient->addResponse(new Response(200, ['Content-Type' => 'text/plain'], 'echo: hello'));

        $response = $this->client->invoke('echo', 'hello');
        $request = $this->lastRequest();

        self::assertSame('text/plain', $request->getHeaderLine('Content-Type'));
        self::assertSame('hello', $this->bodyOf($request));
        self::assertSame('echo: hello', $response->data);
    }

    public function test_invokes_with_stream_body_using_octet_stream_content_type(): void
    {
        $this->httpClient->addResponse(new Response(
            200,
            ['Content-Type' => 'application/octet-stream'],
            'binary payload',
        ));

        $response = $this->client->invoke('echo', $this->factory->createStream('binary payload'));
        $request = $this->lastRequest();

        self::assertSame('application/octet-stream', $request->getHeaderLine('Content-Type'));
        self::assertSame('binary payload', $this->bodyOf($request));
        self::assertSame('binary payload', $response->data);
    }

    public function test_preserves_custom_content_type_header(): void
    {
        $this->httpClient->addResponse(new Response(200, ['Content-Type' => 'text/plain'], 'ok'));

        $this->client->invoke('echo', 'name,email', 'POST', ['content-type' => 'text/csv']);

        self::assertSame('text/csv', $this->lastRequest()->getHeaderLine('Content-Type'));
    }

    public function test_supports_custom_http_methods(): void
    {
        foreach (['GET', 'PUT', 'DELETE', 'PATCH'] as $method) {
            $this->httpClient->addResponse(new Response(200, ['Content-Type' => 'application/json'], '{}'));

            $this->client->invoke('hello', null, $method);

            self::assertSame($method, $this->lastRequest()->getMethod());
        }
    }

    public function test_per_call_headers_override_default_headers_case_insensitively(): void
    {
        $this->httpClient->addResponse(new Response(200, ['Content-Type' => 'text/plain'], 'ok'));

        $this->client->invoke('echo', null, 'POST', [
            'x-default' => 'overridden',
            'X-Custom' => 'custom-value',
        ]);

        $request = $this->lastRequest();

        self::assertSame(['overridden'], $request->getHeader('X-Default'));
        self::assertSame('custom-value', $request->getHeaderLine('X-Custom'));
        self::assertSame('Bearer default-token', $request->getHeaderLine('Authorization'));
    }

    public function test_set_auth_sets_and_updates_authorization_header(): void
    {
        $this->httpClient->addResponse(new Response(200, [], 'first'));

        $this->client->setAuth('first-token');
        $this->client->invoke('echo');

        self::assertSame('Bearer first-token', $this->lastRequest()->getHeaderLine('Authorization'));

        $this->httpClient->addResponse(new Response(200, [], 'second'));

        $this->client->setAuth('second-token');
        $this->client->invoke('echo');

        self::assertSame(['Bearer second-token'], $this->lastRequest()->getHeader('Authorization'));
    }

    public function test_region_header_and_query_parameter_are_added(): void
    {
        $client = $this->createClient('us-east-1');
        $this->httpClient->addResponse(new Response(200, [], 'ok'));

        $client->invoke('hello?foo=bar');
        $request = $this->lastRequest();

        self::assertSame('us-east-1', $request->getHeaderLine('x-region'));
        self::assertSame(
            'https://example.functions.supabase.co/hello?foo=bar&forceFunctionRegion=us-east-1',
            (string) $request->getUri(),
        );
    }

    public function test_per_call_region_overrides_default_region(): void
    {
        $client = $this->createClient('us-east-1');
        $this->httpClient->addResponse(new Response(200, [], 'ok'));

        $client->invoke('hello', null, 'POST', [], 'eu-west-1');
        $request = $this->lastRequest();

        self::assertSame('eu-west-1', $request->getHeaderLine('x-region'));
        self::assertSame(
            'https://example.functions.supabase.co/hello?forceFunctionRegion=eu-west-1',
            (string) $request->getUri(),
        );
    }

    public function test_any_region_omits_region_header_and_query_parameter(): void
    {
        $client = $this->createClient('any');
        $this->httpClient->addResponse(new Response(200, [], 'ok'));

        $client->invoke('hello');
        $request = $this->lastRequest();

        self::assertSame('', $request->getHeaderLine('x-region'));
        self::assertSame('https://example.functions.supabase.co/hello', (string) $request->getUri());
    }

    public function test_decodes_json_suffixed_content_type(): void
    {
        $this->httpClient->addResponse(new Response(
            200,
            ['Content-Type' => 'application/vnd.api+json'],
            '{"data":true}',
        ));

        $response = $this->client->invoke('hello');

        self::assertSame(['data' => true], $response->data);
    }

    public function test_returns_text_body_and_exposes_raw_response(): void
    {
        $psrResponse = new Response(200, ['Content-Type' => 'text/plain'], 'all your base belong to us');
        $this->httpClient->addResponse($psrResponse);

        $response = $this->client->invoke('hello');

        self::assertSame('all your base belong to us', $response->data);
        self::assertSame('all your base belong to us', $response->text());
        self::assertSame($psrResponse, $response->raw());
        self::assertSame(200, $response->raw()->getStatusCode());
    }

    public function test_returns_binary_body_without_decoding(): void
    {
        $binary = "\x00\x01\x02binary-data";
        $this->httpClient->addResponse(new Response(
            200,
            ['Content-Type' => 'application/octet-stream'],
            $binary,
        ));

        $response = $this->client->invoke('hello');

        self::assertSame($binary, $response->data);
        self::assertSame($binary, $response->text());
    }

    public function test_returns_null_data_for_empty_response(): void
    {
        $psrResponse = new Response(204);
        $this->httpClient->addResponse($psrResponse);

        $response = $this->client->invoke('hello');

        self::assertNull($response->data);
        self::assertSame(204, $response->status);
        self::assertSame('', $response->text());
        self::assertSame(204, $response->raw()->getStatusCode());
    }

    public function test_relay_error_throws_functions_relay_exception(): void
    {
        $psrResponse = new Response(
            200,
            ['Content-Type' => 'application/json', 'x-relay-error' => 'true'],
            '{"error":"relay"}',
        );
        $this->httpClient->addResponse($psrResponse);

        try {
            $this->client->invoke('hello');
            self::fail('Expected FunctionsRelayException to be thrown.');
        } catch (FunctionsRelayException $exception) {
            self::assertSame(200, $exception->status);
            self::assertSame('{"error":"relay"}', $exception->responseBody);
            self::assertSame($psrResponse, $exception->response);
            self::assertSame(200, $exception->getCode());
        }
    }

    public function test_non_success_status_throws_functions_http_exception(): void
    {
        $psrResponse = new Response(404, ['Content-Type' => 'text/plain'], 'Function not found');
        $this->httpClient->addResponse($psrResponse);

        try {
            $this->client->invoke('missing');
            self::fail('Expected FunctionsHttpException to be thrown.');
        } catch (FunctionsHttpException $exception) {
            self::assertSame(404, $exception->status);
            self::assertSame('Function not found', $exception->responseBody);
            self::assertSame($psrResponse, $exception->response);
            self::assertSame(404, $exception->getCode());
        }
    }

    public function test_client_exception_is_wrapped_in_functions_fetch_exception(): void
    {
        $clientException = new class('network down') extends \RuntimeException implements ClientExceptionInterface {};

        $failingClient = new class($clientException) implements ClientInterface
        {
            public function __construct(private readonly ClientExceptionInterface $exception) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                throw $this->exception;
            }
        };

        $client = new FunctionsClient(
            'https://example.functions.supabase.co',
            [],
            null,
            $failingClient,
            $this->factory,
            $this->factory,
        );

        try {
            $client->invoke('hello');
            self::fail('Expected FunctionsFetchException to be thrown.');
        } catch (FunctionsFetchException $exception) {
            self::assertStringContainsString('network down', $exception->getMessage());
            self::assertSame(0, $exception->getCode());
            self::assertSame($clientException, $exception->getPrevious());
        }
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function createClient(?string $region = null, array $headers = []): FunctionsClient
    {
        return new FunctionsClient(
            'https://example.functions.supabase.co/',
            $headers,
            $region,
            $this->httpClient,
            $this->factory,
            $this->factory,
        );
    }

    private function lastRequest(): RequestInterface
    {
        $request = $this->httpClient->getLastRequest();

        if (! $request instanceof RequestInterface) {
            throw new \RuntimeException('No request was sent.');
        }

        return $request;
    }

    private function bodyOf(RequestInterface $request): string
    {
        $body = $request->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
        }

        return (string) $body;
    }
}
