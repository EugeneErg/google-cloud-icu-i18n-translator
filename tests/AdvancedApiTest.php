<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\AdvancedApi;
use EugeneErg\GoogleCloudIcuI18nTranslator\Auth\StaticAccessToken;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;

/**
 * @internal
 */
final class AdvancedApiTest extends TestCase
{
    private static function api(
        FakeHttp $http,
        string $location = 'global',
        string|null $model = null,
        string|null $glossary = null,
        bool $ignoreCase = false,
    ): AdvancedApi {
        $factory = new Psr17Factory();

        return new AdvancedApi(new HttpJsonClient($http, $factory, $factory), new StaticAccessToken('token'), 'p1', $location, $model, $glossary, $ignoreCase);
    }

    #[Test]
    public function translatesInTheProjectWithAToken(): void
    {
        $http = (new FakeHttp())->json(['translations' => [['translatedText' => 'Hallo', 'detectedLanguageCode' => 'en'], ['translatedText' => 'Welt']]]);

        $result = self::api($http)->translate(['Hello', 'World'], 'de');

        $this->assertSame('https://translation.googleapis.com/v3/projects/p1/locations/global:translateText', (string) $http->requests[0]->getUri());
        $this->assertSame('Bearer token', $http->requests[0]->getHeaderLine('Authorization'));
        $this->assertSame(['contents' => ['Hello', 'World'], 'targetLanguageCode' => 'de', 'mimeType' => 'text/html'], $http->body(0));
        $this->assertSame([['Hallo', 'en'], ['Welt', '']], [[$result[0]->text, $result[0]->detectedLanguage], [$result[1]->text, $result[1]->detectedLanguage]]);
    }

    #[Test]
    public function aModelAndAGlossaryAreNamedInFull(): void
    {
        $http = (new FakeHttp())->json(['translations' => [['translatedText' => 'raw']], 'glossaryTranslations' => [['translatedText' => 'Glossar']]]);

        $result = self::api($http, 'us-central1', 'general/translation-llm', 'terms', true)->translate(['Hello'], 'de', 'en');

        $this->assertSame([
            'contents' => ['Hello'],
            'targetLanguageCode' => 'de',
            'mimeType' => 'text/html',
            'sourceLanguageCode' => 'en',
            'model' => 'projects/p1/locations/us-central1/models/general/translation-llm',
            'glossaryConfig' => ['glossary' => 'projects/p1/locations/us-central1/glossaries/terms', 'ignoreCase' => true],
        ], $http->body(0));
        $this->assertSame('Glossar', $result[0]->text);
    }

    #[Test]
    public function fullNamesAreKept(): void
    {
        $http = (new FakeHttp())->json(['glossaryTranslations' => [['translatedText' => 'x']]]);

        self::api($http, 'global', 'projects/p2/locations/global/models/m', 'projects/p2/locations/global/glossaries/g')->translate(['Hello'], 'de');

        $this->assertSame('projects/p2/locations/global/models/m', $http->body(0)['model']);
        $this->assertSame(['glossary' => 'projects/p2/locations/global/glossaries/g', 'ignoreCase' => false], $http->body(0)['glossaryConfig']);
    }

    #[Test]
    public function languagesAreOfTheModel(): void
    {
        $http = (new FakeHttp())
            ->json(['languages' => [['languageCode' => 'en', 'supportSource' => true, 'supportTarget' => false], ['languageCode' => 'de']]])
            ->json(['languages' => []]);

        $languages = self::api($http, model: 'general/nmt')->languages();
        self::api($http)->languages();

        $this->assertSame(
            'https://translation.googleapis.com/v3/projects/p1/locations/global/supportedLanguages?model=projects%2Fp1%2Flocations%2Fglobal%2Fmodels%2Fgeneral%2Fnmt',
            (string) $http->requests[0]->getUri(),
        );
        $this->assertSame('https://translation.googleapis.com/v3/projects/p1/locations/global/supportedLanguages', (string) $http->requests[1]->getUri());
        $this->assertSame([['en', true, false], ['de', true, true]], [
            [$languages[0]->code, $languages[0]->source, $languages[0]->target],
            [$languages[1]->code, $languages[1]->source, $languages[1]->target],
        ]);
    }

    #[Test]
    public function theIdTellsProjectsAndModelsApart(): void
    {
        $http = new FakeHttp();

        $this->assertNotSame(self::api($http)->id(), self::api($http, model: 'general/translation-llm')->id());
        $this->assertSame(self::api($http)->id(), self::api($http)->id());
    }

    #[Test]
    public function anAnswerWithoutLanguagesIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Google answered no languages.'));

        self::api((new FakeHttp())->json([]))->languages();
    }

    #[Test]
    public function aLanguageWithoutACodeIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Google answered a language without a code.'));

        self::api((new FakeHttp())->json(['languages' => ['odd']]))->languages();
    }

    #[Test]
    public function asManyTranslationsAsTextsAreAnswered(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Google answered no translations for 1 texts.'));

        self::api((new FakeHttp())->json([]))->translate(['x'], 'de');
    }

    #[Test]
    public function aTranslationWithoutTextIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Google answered a translation without a text.'));

        self::api((new FakeHttp())->json(['translations' => [['detectedLanguageCode' => 'en']]]))->translate(['x'], 'de');
    }
}
