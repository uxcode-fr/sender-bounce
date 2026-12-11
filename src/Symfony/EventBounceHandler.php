<?php

declare(strict_types=1);

namespace SenderBounce\Symfony;

use Psr\EventDispatcher\EventDispatcherInterface;
use SenderBounce\Bounce;
use SenderBounce\BounceHandler;

/** Default handler: dispatches MailBouncedEvent, synchronously (the notice is deleted once listeners have run). */
final class EventBounceHandler implements BounceHandler
{
    public function __construct(private readonly EventDispatcherInterface $events) {}

    public function handle(Bounce $bounce): void
    {
        $this->events->dispatch(new MailBouncedEvent($bounce));
    }
}
