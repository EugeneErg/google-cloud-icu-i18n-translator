<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\TranslatedText;
use EugeneErg\GoogleCloudIcuI18nTranslator\Api\TranslationApiInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Answer;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Chunks;
use EugeneErg\HttpProviderIcuI18nTranslator\Batch\Requests;
use EugeneErg\HttpProviderIcuI18nTranslator\Cache\CachedValue;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Markup\HtmlPlaceholders;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\TranslatorInterface;
use Psr\SimpleCache\CacheInterface;
use Psr\SimpleCache\InvalidArgumentException;

use function mb_strlen;

/**
 * Google Cloud Translation as a provider of eugene-erg/icu-i18n-translator, through the Basic (an API
 * key) or the Advanced edition (a service account).
 *
 * Variables travel as HTML Google leaves untranslated. Google takes no context: a message's context is not
 * sent. Texts without words are not sent. A request is split into requests of at most 128 texts and 25,000
 * characters (Google takes 30,000).
 *
 * The languages are asked once per object, and once per cache TTL when a cache is given.
 */
final readonly class GoogleCloudTranslator implements TranslatorInterface
{
    private Requests $requests;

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
        $this->requests = new Requests(new HtmlPlaceholders(), new Chunks(128, 25_000), mb_strlen(...));
        $this->languages = new CachedValue(Languages::class, 'google-cloud-icu-i18n-translator.languages.' . $api->id(), $cache, $cacheTtl);
    }

    /**
     * @throws InvalidArgumentException
     * @throws ProviderExceptionInterface
     * @throws UnexpectedTranslateDirectionException
     */
    public function translate(TranslationRequest $request): TranslationResult
    {
        $languages = $this->languages();
        $source = $request->fromLocale === null ? null : $languages->source($request->fromLocale);
        $target = $languages->target($request->toLocale);

        if ($target === null || ($source === null && $request->fromLocale !== null)) {
            throw new UnexpectedTranslateDirectionException('Google does not translate ' . ($request->fromLocale === null ? '' : $request->fromLocale . ' ') . 'into ' . $request->toLocale . '.');
        }

        return $this->requests->translate($request, fn (array $texts): array => array_map(
            static fn (TranslatedText $translation): Answer => new Answer($translation->text, $translation->detectedLanguage === '' ? null : Languages::locale($translation->detectedLanguage)),
            $this->api->translate($texts, $target, $source),
        ));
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
