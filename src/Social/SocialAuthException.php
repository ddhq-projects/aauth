<?php

declare(strict_types=1);

namespace AAuth\Social;

use RuntimeException;

final class SocialAuthException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'aauth_social_failed',
        public readonly int $status = 400
    ) {
        parent::__construct($message);
    }
}
