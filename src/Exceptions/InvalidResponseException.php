<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * Google answered something this package does not understand.
 */
final class InvalidResponseException extends RuntimeException implements GoogleCloudExceptionInterface
{
}
