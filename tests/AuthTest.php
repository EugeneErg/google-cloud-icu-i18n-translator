<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\GoogleCloudIcuI18nTranslator\Auth\AccessToken;
use EugeneErg\GoogleCloudIcuI18nTranslator\Auth\MetadataServerCredentials;
use EugeneErg\GoogleCloudIcuI18nTranslator\Auth\ServiceAccountCredentials;
use EugeneErg\GoogleCloudIcuI18nTranslator\Auth\StaticAccessToken;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\CredentialsException;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\ArrayCache;
use Tests\Support\FakeHttp;

use function base64_decode;
use function explode;
use function file_put_contents;
use function is_array;
use function is_string;
use function json_decode;
use function json_encode;
use function openssl_pkey_export;
use function openssl_pkey_get_details;
use function openssl_pkey_new;
use function openssl_verify;
use function parse_str;
use function strtr;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

use const JSON_THROW_ON_ERROR;
use const OPENSSL_ALGO_SHA256;

/**
 * @internal
 */
final class AuthTest extends TestCase
{
    private static OpenSSLAsymmetricKey|null $key = null;

    private int $now = 1_000_000;

    private static function key(): OpenSSLAsymmetricKey
    {
        if (self::$key === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048]);
            self::$key = $key === false ? throw new RuntimeException('No key.') : $key;
        }

        return self::$key;
    }

    /**
     * @return array{client_email: string, private_key: string}
     */
    private static function keyJson(): array
    {
        openssl_pkey_export(self::key(), $pem);

        return ['client_email' => 'bot@p1.iam.gserviceaccount.com', 'private_key' => is_string($pem) ? $pem : ''];
    }

    /**
     * @return array<mixed>
     */
    private static function part(string $part): array
    {
        $decoded = json_decode((string) base64_decode(strtr($part, '-_', '+/'), true), true, flags: JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }

    private static function http(FakeHttp $http): HttpJsonClient
    {
        $factory = new Psr17Factory();

        return new HttpJsonClient($http, $factory, $factory);
    }

    #[Test]
    public function aServiceAccountSignsAJwtForAToken(): void
    {
        $http = (new FakeHttp())->json(['access_token' => 't1', 'expires_in' => 3599, 'token_type' => 'Bearer']);

        $this->assertSame('t1', $this->account($http)->token());

        $this->assertSame('https://oauth2.googleapis.com/token', (string) $http->requests[0]->getUri());
        parse_str((string) $http->requests[0]->getBody(), $form);
        $this->assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $form['grant_type'] ?? null);
        $assertion = $form['assertion'] ?? null;
        $this->assertIsString($assertion);
        [$header, $claims, $signature] = explode('.', $assertion);
        $this->assertSame(['alg' => 'RS256', 'typ' => 'JWT'], self::part($header));
        $this->assertSame([
            'iss' => 'bot@p1.iam.gserviceaccount.com',
            'scope' => 'https://www.googleapis.com/auth/cloud-translation',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => 1_000_000,
            'exp' => 1_003_600,
        ], self::part($claims));
        $details = openssl_pkey_get_details(self::key());
        $this->assertIsArray($details);
        $this->assertIsString($details['key']);
        $this->assertSame(1, openssl_verify($header . '.' . $claims, (string) base64_decode(strtr($signature, '-_', '+/'), true), $details['key'], OPENSSL_ALGO_SHA256));
    }

    #[Test]
    public function aTokenIsKeptUntilShortlyBeforeItExpires(): void
    {
        $http = (new FakeHttp())->json(['access_token' => 't1', 'expires_in' => 3600])->json(['access_token' => 't2', 'expires_in' => 3600]);
        $account = $this->account($http);

        $account->token();
        $this->now += 3539;
        $this->assertSame('t1', $account->token());
        ++$this->now;
        $this->assertSame('t2', $account->token());
        $this->assertCount(2, $http->requests);
    }

    #[Test]
    public function aCacheSharesTheToken(): void
    {
        $cache = new ArrayCache();
        $http = (new FakeHttp())->json(['access_token' => 't1', 'expires_in' => 3600]);

        $this->assertSame('t1', $this->account($http, $cache)->token());
        $this->assertSame('t1', $this->account($http, $cache)->token());

        $this->assertCount(1, $http->requests);
        $this->assertSame([3540], array_values($cache->ttls));
        $this->assertContainsOnlyInstancesOf(AccessToken::class, $cache->values);
    }

    #[Test]
    public function anExpiredCachedTokenIsRenewed(): void
    {
        $cache = new ArrayCache();
        $http = (new FakeHttp())->json(['access_token' => 't2', 'expires_in' => 3600]);
        $account = $this->account($http, $cache);
        $cache->values = ['google-cloud-icu-i18n-translator.token.' . md5('bot@p1.iam.gserviceaccount.com') => new AccessToken('old', $this->now + 30)];

        $this->assertSame('t2', $account->token());
    }

    #[Test]
    public function anAnswerWithoutATokenIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Google answered no access token.'));

        $this->account((new FakeHttp())->json(['error' => 'none']))->token();
    }

    #[Test]
    public function aKeyFileIsRead(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'key');
        file_put_contents($path, json_encode(self::keyJson() + ['token_uri' => 'https://token.test/'], JSON_THROW_ON_ERROR));
        $http = (new FakeHttp())->json(['access_token' => 't1', 'expires_in' => 3600]);

        try {
            $this->assertSame('t1', ServiceAccountCredentials::fromFile(self::http($http), $path)->token());
        } finally {
            unlink($path);
        }

        $this->assertSame('https://token.test/', (string) $http->requests[0]->getUri());
    }

    #[Test]
    public function aMissingKeyFileIsTold(): void
    {
        $this->expectExceptionObject(new CredentialsException('Cannot read the service account key /nowhere.json.'));

        ServiceAccountCredentials::fromFile(self::http(new FakeHttp()), '/nowhere.json');
    }

    #[Test]
    public function aKeyFileThatIsNotJsonIsTold(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'key');
        file_put_contents($path, 'not json');

        try {
            $this->expectExceptionObject(new CredentialsException("The service account key {$path} is not JSON."));
            ServiceAccountCredentials::fromFile(self::http(new FakeHttp()), $path);
        } finally {
            unlink($path);
        }
    }

    #[Test]
    public function aKeyWithoutItsFieldsIsRefused(): void
    {
        $this->expectExceptionObject(new CredentialsException('A service account key has client_email and private_key.'));

        new ServiceAccountCredentials(self::http(new FakeHttp()), ['type' => 'service_account']);
    }

    #[Test]
    public function aBrokenPrivateKeyIsRefused(): void
    {
        $this->expectExceptionObject(new CredentialsException('The private key of bot@p1 cannot be read.'));

        new ServiceAccountCredentials(self::http(new FakeHttp()), ['client_email' => 'bot@p1', 'private_key' => 'nope']);
    }

    #[Test]
    public function theMetadataServerGivesTheTokenOfTheMachine(): void
    {
        $http = (new FakeHttp())->json(['access_token' => 'm1', 'expires_in' => 1800]);
        $credentials = new MetadataServerCredentials(self::http($http), now: fn (): int => $this->now);

        $this->assertSame('m1', $credentials->token());
        $this->assertSame('m1', $credentials->token());

        $this->assertSame('http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/token', (string) $http->requests[0]->getUri());
        $this->assertSame('Google', $http->requests[0]->getHeaderLine('Metadata-Flavor'));
        $this->assertCount(1, $http->requests);
    }

    #[Test]
    public function theMetadataServerMustAnswerAToken(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('The metadata server answered no token.'));

        (new MetadataServerCredentials(self::http((new FakeHttp())->json([]))))->token();
    }

    #[Test]
    public function aStaticTokenIsGivenAsItIs(): void
    {
        $this->assertSame('abc', (new StaticAccessToken('abc'))->token());
    }

    private function account(FakeHttp $http, ArrayCache|null $cache = null): ServiceAccountCredentials
    {
        return new ServiceAccountCredentials(self::http($http), self::keyJson(), $cache, fn (): int => $this->now);
    }
}
