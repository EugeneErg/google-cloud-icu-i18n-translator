<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\BasicApi;
use EugeneErg\GoogleCloudIcuI18nTranslator\GoogleCloudTranslator;
use EugeneErg\GoogleCloudIcuI18nTranslator\Languages;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\DataTransferObjects\Variable;
use EugeneErg\IcuI18nTranslator\Exceptions\UnexpectedTranslateDirectionException;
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

    #[Test]
    public function variablesSurviveTheTrip(): void
    {
        $http = self::withLanguages()->reply(BasicEcho::of(static fn (string $text): string => str_replace(['Hello', 'friends'], ['Hallo', 'Freunde'], $text)));

        $translated = self::translator($http)->translate(['Hello ', new Variable(0), ' & friends'], 'en_US', 'de_AT', 'a greeting');

        $this->assertEquals(['Hallo ', new Variable(0), ' & Freunde'], $translated);
        $this->assertSame(['q' => ['Hello <span translate="no">0</span> &amp; friends'], 'target' => 'de', 'format' => 'html', 'source' => 'en'], $http->body(1));
    }

    #[Test]
    public function textsWithoutWordsAreNotSent(): void
    {
        $http = self::withLanguages()->reply(BasicEcho::of(static fn (string $text): string => 'T:' . $text));

        $translated = self::translator($http)->translateBatch([[new Variable(0), ' – 5'], ['Hi'], ['42']], 'en', 'de');

        $this->assertEquals([[new Variable(0), ' – 5'], ['T:Hi'], ['42']], $translated);
        $this->assertSame(['Hi'], $http->body(1)['q']);
    }

    #[Test]
    public function aBatchOfOnlyNumbersAsksNothing(): void
    {
        $http = self::withLanguages();

        $this->assertSame([['1'], []], self::translator($http)->translateBatch([['1'], []], 'en', 'de'));
        $this->assertCount(1, $http->requests);
    }

    #[Test]
    public function aBigBatchIsSplitIntoRequests(): void
    {
        $echo = BasicEcho::of(static fn (string $text): string => $text);
        $http = self::withLanguages()->reply($echo)->reply($echo)->reply($echo);

        $translated = self::translator($http)->translateBatch([...array_fill(0, 129, ['word']), [str_repeat('a', 24_999)]], 'en', 'de');

        $this->assertCount(130, $translated);
        $this->assertSame([128, 1, 1], [count((array) $http->body(1)['q']), count((array) $http->body(2)['q']), count((array) $http->body(3)['q'])]);
    }

    #[Test]
    public function theSourceLanguageCanBeDetected(): void
    {
        $http = self::withLanguages()
            ->reply(BasicEcho::of(static fn (string $text): string => 'Hallo', 'iw'))
            ->reply(BasicEcho::of(static fn (string $text): string => 'Hallo'));
        $translator = self::translator($http);

        $first = $translator->translateWithDetect(['Hello'], 'de');
        $second = $translator->translateWithDetect(['Hello'], 'de');

        $this->assertSame(['he', ['Hallo']], [$first->locale, $first->pattern]);
        $this->assertSame('', $second->locale);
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

        self::translator(self::withLanguages())->translate(['Hi'], 'tlh', 'de');
    }

    #[Test]
    public function anUnknownTargetIsRefusedWhenDetecting(): void
    {
        $this->expectException(UnexpectedTranslateDirectionException::class);

        self::translator(self::withLanguages())->translateWithDetect(['Hi'], 'tlh');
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
