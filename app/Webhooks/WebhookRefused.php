<?php

namespace App\Webhooks;

use RuntimeException;

class WebhookRefused extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }
}
