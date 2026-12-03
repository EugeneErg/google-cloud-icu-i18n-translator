<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Auth;

use Closure;
use EugeneErg\GoogleCloudIcuI18nTranslator\Exceptions\GoogleCloudExceptionInterface;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function max;
use function time;

/**
 * Keeps a token until shortly before it expires: in the object, and in a PSR-16 cache when given, so
 * the processes of a web server share it.
 *
 * @internal
 */
final class CachedTokens
{
    private AccessToken|null $token = null;

    /**
     * @var Closure(): int
     */
    private readonly Closure $now;

    /**
     * @param (Closure(): int)|null $now the Unix time; replaced in tests
     */
    public function __construct(
        private readonly string $key,
        private readonly CacheInterface|null $cache = null,
        Closure|null $now = null,
    ) {
        $this->now = $now ?? time(...);
    }

    /**
     * @param Closure(int): AccessToken $fetch gets a new token at the given time
     *
     * @throws GoogleCloudExceptionInterface
     * @throws InvalidArgumentException
     */
    public function get(Closure $fetch): string
    {
        $now = ($this->now)();

        if ($this->token?->validAt($now) === true) {
            return $this->token->value;
        }

        $cached = $this->cache?->get($this->key);

        if ($cached instanceof AccessToken && $cached->validAt($now)) {
            return ($this->token = $cached)->value;
        }

        $this->token = $fetch($now);
        $this->cache?->set($this->key, $this->token, max(1, $this->token->expiresAt - $now - 60));

        return $this->token->value;
    }
}
