<?php

declare(strict_types=1);

namespace SenderBounce;

/**
 * A recipient refused by the receiving server, read from a delivery status notification (RFC 3464).
 *
 * Every field comes from outside: lengths are bounded and the diagnostic is cleaned before it reaches this object.
 */
final class Bounce
{
    public function __construct(
        /** Refused address, lowercase. */
        public readonly string $recipient,
        /** Enhanced status code (`5.1.1`), when given. */
        public readonly ?string $status,
        /** Message of the receiving server (`550 5.1.1 <a@b>: User unknown`), when given. */
        public readonly ?string $diagnostic,
        /** SMTP reply code read from the diagnostic (`550`), when given. */
        public readonly ?int $smtpCode,
        /** Application reference carried by the Return-Path (`n42`), or the default tag; null when unsigned. */
        public readonly ?string $tag,
        public readonly Verification $verification,
    ) {}

    /**
     * Permanent failures only reach the application (`Action: failed`): a `5.x.x` status, an unknown domain, or a
     * temporary failure given up after the queue lifetime (`4.x.x`, usually 5 days). All of them mean: stop sending.
     */
    public function isTemporaryGiveUp(): bool
    {
        return $this->status !== null && str_starts_with($this->status, '4.');
    }

    /** @return array{recipient: string, status: string|null, diagnostic: string|null, smtp_code: int|null, tag: string|null, verification: string} */
    public function toArray(): array
    {
        return [
            'recipient' => $this->recipient, 'status' => $this->status, 'diagnostic' => $this->diagnostic,
            'smtp_code' => $this->smtpCode, 'tag' => $this->tag, 'verification' => $this->verification->value,
        ];
    }
}
