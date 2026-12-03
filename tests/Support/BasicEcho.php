<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;

use function array_map;
use function is_array;
use function is_string;

/**
 * Answers of the Basic edition: each text sent, through a function.
 */
final class BasicEcho
{
    /**
     * @param Closure(string): string $translate
     *
     * @return callable(array<string, mixed>): array<mixed>
     */
    public static function of(Closure $translate, string $detected = ''): callable
    {
        return static function (array $body) use ($translate, $detected): array {
            $texts = is_array($body['q'] ?? null) ? $body['q'] : [];

            return ['data' => ['translations' => array_map(
                static fn (mixed $text): array => ['translatedText' => $translate(is_string($text) ? $text : '')] + ($detected === '' ? [] : ['detectedSourceLanguage' => $detected]),
                $texts,
            )]];
        };
    }
}
