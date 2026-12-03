<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Api;

use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\TransportException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use SensitiveParameter;

use function count;
use function is_array;
use function is_string;
use function rtrim;

/**
 * Cloud Translation - Basic (v2), with an API key. The key goes in a header, never in the URL.
 */
final readonly class BasicApi implements TranslationApiInterface
{
    private HttpJsonClient $http;

    private string $baseUrl;

    /**
     * @param 'base'|'nmt'|null $model "nmt" (the default of Google) or "base"
     */
    public function __construct(
        HttpJsonClient $http,
        #[SensitiveParameter]
        private string $apiKey,
        private string|null $model = null,
        string $baseUrl = 'https://translation.googleapis.com',
    ) {
        $this->http = $http->named('Google Cloud Translation');
        $this->baseUrl = rtrim($baseUrl, '/') . '/language/translate/v2';
    }

    /**
     * @param array<mixed> $answer
     *
     * @return array<mixed>
     *
     * @throws InvalidResponseException
     */
    private static function data(array $answer, string $key): array
    {
        $data = $answer['data'] ?? null;
        $list = is_array($data) ? $data[$key] ?? null : null;

        return is_array($list) ? $list : throw new InvalidResponseException("Google answered no {$key}.");
    }

    /**
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function translate(array $texts, string $target, string|null $source = null): array
    {
        $body = ['q' => $texts, 'target' => $target, 'format' => 'html'];

        if ($source !== null) {
            $body['source'] = $source;
        }

        if ($this->model !== null) {
            $body['model'] = $this->model;
        }

        $translations = self::data($this->http->post($this->baseUrl, $body, $this->headers()), 'translations');

        if (count($translations) !== count($texts)) {
            throw new InvalidResponseException('Google answered ' . count($translations) . ' translations for ' . count($texts) . ' texts.');
        }

        $result = [];

        foreach ($translations as $translation) {
            $text = is_array($translation) ? $translation['translatedText'] ?? null : null;
            $detected = is_array($translation) ? $translation['detectedSourceLanguage'] ?? '' : '';

            if (!is_string($text) || !is_string($detected)) {
                throw new InvalidResponseException('Google answered a translation without a text.');
            }

            $result[] = new TranslatedText($text, $detected);
        }

        return $result;
    }

    /**
     * Every language of the Basic edition is a source and a target.
     *
     * @throws InvalidResponseException
     * @throws TransportException
     */
    public function languages(): array
    {
        $result = [];

        foreach (self::data($this->http->get($this->baseUrl . '/languages', $this->headers()), 'languages') as $language) {
            $code = is_array($language) ? $language['language'] ?? null : null;
            $result[] = new SupportedLanguage(is_string($code) ? $code : throw new InvalidResponseException('Google answered a language without a code.'));
        }

        return $result;
    }

    public function id(): string
    {
        return 'basic';
    }

    /**
     * @return array<string, string>
     */
    private function headers(): array
    {
        return ['X-Goog-Api-Key' => $this->apiKey];
    }
}
