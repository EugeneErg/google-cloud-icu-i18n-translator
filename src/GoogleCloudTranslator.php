<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\TranslationApiInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Chunks;
use EugeneErg\HttpProviderIcuI18nTranslator\Cache\CachedValue;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\HtmlPlaceholders;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\Words;
use EugeneErg\IcuI18nTranslator\BatchTranslatorInterface;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function array_filter;
use function array_keys;
use function array_map;
use function array_values;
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
final readonly class GoogleCloudTranslator implements BatchTranslatorInterface
{
    private HtmlPlaceholders $markup;

    private Chunks $chunks;

    /**
     * @var CachedValue<Languages>
     */
    private CachedValue $languages;

    /**
     * @param int<1, max> $cacheTtl seconds the languages are kept in the cache
     */
    public function __construct(
        private TranslationApiInterface $api,
        CacheInterface|null $cache = null,
        int $cacheTtl = 86_400,
    ) {
        $this->markup = new HtmlPlaceholders();
        $this->chunks = new Chunks(128, 25_000);
        $this->languages = new CachedValue(Languages::class, 'google-cloud-icu-i18n-translator.languages.' . $api->id(), $cache, $cacheTtl);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(array $pattern, string $fromLocale, string $toLocale, string|null $context = null): array
    {
        return $this->translateBatch([array_values($pattern)], $fromLocale, $toLocale, $context)[0] ?? [];
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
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
        $encoded = array_map($this->markup->encode(...), array_filter($patterns, Words::in(...)));

        foreach ($this->chunks->split($encoded, mb_strlen(...)) as $chunk) {
            $translations = $this->api->translate(array_values($chunk), $target, $source);

            foreach (array_keys($chunk) as $position => $index) {
                $result[$index] = $this->markup->decode($translations[$position]->text, $patterns[$index]);
            }
        }

        return array_map(array_values(...), $result);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translateWithDetect(array $pattern, string $toLocale, string|null $context = null): Translated
    {
        $target = $this->languages()->target($toLocale) ?? throw new UnexpectedTranslateDirectionException("Google does not translate into {$toLocale}.");
        $translation = $this->api->translate([$this->markup->encode($pattern)], $target)[0];

        return new Translated(
            $translation->detectedLanguage === '' ? '' : Languages::locale($translation->detectedLanguage),
            $this->markup->decode($translation->text, $pattern),
        );
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     */
    public function canTranslate(string $toLocale, string|null $fromLocale = null): bool
    {
        $languages = $this->languages();

        return $languages->target($toLocale) !== null && ($fromLocale === null || $languages->source($fromLocale) !== null);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     */
    public function languages(): Languages
    {
        return $this->languages->get(fn (): Languages => new Languages($this->api->languages()));
    }
}
