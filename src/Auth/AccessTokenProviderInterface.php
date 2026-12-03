<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Auth;

use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;

/**
 * Where the Advanced edition gets its OAuth 2 tokens: a service account key, the metadata server of
 * Google Cloud, or a token got elsewhere.
 */
interface AccessTokenProviderInterface
{
    /**
     * @throws ProviderExceptionInterface
     */
    public function token(): string;
}
