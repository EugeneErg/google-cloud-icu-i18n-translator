<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\GoogleCloudIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\GoogleCloudIcuI18nTranslator\Exceptions\TransportException;
use EugeneErg\GoogleCloudIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\GoogleCloudIcuI18nTranslator\Http\RetryPolicy;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;
use Tests\Support\NetworkError;

/**
 * @internal
 */
final class HttpJsonClientTest extends TestCase
{
    /**
     * @var list<float>
     */
    private array $slept = [];

    #[Test]
    public function postsJsonWithTheHeaders(): void
    {
        $http = (new FakeHttp())->json(['ok' => true]);

        $this->assertSame(['ok' => true], $this->client($http)->post('https://x.test/a', ['text' => ['ä']], ['Authorization' => 'k']));
        $this->assertSame('POST', $http->requests[0]->getMethod());
        $this->assertSame('{"text":["ä"]}', (string) $http->requests[0]->getBody());
        $this->assertSame('application/json', $http->requests[0]->getHeaderLine('Content-Type'));
        $this->assertSame('application/json', $http->requests[0]->getHeaderLine('Accept'));
        $this->assertSame('k', $http->requests[0]->getHeaderLine('Authorization'));
    }

    #[Test]
    public function asksAgainOnATemporaryError(): void
    {
        $http = (new FakeHttp())->raw('busy', 429, ['Retry-After' => '2'])->raw('down', 503)->json([1]);

        $this->assertSame([1], $this->client($http)->get('https://x.test/l'));
        $this->assertSame([2.0, 2.0], $this->slept);
        $this->assertCount(3, $http->requests);
    }

    #[Test]
    public function givesUpAfterTheLastAttempt(): void
    {
        $http = (new FakeHttp())->raw('a', 503)->raw('b', 503)->raw('c', 503);

        $this->expectExceptionObject(new TransportException('Google answered HTTP 503: c', 503));

        $this->client($http)->get('https://x.test/l');
    }

    #[Test]
    public function googlesMessageOfAnErrorIsTold(): void
    {
        $http = (new FakeHttp())
            ->json(['error' => ['code' => 403, 'message' => 'API key not valid.']], 403)
            ->json(['error' => 'invalid_grant', 'error_description' => 'Invalid JWT.'], 400)
            ->json(['error' => 'invalid_client'], 401)
            ->json(['odd' => true], 400)
            ->raw('"odd"', 400);
        $messages = [];

        for ($i = 0; $i < 5; ++$i) {
            try {
                $this->client($http)->get('https://x.test/l');
            } catch (TransportException $exception) {
                $messages[] = $exception->getMessage();
            }
        }

        $this->assertSame([
            'Google answered HTTP 403: API key not valid.',
            'Google answered HTTP 400: Invalid JWT.',
            'Google answered HTTP 401: invalid_client',
            'Google answered HTTP 400: {"odd":true}',
            'Google answered HTTP 400: "odd"',
        ], $messages);
        $this->assertCount(5, $http->requests);
    }

    #[Test]
    public function postsAForm(): void
    {
        $http = (new FakeHttp())->json(['ok' => 1]);

        $this->assertSame(['ok' => 1], $this->client($http)->postForm('https://x.test/t', ['a' => 'b c', 'd' => 'e:f']));
        $this->assertSame('a=b%20c&d=e%3Af', (string) $http->requests[0]->getBody());
        $this->assertSame('application/x-www-form-urlencoded', $http->requests[0]->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function aNetworkErrorIsATransportError(): void
    {
        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('The request to Google failed: refused');

        $this->client((new FakeHttp())->fail(new NetworkError('refused')))->get('https://x.test/l');
    }

    #[Test]
    public function anAnswerMustBeAJsonArrayOrObject(): void
    {
        try {
            $this->client((new FakeHttp())->raw('<html>'))->get('https://x.test/l');
            self::fail('No exception.');
        } catch (InvalidResponseException $exception) {
            $this->assertSame('Google answered with invalid JSON.', $exception->getMessage());
        }

        $this->expectExceptionObject(new InvalidResponseException('Google answered with a JSON scalar.'));
        $this->client((new FakeHttp())->raw('"text"'))->get('https://x.test/l');
    }

    #[Test]
    public function theRetryPolicyWaitsLongerEachTime(): void
    {
        $policy = new RetryPolicy(maxAttempts: 4, firstDelaySeconds: 0.5, maxDelaySeconds: 1.5);

        $this->assertSame(0.5, $policy->delay(1));
        $this->assertSame(1.0, $policy->delay(2));
        $this->assertSame(1.5, $policy->delay(3));
        $this->assertSame(1.5, $policy->delay(1, '90'));
        $this->assertTrue($policy->shouldRetry(429, 3));
        $this->assertFalse($policy->shouldRetry(403, 1));
        $this->assertFalse($policy->shouldRetry(429, 4));
        $this->assertFalse($policy->shouldRetry(400, 1));
        $this->assertFalse(RetryPolicy::none()->shouldRetry(429, 1));
    }

    #[Test]
    public function theDefaultSleepWaits(): void
    {
        $factory = new Psr17Factory();
        $client = new HttpJsonClient((new FakeHttp())->raw('', 429, ['Retry-After' => '0'])->json([]), $factory, $factory);

        $this->assertSame([], $client->get('https://x.test/l'));
    }

    private function client(FakeHttp $http): HttpJsonClient
    {
        $factory = new Psr17Factory();

        return new HttpJsonClient($http, $factory, $factory, sleep: function (float $seconds): void {
            $this->slept[] = $seconds;
        });
    }
}
