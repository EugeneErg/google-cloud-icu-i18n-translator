<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\TranslationApiInterface;
use EugeneErg\GoogleCloudIcuI18nTranslator\Exceptions\GoogleCloudExceptionInterface;
use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function array_keys;
use function array_map;
use function array_values;
use function count;
use function mb_strlen;

/**
 * Google Cloud Translation as a provider of eugene-erg/icu-i18n-translator, through the Basic (an API
 * key) or the Advanced edition (a service account).
 *
 * Variables travel as HTML Google leaves untranslated. Google takes no context: a message's context is not
 * sent. Texts without words are not sent. A batch is split into requests of at most 128 texts and 25,000
 * characters (Google takes 30,000).
 *
 * The languages are asked once per object, and once per cache TTL when a cache is given.
 */
final class GoogleCloudTranslator implements BatchTranslatorInterface
{
    private const MAX_TEXTS = 128;

    private const MAX_CHARACTERS = 25_000;

    private Languages|null $languages = null;

    /**
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     */
    public function __construct(
        private readonly TranslationApiInterface $api,
        private readonly CacheInterface|null $cache = null,
        private readonly int $cacheTtl = 86_400,
    ) {
    }

    /**
     * @throws GoogleCloudExceptionInterface
     * @throws InvalidArgumentException
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        return $this->translateBatch([array_values($pattern)], $fromLocale, $toLocale, $context)[0] ?? [];
    }

    /**
     * @throws GoogleCloudExceptionInterface
     * @throws InvalidArgumentException
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateBatch(array $patterns, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        $languages = $this->languages();
        $source = $languages->source($fromLocale);
        $target = $languages->target($toLocale);

        if ($source === null || $target === null) {
            throw new UnexpectedTranslateDirectionException("Google does not translate {$fromLocale} into {$toLocale}.");
        }

        $result = $patterns;
        $words = [];

        foreach ($patterns as $index => $pattern) {
            if (HtmlPattern::hasWords($pattern)) {
                $words[$index] = $pattern;
            }
        }

        foreach ($this->chunks($words) as $chunk) {
            $translations = $this->api->translate(array_values(array_map(HtmlPattern::encode(...), $chunk)), $target, $source);

            foreach (array_keys($chunk) as $position => $index) {
                $result[$index] = HtmlPattern::decode($translations[$position]->text, $patterns[$index]);
            }
        }

        return array_map(array_values(...), $result);
    }

    /**
     * @throws GoogleCloudExceptionInterface
     * @throws InvalidArgumentException
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        $target = $this->languages()->target($toLocale) ?? throw new UnexpectedTranslateDirectionException("Google does not translate into {$toLocale}.");
        $translation = $this->api->translate([HtmlPattern::encode($pattern)], $target)[0];

        return new Translated(
            $translation->detectedLanguage === '' ? '' : Languages::locale($translation->detectedLanguage),
            HtmlPattern::decode($translation->text, $pattern),
        );
    }

    /**
     * @throws GoogleCloudExceptionInterface
     * @throws InvalidArgumentException
     */
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        $languages = $this->languages();

        return $languages->target($toLocale) !== null && ($fromLocale === null || $languages->source($fromLocale) !== null);
    }

    /**
     * @throws GoogleCloudExceptionInterface
     * @throws InvalidArgumentException
     */
    public function languages(): Languages
    {
        if ($this->languages !== null) {
            return $this->languages;
        }

        $key = 'google-cloud-icu-i18n-translator.languages.' . $this->api->id();
        $cached = $this->cache?->get($key);

        if (!$cached instanceof Languages) {
            $cached = new Languages($this->api->languages());
            $this->cache?->set($key, $cached, $this->cacheTtl);
        }

        return $this->languages = $cached;
    }

    /**
     * @param array<int, array<string|Variable>> $patterns
     *
     * @return list<array<int, array<string|Variable>>>
     */
    private function chunks(array $patterns): array
    {
        $chunks = [];
        $chunk = [];
        $characters = 0;

        foreach ($patterns as $index => $pattern) {
            $size = mb_strlen(HtmlPattern::encode($pattern));

            if ($chunk !== [] && (count($chunk) === self::MAX_TEXTS || $characters + $size > self::MAX_CHARACTERS)) {
                $chunks[] = $chunk;
                $chunk = [];
                $characters = 0;
            }

            $chunk[$index] = $pattern;
            $characters += $size;
        }

        if ($chunk !== []) {
            $chunks[] = $chunk;
        }

        return $chunks;
    }
}
