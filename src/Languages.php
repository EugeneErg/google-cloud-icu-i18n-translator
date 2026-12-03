<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\SupportedLanguage;
use EugeneErg\HttpProviderIcuI18nTranslator\Languages\LocaleMatcher;

use function array_filter;
use function array_map;
use function array_values;
use function strtolower;

/**
 * The languages of Google and the ICU locales they are for: a locale is the closest code Google has
 * ("mni_Mtei" → "mni-Mtei", "zh_Hant" → "zh-TW", "zh" → "zh-CN", "pt_PT" → "pt-PT", "de_AT" → "de").
 * Old codes of Google ("iw", "jw", "in") are read as today's.
 */
final readonly class Languages
{
    private const LEGACY = ['iw' => 'he', 'jw' => 'jv', 'in' => 'id'];

    private LocaleMatcher $matcher;

    /**
     * @param list<SupportedLanguage> $languages
     */
    public function __construct(private array $languages)
    {
        $this->matcher = new LocaleMatcher(['he' => 'iw', 'jv' => 'jw', 'id' => 'in']);
    }

    /**
     * The ICU locale of a Google code ("zh-TW" → "zh_TW", "iw" → "he").
     */
    public static function locale(string $code): string
    {
        return LocaleMatcher::locale(self::LEGACY[strtolower($code)] ?? $code);
    }

    /**
     * @return list<SupportedLanguage>
     */
    public function all(): array
    {
        return $this->languages;
    }

    public function source(string $locale): string|null
    {
        return $this->matcher->match($locale, $this->codes(static fn (SupportedLanguage $language): bool => $language->source));
    }

    public function target(string $locale): string|null
    {
        return $this->matcher->match($locale, $this->codes(static fn (SupportedLanguage $language): bool => $language->target));
    }

    /**
     * @param callable(SupportedLanguage): bool $usable
     *
     * @return list<string>
     */
    private function codes(callable $usable): array
    {
        return array_values(array_map(static fn (SupportedLanguage $language): string => $language->code, array_filter($this->languages, $usable)));
    }
}
