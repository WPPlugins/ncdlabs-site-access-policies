<?php

declare(strict_types=1);

namespace WPAccessPolicyManager\Domain\Exception;

/**
 * Supported policy surface was exceeded (not an allow/deny outcome).
 */
final class UnsupportedPolicyConfigurationException extends \RuntimeException
{
}
