<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Auth;

use SensitiveParameter;

/**
 * A token got elsewhere (`gcloud auth print-access-token`, a secret manager); renewing it is the caller's.
 */
final readonly class StaticAccessToken implements AccessTokenProviderInterface
{
    public function __construct(
        #[SensitiveParameter]
        private string $token,
    ) {
    }

    public function token(): string
    {
        return $this->token;
    }
}
