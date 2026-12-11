<?php

declare(strict_types=1);

namespace SenderBounce;

/**
 * What the application does with a refused address: add it to its suppression list, mark an account, disable a
 * notification channel… The Laravel and Symfony bridges provide a handler that dispatches an event instead.
 */
interface BounceHandler
{
    public function handle(Bounce $bounce): void;
}
