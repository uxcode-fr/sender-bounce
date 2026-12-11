<?php

declare(strict_types=1);

namespace SenderBounce\Symfony;

use SenderBounce\Bounce;

/** An address was refused by the receiving server: add it to the suppression list, disable what sends to it. */
final class MailBouncedEvent
{
    public function __construct(public readonly Bounce $bounce) {}
}
