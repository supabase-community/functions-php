<?php

declare(strict_types=1);

namespace Supabase\Functions;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Supabase\Functions\Exception\FunctionsException;
use Supabase\Functions\Exception\FunctionsFetchException;
use Supabase\Functions\Exception\FunctionsHttpException;
use Supabase\Functions\Exception\FunctionsRelayException;
use Supabase\Functions\Exception\InvalidOptionsException;

final class FunctionsClient
{
    private readonly string $url;

    private readonly ClientInterface $httpClient;

    private readonly RequestFactoryInterface $requestFactory;

    private readonly StreamFactoryInterface $streamFactory;

    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        string $url,
        private array $headers = [],
        private readonly ?string $region = null,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
    ) {
        if (! str_starts_with($url, 'http://') && ! str_starts_with($url, 'https://')) {
            throw new InvalidOptionsException('Function URL must start with http:// or https://');
        }

        $this->url = rtrim($url, '/');
        $this->httpClient = $httpClient ?? Psr18ClientDiscovery::find();
        $this->requestFactory = $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory();
        $this->streamFactory = $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory();
    }

    public function setAuth(string $token): void
    {
        $this->headers = $this->withHeader($this->headers, 'Authorization', "Bearer {$token}");
    }

    /**
     * @param  array<mixed>|string|StreamInterface|null  $body
     * @param  array<string, string>  $headers
     *
     * @throws FunctionsException
     */
    public function invoke(
        string $functionName,
        array|string|StreamInterface|null $body = null,
        string $method = 'POST',
        array $headers = [],
        ?string $region = null,
    ): FunctionsResponse {
        if ($functionName === '') {
            throw new InvalidOptionsException('Function name cannot be empty');
        }

        $effectiveRegion = $region ?? $this->region;
        $effectiveHeaders = $this->headers;

        foreach ($headers as $name => $value) {
            $effectiveHeaders = $this->withHeader($effectiveHeaders, $name, $value);
        }

        $url = "{$this->url}/".ltrim($functionName, '/');

        if ($effectiveRegion !== null && $effectiveRegion !== '' && $effectiveRegion !== 'any') {
            if (! $this->hasHeader($effectiveHeaders, 'x-region')) {
                $effectiveHeaders = $this->withHeader($effectiveHeaders, 'x-region', $effectiveRegion);
            }

            $separator = str_contains($url, '?') ? '&' : '?';
            $url .= $separator.'forceFunctionRegion='.rawurlencode($effectiveRegion);
        }

        $bodyStream = null;

        if (is_array($body)) {
            try {
                $payload = json_encode($body, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new FunctionsException('Failed to encode request body as JSON: '.$e->getMessage(), 0, $e);
            }

            if (! $this->hasHeader($effectiveHeaders, 'content-type')) {
                $effectiveHeaders = $this->withHeader($effectiveHeaders, 'Content-Type', 'application/json');
            }

            $bodyStream = $this->streamFactory->createStream($payload);
        } elseif (is_string($body)) {
            if (! $this->hasHeader($effectiveHeaders, 'content-type')) {
                $effectiveHeaders = $this->withHeader($effectiveHeaders, 'Content-Type', 'text/plain');
            }

            $bodyStream = $this->streamFactory->createStream($body);
        } elseif ($body instanceof StreamInterface) {
            if (! $this->hasHeader($effectiveHeaders, 'content-type')) {
                $effectiveHeaders = $this->withHeader($effectiveHeaders, 'Content-Type', 'application/octet-stream');
            }

            $bodyStream = $body;
        }

        $request = $this->createRequest($method, $url, $effectiveHeaders, $bodyStream);

        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new FunctionsFetchException("Failed to send request to Edge Function: {$e->getMessage()}", 0, $e);
        }

        $responseBody = $response->getBody();

        if ($responseBody->isSeekable()) {
            $responseBody->rewind();
        }

        $rawBody = (string) $responseBody;

        if ($responseBody->isSeekable()) {
            $responseBody->rewind();
        }

        if (strtolower(trim($response->getHeaderLine('x-relay-error'))) === 'true') {
            throw new FunctionsRelayException($response->getStatusCode(), $rawBody, $response);
        }

        $status = $response->getStatusCode();

        if ($status < 200 || $status >= 300) {
            throw new FunctionsHttpException($status, $rawBody, $response);
        }

        $contentTypeParts = explode(';', $response->getHeaderLine('Content-Type'));
        $contentType = strtolower(trim($contentTypeParts[0]));

        if ($rawBody === '') {
            $data = null;
        } elseif ($contentType === 'application/json' || str_ends_with($contentType, '+json')) {
            try {
                $data = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new FunctionsException('Failed to decode response body as JSON: '.$e->getMessage(), 0, $e);
            }
        } else {
            $data = $rawBody;
        }

        return new FunctionsResponse(data: $data, status: $status, rawResponse: $response);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function createRequest(string $method, string $url, array $headers, ?StreamInterface $body): RequestInterface
    {
        $request = $this->requestFactory->createRequest($method, $url);

        foreach ($headers as $name => $value) {
            $request = $request->withAddedHeader($name, $value);
        }

        if ($body !== null) {
            $request = $request->withBody($body);
        }

        return $request;
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function hasHeader(array $headers, string $name): bool
    {
        $normalized = strtolower($name);

        foreach (array_keys($headers) as $headerName) {
            if (strtolower($headerName) === $normalized) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, string>
     */
    private function withHeader(array $headers, string $name, string $value): array
    {
        $normalized = strtolower($name);
        $result = [];

        foreach ($headers as $headerName => $headerValue) {
            if (strtolower($headerName) !== $normalized) {
                $result[$headerName] = $headerValue;
            }
        }

        $result[$name] = $value;

        return $result;
    }
}
