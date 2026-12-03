<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Api;

use EugeneErg\GoogleCloudIcuI18nTranslator\Exceptions\GoogleCloudExceptionInterface;

/**
 * An edition of the Cloud Translation API: Basic (v2, an API key) or Advanced (v3, a service account).
 */
interface TranslationApiInterface
{
    /**
     * @param list<string> $texts HTML
     * @param string|null $source a Google code; null to detect
     *
     * @return list<TranslatedText> in the order of the texts
     *
     * @throws GoogleCloudExceptionInterface
     */
    public function translate(array $texts, string $target, string|null $source = null): array;

    /**
     * @return list<SupportedLanguage>
     *
     * @throws GoogleCloudExceptionInterface
     */
    public function languages(): array;

    /**
     * A name for the cache: two editions, projects or models may know different languages.
     */
    public function id(): string;
}
