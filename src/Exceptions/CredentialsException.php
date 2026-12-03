<?php

declare(strict_types=1);

namespace EugeneErg\GoogleCloudIcuI18nTranslator\Exceptions;

use RuntimeException;

/**
 * A service account key that cannot be read or used to sign.
 */
final class CredentialsException extends RuntimeException implements GoogleCloudExceptionInterface
{
}
