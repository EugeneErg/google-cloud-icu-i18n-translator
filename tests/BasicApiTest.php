<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\BasicApi;
use EugeneErg\HttpProviderIcuI18nTranslator\Exceptions\InvalidResponseException;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeHttp;

/**
 * @internal
 */
final class BasicApiTest extends TestCase
{
    /**
     * @param 'base'|'nmt'|null $model
     */
    private static function api(FakeHttp $http, string|null $model = null, string $baseUrl = 'https://translation.googleapis.com'): BasicApi
    {
        $factory = new Psr17Factory();

        return new BasicApi(new HttpJsonClient($http, $factory, $factory), 'secret', $model, $baseUrl);
    }

    #[Test]
    public function translatesWithTheKeyInAHeader(): void
    {
        $http = (new FakeHttp())->json(['data' => ['translations' => [['translatedText' => 'Hallo', 'detectedSourceLanguage' => 'en'], ['translatedText' => 'Welt']]]]);

        $result = self::api($http, 'nmt')->translate(['Hello', 'World'], 'de');

        $this->assertSame('https://translation.googleapis.com/language/translate/v2', (string) $http->requests[0]->getUri());
        $this->assertSame('secret', $http->requests[0]->getHeaderLine('X-Goog-Api-Key'));
        $this->assertSame(['q' => ['Hello', 'World'], 'target' => 'de', 'format' => 'html', 'model' => 'nmt'], $http->body(0));
        $this->assertSame([['Hallo', 'en'], ['Welt', '']], [[$result[0]->text, $result[0]->detectedLanguage], [$result[1]->text, $result[1]->detectedLanguage]]);
    }

    #[Test]
    public function aSourceIsSent(): void
    {
        $http = (new FakeHttp())->json(['data' => ['translations' => [['translatedText' => 'Hallo']]]]);

        self::api($http, baseUrl: 'http://proxy.test/')->translate(['Hello'], 'de', 'en');

        $this->assertSame('http://proxy.test/language/translate/v2', (string) $http->requests[0]->getUri());
        $this->assertSame(['q' => ['Hello'], 'target' => 'de', 'format' => 'html', 'source' => 'en'], $http->body(0));
    }

    #[Test]
    public function languagesAreBothWays(): void
    {
        $http = (new FakeHttp())->json(['data' => ['languages' => [['language' => 'en'], ['language' => 'zh-TW']]]]);

        $languages = self::api($http)->languages();

        $this->assertSame('https://translation.googleapis.com/language/translate/v2/languages', (string) $http->requests[0]->getUri());
        $this->assertSame(['en', 'zh-TW'], [$languages[0]->code, $languages[1]->code]);
        $this->assertTrue($languages[1]->source && $languages[1]->target);
        $this->assertSame('basic', self::api($http)->id());
    }

    #[Test]
    public function aLanguageWithoutACodeIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Google answered a language without a code.'));

        self::api((new FakeHttp())->json(['data' => ['languages' => [['name' => 'English']]]]))->languages();
    }

    #[Test]
    public function anAnswerWithoutDataIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Google answered no translations.'));

        self::api((new FakeHttp())->json(['data' => []]))->translate(['x'], 'de');
    }

    #[Test]
    public function asManyTranslationsAsTextsAreAnswered(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Google answered 1 translations for 2 texts.'));

        self::api((new FakeHttp())->json(['data' => ['translations' => [['translatedText' => 'a']]]]))->translate(['x', 'y'], 'de');
    }

    #[Test]
    public function aTranslationWithoutTextIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidResponseException('Google answered a translation without a text.'));

        self::api((new FakeHttp())->json(['data' => ['translations' => ['odd']]]))->translate(['x'], 'de');
    }
}
