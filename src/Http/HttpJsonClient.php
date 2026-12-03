<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Http;

use Closure;
use EugeneErg\GoogleCloudIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\GoogleCloudIcuI18nTranslator\Exceptions\TransportException;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

use function http_build_query;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function mb_substr;
use function usleep;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;
use const PHP_QUERY_RFC3986;

/**
 * Sends a request and decodes the JSON answer, asking again on temporary errors. Headers, and so keys
 * and tokens, never get into exceptions; Google's own error message does.
 */
final readonly class HttpJsonClient
{
    /**
     * @var Closure(float): void
     */
    private Closure $sleep;

    /**
     * @param (Closure(float): void)|null $sleep waits the given seconds; replaced in tests
     */
    public function __construct(
        private ClientInterface $client,
        private RequestFactoryInterface $requestFactory,
        private StreamFactoryInterface $streamFactory,
        private RetryPolicy $retryPolicy = new RetryPolicy(),
        Closure|null $sleep = null,
    ) {
        $this->sleep = $sleep ?? static function (float $seconds): void {
            usleep((int) ($seconds * 1_000_000));
        };
    }

    /**
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     */
    private static function decode(string $content): array
    {
        try {
            $decoded = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidResponseException('Google answered with invalid JSON.', previous: $exception);
        }

        return is_array($decoded) ? $decoded : throw new InvalidResponseException('Google answered with a JSON scalar.');
    }

    /**
     * Google's message of an error answer ({"error": {"message": …}}), else the start of the answer.
     */
    private static function error(string $content): string
    {
        try {
            $decoded = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return mb_substr($content, 0, 500);
        }

        if (!is_array($decoded)) {
            return mb_substr($content, 0, 500);
        }

        // the APIs answer {"error": {"message": …}}, OAuth {"error": "invalid_grant", "error_description": …}
        $error = $decoded['error'] ?? null;
        $message = is_array($error) ? $error['message'] ?? null : $decoded['error_description'] ?? $error;

        return is_string($message) ? $message : mb_substr($content, 0, 500);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function post(string $url, array $body, array $headers = []): array
    {
        return $this->send($this->requestFactory->createRequest('POST', $url)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streamFactory->createStream(
                json_encode($body, JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),
            )), $headers);
    }

    /**
     * @param array<string, string> $fields
     *
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function postForm(string $url, array $fields): array
    {
        return $this->send($this->requestFactory->createRequest('POST', $url)
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withBody($this->streamFactory->createStream(http_build_query($fields, '', '&', PHP_QUERY_RFC3986))), []);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function get(string $url, array $headers = []): array
    {
        return $this->send($this->requestFactory->createRequest('GET', $url), $headers);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    private function send(RequestInterface $request, array $headers): array
    {
        $request = $request->withHeader('Accept', 'application/json');

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        for ($attempt = 1;; ++$attempt) {
            try {
                $response = $this->client->sendRequest($request);
            } catch (ClientExceptionInterface $exception) {
                throw new TransportException('The request to Google failed: ' . $exception->getMessage(), previous: $exception);
            }

            $status = $response->getStatusCode();
            $content = (string) $response->getBody();

            if ($status < 400) {
                return self::decode($content);
            }

            if (!$this->retryPolicy->shouldRetry($status, $attempt)) {
                throw new TransportException("Google answered HTTP {$status}: " . self::error($content), $status);
            }

            ($this->sleep)($this->retryPolicy->delay($attempt, $response->getHeaderLine('Retry-After')));
        }
    }
}
