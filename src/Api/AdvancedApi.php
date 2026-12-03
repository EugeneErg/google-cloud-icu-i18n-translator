<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Api;

use EugeneErg\GoogleCloudIcuI18nTranslator\Auth\AccessTokenProviderInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\ProviderExceptionInterface;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;

use function count;
use function is_array;
use function is_bool;
use function is_string;
use function md5;
use function rtrim;
use function str_contains;

/**
 * Cloud Translation - Advanced (v3), with OAuth 2 tokens of a service account.
 *
 * The model is "general/nmt" (Google's default), "general/translation-llm" (its language model), or a
 * custom one; a short name is made a full one of the project and location. A glossary (its id, or its
 * full name) is applied to every request: take one of equivalent term sets that has your languages —
 * a language pair it lacks makes Google refuse, and the translator goes to the next provider.
 */
final readonly class AdvancedApi implements TranslationApiInterface
{
    private HttpJsonClient $http;

    private string $parent;

    private string $baseUrl;

    private string|null $model;

    private string|null $glossary;

    public function __construct(
        HttpJsonClient $http,
        private AccessTokenProviderInterface $credentials,
        string $projectId,
        string $location = 'global',
        string|null $model = null,
        string|null $glossary = null,
        private bool $glossaryIgnoresCase = false,
        string $baseUrl = 'https://translation.googleapis.com',
    ) {
        $this->http = $http->named('Google Cloud Translation');
        $this->parent = "projects/{$projectId}/locations/{$location}";
        $this->baseUrl = rtrim($baseUrl, '/') . '/v3/' . $this->parent;
        $this->model = $model === null || str_contains($model, '/models/') ? $model : "{$this->parent}/models/{$model}";
        $this->glossary = $glossary === null || str_contains($glossary, '/') ? $glossary : "{$this->parent}/glossaries/{$glossary}";
    }

    /**
     * With a glossary, its translations are taken.
     *
     * @throws ProviderExceptionInterface
     */
    public function translate(array $texts, string $target, string|null $source = null): array
    {
        $body = ['contents' => $texts, 'targetLanguageCode' => $target, 'mimeType' => 'text/html'];

        if ($source !== null) {
            $body['sourceLanguageCode'] = $source;
        }

        if ($this->model !== null) {
            $body['model'] = $this->model;
        }

        if ($this->glossary !== null) {
            $body['glossaryConfig'] = ['glossary' => $this->glossary, 'ignoreCase' => $this->glossaryIgnoresCase];
        }

        $answer = $this->http->post($this->baseUrl . ':translateText', $body, $this->headers());
        $translations = $answer[$this->glossary === null ? 'translations' : 'glossaryTranslations'] ?? null;

        if (!is_array($translations) || count($translations) !== count($texts)) {
            throw new InvalidResponseException('Google answered ' . (is_array($translations) ? count($translations) : 'no') . ' translations for ' . count($texts) . ' texts.');
        }

        $result = [];

        foreach ($translations as $translation) {
            $text = is_array($translation) ? $translation['translatedText'] ?? null : null;
            $detected = is_array($translation) ? $translation['detectedLanguageCode'] ?? '' : '';

            if (!is_string($text) || !is_string($detected)) {
                throw new InvalidResponseException('Google answered a translation without a text.');
            }

            $result[] = new TranslatedText($text, $detected);
        }

        return $result;
    }

    /**
     * The languages of the model, when one is given.
     *
     * @throws ProviderExceptionInterface
     */
    public function languages(): array
    {
        $url = $this->baseUrl . '/supportedLanguages' . ($this->model === null ? '' : '?model=' . rawurlencode($this->model));
        $languages = $this->http->get($url, $this->headers())['languages'] ?? null;
        $result = [];

        foreach (is_array($languages) ? $languages : throw new InvalidResponseException('Google answered no languages.') as $language) {
            $code = is_array($language) ? $language['languageCode'] ?? null : null;

            if (!is_array($language) || !is_string($code)) {
                throw new InvalidResponseException('Google answered a language without a code.');
            }

            $source = $language['supportSource'] ?? true;
            $target = $language['supportTarget'] ?? true;
            $result[] = new SupportedLanguage($code, !is_bool($source) || $source, !is_bool($target) || $target);
        }

        return $result;
    }

    public function id(): string
    {
        return 'advanced.' . md5($this->parent . '|' . $this->model);
    }

    /**
     * @return array<string, string>
     *
     * @throws ProviderExceptionInterface
     */
    private function headers(): array
    {
        return ['Authorization' => 'Bearer ' . $this->credentials->token()];
    }
}
