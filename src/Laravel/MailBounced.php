<?php

declare(strict_types=1);

namespace SenderBounce\Laravel;

use SenderBounce\Bounce;

/** An address was refused by the receiving server: add it to the suppression list, disable what sends to it. */
final class MailBounced
{
    public function __construct(public readonly Bounce $bounce) {}
}
