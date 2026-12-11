<?php

declare(strict_types=1);

namespace SenderBounce\Laravel;

use Illuminate\Contracts\Events\Dispatcher;
use SenderBounce\Bounce;
use SenderBounce\BounceHandler;

/** Default handler: dispatches MailBounced, synchronously (the notice is deleted once listeners have run). */
final class EventBounceHandler implements BounceHandler
{
    public function __construct(private readonly Dispatcher $events) {}

    public function handle(Bounce $bounce): void
    {
        $this->events->dispatch(new MailBounced($bounce));
    }
}
