<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Auth;

use SensitiveParameter;

/**
 * An OAuth 2 access token and when it stops working (a Unix time).
 */
final readonly class AccessToken
{
    public function __construct(
        #[SensitiveParameter]
        public string $value,
        public int $expiresAt,
    ) {
    }

    /**
     * Whether it still works for a while: a token that is about to expire is not sent.
     */
    public function validAt(int $time, int $margin = 60): bool
    {
        return $time + $margin < $this->expiresAt;
    }
}
