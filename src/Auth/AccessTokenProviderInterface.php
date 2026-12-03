<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Auth;

use EugeneErg\GoogleCloudIcuI18nTranslator\Exceptions\GoogleCloudExceptionInterface;

/**
 * Where the Advanced edition gets its OAuth 2 tokens: a service account key, the metadata server of
 * Google Cloud, or a token got elsewhere.
 */
interface AccessTokenProviderInterface
{
    /**
     * @throws GoogleCloudExceptionInterface
     */
    public function token(): string;
}
