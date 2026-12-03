<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Api;

final readonly class TranslatedText
{
    /**
     * @param string $detectedLanguage a Google code ("en", "zh-CN"); empty when the source was given
     */
    public function __construct(
        public string $text,
        public string $detectedLanguage = '',
    ) {
    }
}
