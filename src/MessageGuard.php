<?php

declare(strict_types=1);

namespace SenderBounce;

use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Applied to every outgoing message by the Laravel and Symfony bridges:
 *
 * 1. recipients on the suppression list are removed; a message left without recipient is not sent at all;
 * 2. the signed Return-Path is computed for the remaining recipients, with the application reference given in the
 *    `X-Sender-Bounce-Tag` header (removed before sending), or the default tag.
 *
 * A message the person asked for right now (login link, address confirmation, account recovery) carries the
 * `X-Sender-Bounce-Bypass` header: it skips the suppression list, so a suppressed address can still be confirmed again.
 * It is signed as usual: if it bounces again, the address stays suppressed.
 */
final class MessageGuard
{
    /** Header through which the application tags a message (`n42`): the tag comes back with the refusal. */
    public const TAG_HEADER = 'X-Sender-Bounce-Tag';

    /** Header that lets a message reach suppressed recipients (any value; removed before sending). */
    public const BYPASS_HEADER = 'X-Sender-Bounce-Bypass';

    public function __construct(
        private readonly ReturnPath $returnPath,
        private readonly ?SuppressionList $suppressions = null,
    ) {}

    /**
     * Removes suppressed recipients.
     *
     * @return bool false when no recipient is left: the message must not be sent
     */
    public function filter(Email $email): bool
    {
        $all = self::addresses($email);
        $bypass = $email->getHeaders()->has(self::BYPASS_HEADER);
        $email->getHeaders()->remove(self::BYPASS_HEADER);
        if ($all === [] || $bypass || $this->suppressions === null) {
            return $all !== [];
        }
        $suppressed = array_flip(array_map('strtolower', $this->suppressions->suppressed(array_keys($all))));
        if ($suppressed === []) {
            return true;
        }
        $keep = static fn (array $addresses): array => array_values(array_filter($addresses, static fn (Address $a): bool => ! isset($suppressed[strtolower($a->getAddress())])));
        $to = $keep($email->getTo());
        $cc = $keep($email->getCc());
        $bcc = $keep($email->getBcc());
        if ($to === [] && $cc === [] && $bcc === []) {
            return false;
        }
        $email->to(...$to)->cc(...$cc)->bcc(...$bcc);

        return true;
    }

    /** Signed Return-Path for the message as it now stands; the tag header is removed. */
    public function returnPathFor(Email $email): string
    {
        $headers = $email->getHeaders();
        $tag = strtolower(trim((string) $headers->get(self::TAG_HEADER)?->getBodyAsString()));
        $headers->remove(self::TAG_HEADER);
        if (preg_match('/^[a-z0-9]{1,24}$/', $tag) !== 1) {
            $tag = ReturnPath::DEFAULT_TAG;
        }

        return $this->returnPath->for(array_keys(self::addresses($email)), $tag);
    }

    /** @return array<string, true> lowercase recipients */
    private static function addresses(Email $email): array
    {
        $addresses = [];
        foreach ([...$email->getTo(), ...$email->getCc(), ...$email->getBcc()] as $address) {
            $addresses[strtolower($address->getAddress())] = true;
        }

        return $addresses;
    }
}
