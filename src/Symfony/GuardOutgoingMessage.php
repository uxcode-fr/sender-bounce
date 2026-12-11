<?php

declare(strict_types=1);

namespace SenderBounce\Symfony;

use SenderBounce\MessageGuard;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Before a message leaves (not when it is queued for Messenger): drops suppressed recipients, rejects a message left
 * without recipient, and sets the signed envelope sender.
 */
final class GuardOutgoingMessage implements EventSubscriberInterface
{
    public function __construct(private readonly MessageGuard $guard) {}

    public static function getSubscribedEvents(): array
    {
        // After the application's own listeners, which may still change the recipients.
        return [MessageEvent::class => ['onMessage', -256]];
    }

    public function onMessage(MessageEvent $event): void
    {
        $message = $event->getMessage();
        if ($event->isQueued() || ! $message instanceof Email) {
            return;
        }
        if (! $this->guard->filter($message)) {
            $event->reject();

            return;
        }
        $envelope = $event->getEnvelope();
        $envelope->setSender(new Address($this->guard->returnPathFor($message)));
        $envelope->setRecipients([...$message->getTo(), ...$message->getCc(), ...$message->getBcc()]);
    }
}
