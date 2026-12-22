<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\BasicApi;
use EugeneErg\GoogleCloudIcuI18nTranslator\GoogleCloudTranslator;
use EugeneErg\GoogleCloudIcuI18nTranslator\Languages;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\SourceText;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationRequest;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\TranslationResult;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
use EugeneErg\IcuI18nTranslator\ValueObjects\Translated;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayCache;
use Tests\Support\BasicEcho;
use Tests\Support\FakeHttp;

use function array_fill;
use function count;
use function str_repeat;
use function str_replace;

/**
 * @internal
 */
final class GoogleCloudTranslatorTest extends TestCase
{
    private static function withLanguages(): FakeHttp
    {
        return (new FakeHttp())->json(['data' => ['languages' => [['language' => 'en'], ['language' => 'de'], ['language' => 'zh-TW'], ['language' => 'iw']]]]);
    }

    private static function translator(FakeHttp $http, ArrayCache|null $cache = null): GoogleCloudTranslator
    {
        $factory = new Psr17Factory();

        return new GoogleCloudTranslator(new BasicApi(new HttpJsonClient($http, $factory, $factory), 'k'), $cache, 3600);
    }

    /**
     * @param list<list<string|Variable>> $patterns
     */
    private static function request(array $patterns, string|null $fromLocale, string $toLocale, string|null $context = null): TranslationRequest
    {
        return new TranslationRequest(array_map(static fn (array $pattern): SourceText => new SourceText($pattern, $context), $patterns), $toLocale, $fromLocale);
    }

    /**
     * @return array<int, list<string|Variable>>
     */
    private static function patterns(TranslationResult $result): array
    {
        return array_map(static fn (Translated $translated): array => $translated->pattern, $result->translated);
    }

    #[Test]
    public function variablesSurviveTheTrip(): void
    {
        $http = self::withLanguages()->reply(BasicEcho::of(static fn (string $text): string => str_replace(['Hello', 'friends'], ['Hallo', 'Freunde'], $text)));

        $translated = self::translator($http)->translate(self::request([['Hello ', new Variable(0), ' & friends']], 'en_US', 'de_AT', 'a greeting'));

        $this->assertEquals([['Hallo ', new Variable(0), ' & Freunde']], self::patterns($translated));
        $this->assertSame(['q' => ['Hello <span translate="no">0</span> &amp; friends'], 'target' => 'de', 'format' => 'html', 'source' => 'en'], $http->body(1));
    }

    #[Test]
    public function textsWithoutWordsAreNotSent(): void
    {
        $http = self::withLanguages()->reply(BasicEcho::of(static fn (string $text): string => 'T:' . $text));

        $translated = self::translator($http)->translate(self::request([[new Variable(0), ' – 5'], ['Hi'], ['42']], 'en', 'de'));

        $this->assertEquals([[new Variable(0), ' – 5'], ['T:Hi'], ['42']], self::patterns($translated));
        $this->assertSame(['Hi'], $http->body(1)['q']);
    }

    #[Test]
    public function aBatchOfOnlyNumbersAsksNothing(): void
    {
        $http = self::withLanguages();

        $this->assertSame([['1'], []], self::patterns(self::translator($http)->translate(self::request([['1'], []], 'en', 'de'))));
        $this->assertCount(1, $http->requests);
    }

    #[Test]
    public function aBigBatchIsSplitIntoRequests(): void
    {
        $echo = BasicEcho::of(static fn (string $text): string => $text);
        $http = self::withLanguages()->reply($echo)->reply($echo)->reply($echo);

        $translated = self::translator($http)->translate(self::request([...array_fill(0, 129, ['word']), [str_repeat('a', 24_999)]], 'en', 'de'));

        $this->assertCount(130, $translated->translated);
        $this->assertSame([128, 1, 1], [count((array) $http->body(1)['q']), count((array) $http->body(2)['q']), count((array) $http->body(3)['q'])]);
    }

    #[Test]
    public function theSourceLanguageCanBeDetected(): void
    {
        $http = self::withLanguages()
            ->reply(BasicEcho::of(static fn (string $text): string => 'Hallo', 'iw'))
            ->reply(BasicEcho::of(static fn (string $text): string => 'Hallo'));
        $translator = self::translator($http);

        $first = $translator->translate(self::request([['Hello']], null, 'de'))->translated[0];
        $second = $translator->translate(self::request([['Hello']], null, 'de'))->translated[0];

        $this->assertSame(['he', ['Hallo']], [$first->locale, $first->pattern]);
        $this->assertNull($second->locale);
        $this->assertArrayNotHasKey('source', $http->body(1));
    }

    #[Test]
    public function theDirectionsComeFromTheLanguagesOfGoogle(): void
    {
        $translator = self::translator(self::withLanguages());

        $this->assertTrue($translator->canTranslate('de', 'en'));
        $this->assertTrue($translator->canTranslate('zh_TW'));
        $this->assertFalse($translator->canTranslate('tlh'));
        $this->assertFalse($translator->canTranslate('de', 'tlh'));
    }

    #[Test]
    public function anUnknownDirectionIsRefused(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translate(self::request([['Hi']], 'tlh', 'de'));
    }

    #[Test]
    public function anUnknownTargetIsRefusedWhenDetecting(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translate(self::request([['Hi']], null, 'tlh'));
    }

    #[Test]
    public function theLanguagesAreAskedOnceAndCachedPerEdition(): void
    {
        $cache = new ArrayCache();
        $http = self::withLanguages();

        self::translator($http, $cache)->canTranslate('de');
        self::translator($http, $cache)->canTranslate('de');
        $translator = self::translator($http, $cache);

        $this->assertSame($translator->languages(), $translator->languages());
        $this->assertCount(1, $http->requests);
        $this->assertInstanceOf(Languages::class, $cache->values['google-cloud-icu-i18n-translator.languages.basic']);
        $this->assertSame(3600, $cache->ttls['google-cloud-icu-i18n-translator.languages.basic']);
    }
}
