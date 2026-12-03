<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Api;

/**
 * A language of Google: "en", "zh-TW", "mni-Mtei".
 */
final readonly class SupportedLanguage
{
    public function __construct(
        public string $code,
        public bool $source = true,
        public bool $target = true,
    ) {
    }
}
