<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Auth;

use Closure;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\CredentialsException;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\TransportException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use JsonException;
use OpenSSLAsymmetricKey;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;
use SensitiveParameter;

use function base64_encode;
use function file_get_contents;
use function is_array;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function md5;
use function openssl_pkey_get_private;
use function openssl_sign;
use function rtrim;
use function strtr;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const OPENSSL_ALGO_SHA256;

/**
 * A service account key (the JSON file of the Google Cloud console): a token is asked for with a JWT the
 * key signs, and kept until shortly before it expires.
 */
final readonly class ServiceAccountCredentials implements AccessTokenProviderInterface
{
    public const SCOPE = 'https://www.googleapis.com/auth/cloud-translation';

    private HttpJsonClient $http;

    private OpenSSLAsymmetricKey $privateKey;

    private string $clientEmail;

    private string $tokenUri;

    private CachedTokens $tokens;

    /**
     * @param array<mixed> $key the decoded JSON key
     * @param (Closure(): int)|null $now the Unix time; replaced in tests
     *
     * @throws CredentialsException
     */
    public function __construct(
        HttpJsonClient $http,
        #[SensitiveParameter]
        array $key,
        CacheInterface|null $cache = null,
        Closure|null $now = null,
    ) {
        $this->http = $http->named('Google');
        $email = $key['client_email'] ?? null;
        $pem = $key['private_key'] ?? null;
        $tokenUri = $key['token_uri'] ?? 'https://oauth2.googleapis.com/token';

        if (!is_string($email) || !is_string($pem) || !is_string($tokenUri)) {
            throw new CredentialsException('A service account key has client_email and private_key.');
        }

        $privateKey = openssl_pkey_get_private($pem);

        if ($privateKey === false) {
            throw new CredentialsException("The private key of {$email} cannot be read.");
        }

        $this->privateKey = $privateKey;
        $this->clientEmail = $email;
        $this->tokenUri = $tokenUri;
        $this->tokens = new CachedTokens('google-cloud-icu-i18n-translator.token.' . md5($email), $cache, $now);
    }

    /**
     * @param (Closure(): int)|null $now
     *
     * @throws CredentialsException
     */
    public static function fromFile(HttpJsonClient $http, string $path, CacheInterface|null $cache = null, Closure|null $now = null): self
    {
        $content = @file_get_contents($path);

        try {
            $key = $content === false ? null : json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new CredentialsException("The service account key {$path} is not JSON.", previous: $exception);
        }

        return new self($http, is_array($key) ? $key : throw new CredentialsException("Cannot read the service account key {$path}."), $cache, $now);
    }

    private static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * @throws CredentialsException
     * @throws InvalidArgumentException
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function token(): string
    {
        return $this->tokens->get(function (int $now): AccessToken {
            $answer = $this->http->postForm($this->tokenUri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->assertion($now),
            ]);
            $token = $answer['access_token'] ?? null;
            $expiresIn = $answer['expires_in'] ?? null;

            if (!is_string($token) || !is_int($expiresIn)) {
                throw new InvalidResponseException('Google answered no access token.');
            }

            return new AccessToken($token, $now + $expiresIn);
        });
    }

    /**
     * @throws CredentialsException
     */
    private function assertion(int $now): string
    {
        $data = self::base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR))
            . '.' . self::base64Url(json_encode([
                'iss' => $this->clientEmail,
                'scope' => self::SCOPE,
                'aud' => $this->tokenUri,
                'iat' => $now,
                'exp' => $now + 3600,
            ], JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));

        if (!openssl_sign($data, $signature, $this->privateKey, OPENSSL_ALGO_SHA256) || !is_string($signature)) {
            throw new CredentialsException("The key of {$this->clientEmail} cannot sign."); // @codeCoverageIgnore
        }

        return $data . '.' . self::base64Url($signature);
    }
}
