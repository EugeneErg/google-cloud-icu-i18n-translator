<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Auth;

use Closure;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\TransportException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function is_int;
use function is_string;

/**
 * The service account of the machine, on Cloud Run, GKE, Compute Engine and other Google Cloud hosts:
 * no key file at all.
 */
final readonly class MetadataServerCredentials implements AccessTokenProviderInterface
{
    private HttpJsonClient $http;

    private CachedTokens $tokens;

    /**
     * @param (Closure(): int)|null $now the Unix time; replaced in tests
     */
    public function __construct(
        HttpJsonClient $http,
        CacheInterface|null $cache = null,
        private string $url = 'http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/token',
        Closure|null $now = null,
    ) {
        $this->http = $http->named('Google');
        $this->tokens = new CachedTokens('google-cloud-icu-i18n-translator.metadata-token', $cache, $now);
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function token(): string
    {
        return $this->tokens->get(function (int $now): AccessToken {
            $answer = $this->http->get($this->url, ['Metadata-Flavor' => 'Google']);
            $token = $answer['access_token'] ?? null;
            $expiresIn = $answer['expires_in'] ?? null;

            if (!is_string($token) || !is_int($expiresIn)) {
                throw new InvalidResponseException('The metadata server answered no token.');
            }

            return new AccessToken($token, $now + $expiresIn);
        });
    }
}
