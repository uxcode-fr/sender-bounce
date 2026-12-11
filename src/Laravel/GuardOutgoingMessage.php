<?php

declare(strict_types=1);

namespace SenderBounce\Laravel;

use Illuminate\Mail\Events\MessageSending;
use SenderBounce\MessageGuard;

/**
 * Listener of MessageSending: drops suppressed recipients (false cancels a message left without recipient), then sets
 * the signed Return-Path. Laravel derives the envelope sender from it, unless the message has a Sender header.
 */
final class GuardOutgoingMessage
{
    public function __construct(private readonly MessageGuard $guard) {}

    public function handle(MessageSending $event): ?bool
    {
        if (! $this->guard->filter($event->message)) {
            return false;
        }
        $event->message->returnPath($this->guard->returnPathFor($event->message));

        return null;
    }
}
