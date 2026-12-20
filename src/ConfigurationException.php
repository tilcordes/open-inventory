<?php

declare(strict_types=1);

namespace OpenInventory;

use RuntimeException;

/**
 * A problem with the installation (permissions, database settings, missing
 * PHP extensions). The message is safe to show to visitors; technical details
 * are only written to the log.
 */
final class ConfigurationException extends RuntimeException
{
    public function __construct(string $message, public readonly string $detail = '')
    {
        parent::__construct($message);
    }
}
