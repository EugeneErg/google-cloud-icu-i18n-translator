<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\SupportedLanguage;
use Locale;

use function array_values;
use function in_array;
use function strtolower;
use function ucfirst;

/**
 * The languages of Google and the ICU locales they are for.
 *
 * A locale is the closest code Google has: by script ("mni_Mtei" → "mni-Mtei", "zh_Hant" → "zh-TW"), by
 * region ("pt_PT" → "pt-PT", "fr_CA" → "fr-CA"), else the language ("de_AT" → "de"), Chinese being
 * simplified unless written in Hant or in Taiwan, Hong Kong or Macau. Old codes of Google ("iw", "jw")
 * are read as today's.
 */
final readonly class Languages
{
    private const LEGACY = ['iw' => 'he', 'jw' => 'jv', 'in' => 'id'];

    private const TRADITIONAL = ['TW', 'HK', 'MO'];

    /**
     * @var array<string, SupportedLanguage> by code in lower case
     */
    private array $languages;

    /**
     * @param list<SupportedLanguage> $languages
     */
    public function __construct(array $languages)
    {
        $byCode = [];

        foreach ($languages as $language) {
            $byCode[self::key($language->code)] = $language;
        }

        $this->languages = $byCode;
    }

    /**
     * The ICU locale of a Google code ("zh-TW" → "zh_TW", "iw" → "he").
     */
    public static function locale(string $code): string
    {
        $code = self::LEGACY[strtolower($code)] ?? $code;

        return Locale::canonicalize($code) ?? $code;
    }

    private static function key(string $code): string
    {
        return strtolower($code);
    }

    /**
     * @return list<SupportedLanguage>
     */
    public function all(): array
    {
        return array_values($this->languages);
    }

    public function source(string $locale): string|null
    {
        return $this->find($locale, static fn (SupportedLanguage $language): bool => $language->source);
    }

    public function target(string $locale): string|null
    {
        return $this->find($locale, static fn (SupportedLanguage $language): bool => $language->target);
    }

    /**
     * @param callable(SupportedLanguage): bool $usable
     */
    private function find(string $locale, callable $usable): string|null
    {
        $language = strtolower(Locale::getPrimaryLanguage($locale) ?? $locale);
        $script = Locale::getScript($locale) ?? '';
        $region = Locale::getRegion($locale) ?? '';
        $candidates = [];

        if ($language === 'zh') {
            $candidates[] = $script === 'Hant' || ($script === '' && in_array($region, self::TRADITIONAL, true)) ? 'zh-TW' : 'zh-CN';
        }

        if ($script !== '') {
            $candidates[] = $language . '-' . ucfirst(strtolower($script));
        }

        if ($region !== '') {
            $candidates[] = $language . '-' . $region;
        }

        $candidates[] = $language;

        foreach ([...$candidates, ...array_keys(self::LEGACY, $language, true)] as $candidate) {
            $found = $this->languages[self::key($candidate)] ?? null;

            if ($found !== null && $usable($found)) {
                return $found->code;
            }
        }

        return null;
    }
}
