<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\BasicApi;
use EugeneErg\GoogleCloudIcuI18nTranslator\GoogleCloudTranslator;
use EugeneErg\HttpProviderIcuI18nTranslator\Http\HttpJsonClient;
use EugeneErg\IcuI18nTranslator\Testing\InMemoryTranslator;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\BasicEcho;
use Tests\Support\FakeHttp;

use function str_replace;

/**
 * Google behind the translator of eugene-erg/icu-i18n-translator.
 *
 * @internal
 */
final class WithTheTranslatorTest extends TestCase
{
    private static function languages(): FakeHttp
    {
        return (new FakeHttp())->json(['data' => ['languages' => [['language' => 'en'], ['language' => 'de']]]]);
    }

    private static function google(FakeHttp $http): GoogleCloudTranslator
    {
        $factory = new Psr17Factory();

        return new GoogleCloudTranslator(new BasicApi(new HttpJsonClient($http, $factory, $factory), 'k'));
    }

    #[Test]
    public function anArgumentKeepsItsPlace(): void
    {
        $http = self::languages()->reply(BasicEcho::of(static fn (string $text): string => str_replace('Hello, ', 'Hallo, ', $text)));

        $translator = (new InMemoryTranslator(providers: [self::google($http)]))->translator;

        $this->assertSame('Hallo, Ann!', $translator->translateMessage('Hello, {name}!', ['name' => 'Ann'], 'de', 'en'));
        $this->assertSame(['q' => ['Hello, <span translate="no">0</span>!']], array_intersect_key($http->body(1), ['q' => true]));
    }

    #[Test]
    public function aLostPlaceholderGoesToTheNextProvider(): void
    {
        $http = self::languages()->reply(BasicEcho::of(static fn (string $text): string => 'Hallo!'));

        $translator = (new InMemoryTranslator(dictionary: ['Hello, ' => 'Servus, '], providers: [self::google($http)]))->translator;

        $this->assertSame('Servus, Ann!', $translator->translateMessage('Hello, {name}!', ['name' => 'Ann'], 'de', 'en'));
    }
}
