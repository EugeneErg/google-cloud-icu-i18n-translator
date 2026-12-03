<?php

declare(strict_types=1);

namespace Tests;

use EugeneErg\GoogleCloudIcuI18nTranslator\Api\SupportedLanguage;
use EugeneErg\GoogleCloudIcuI18nTranslator\Languages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
final class LanguagesTest extends TestCase
{
    private static function languages(): Languages
    {
        return new Languages([
            new SupportedLanguage('de'),
            new SupportedLanguage('pt'),
            new SupportedLanguage('pt-PT'),
            new SupportedLanguage('mni-Mtei'),
            new SupportedLanguage('mni'),
            new SupportedLanguage('zh-CN'),
            new SupportedLanguage('zh-TW'),
            new SupportedLanguage('iw'),
            new SupportedLanguage('la', target: false),
        ]);
    }

    #[Test]
    #[DataProvider('provideATargetIsTheClosestCodeCases')]
    public function aTargetIsTheClosestCode(string $locale, string|null $code): void
    {
        $this->assertSame($code, self::languages()->target($locale));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function provideATargetIsTheClosestCodeCases(): iterable
    {
        yield 'plain' => ['de_DE', 'de'];

        yield 'by region' => ['pt_PT', 'pt-PT'];

        yield 'by region, lacking' => ['pt_BR', 'pt'];

        yield 'by script' => ['mni_Mtei', 'mni-Mtei'];

        yield 'traditional by script' => ['zh_Hant', 'zh-TW'];

        yield 'traditional by region' => ['zh_HK', 'zh-TW'];

        yield 'simplified' => ['zh', 'zh-CN'];

        yield 'an old code' => ['he', 'iw'];

        yield 'unknown' => ['tlh', null];
    }

    #[Test]
    public function aLanguageOnlyForOneSideIsOnlyThere(): void
    {
        $this->assertSame('la', self::languages()->source('la'));
        $this->assertNull(self::languages()->target('la'));
        $this->assertCount(9, self::languages()->all());
    }

    #[Test]
    public function codesBecomeLocales(): void
    {
        $this->assertSame('zh_TW', Languages::locale('zh-TW'));
        $this->assertSame('he', Languages::locale('iw'));
        $this->assertSame('en', Languages::locale('en'));
    }
}
