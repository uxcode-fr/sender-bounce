<?php

declare(strict_types=1);

namespace SenderBounce;

/**
 * Signed envelope sender (Return-Path): `<local>+<tag>-<signature>@<domain>`.
 *
 * The receiving server sends its rejection to this address. The tag says what was sent (an application reference such
 * as `n42`, or `m` by default) and the signature proves the notice comes from one of our messages. When the message has
 * a single recipient, the signature also covers that recipient: a forged notice for another address is refused, even by
 * someone who received one of our messages and copied its Return-Path.
 */
final class ReturnPath
{
    /** Tag used when the application gives no reference. */
    public const DEFAULT_TAG = 'm';

    /** Recipient part of the signature when the message has several recipients. */
    private const ANY_RECIPIENT = '*';

    public function __construct(
        private readonly string $localPart,
        private readonly string $domain,
        #[\SensitiveParameter] private readonly string $secret,
    ) {
        if (preg_match('/^[a-z0-9][a-z0-9._-]{0,31}$/', $localPart) !== 1) {
            throw new \InvalidArgumentException('The local part must be 1 to 32 lowercase letters, digits, dots, dashes or underscores.');
        }
        if ($domain === '' || $secret === '') {
            throw new \InvalidArgumentException('The domain and the secret are required.');
        }
    }

    /**
     * Address to use as envelope sender.
     *
     * @param  string  $tag  application reference, 1 to 24 lowercase letters or digits
     * @param  list<string>  $recipients  recipients of the message
     */
    public function for(array $recipients, string $tag = self::DEFAULT_TAG): string
    {
        if (preg_match('/^[a-z0-9]{1,24}$/', $tag) !== 1) {
            throw new \InvalidArgumentException('The tag must be 1 to 24 lowercase letters or digits.');
        }
        $bound = count($recipients) === 1 ? self::normalize($recipients[0]) : self::ANY_RECIPIENT;

        return "{$this->localPart}+{$tag}-{$this->signature($tag, $bound)}@{$this->domain}";
    }

    /**
     * Code found in a notice (its headers, or the headers of the original message it quotes).
     *
     * @return array{tag: string, signature: string}|null
     */
    public function find(string $text): ?array
    {
        $pattern = '/'.preg_quote($this->localPart, '/').'\+([a-z0-9]{1,24}+)-([0-9a-f]{16})@/i';
        if (preg_match($pattern, $text, $match) !== 1) {
            return null;
        }

        return ['tag' => strtolower($match[1]), 'signature' => strtolower($match[2])];
    }

    /** Whether the code was issued for this recipient (single-recipient message) or for several recipients. */
    public function verify(string $tag, string $signature, string $recipient): Verification
    {
        return match (true) {
            hash_equals($this->signature($tag, self::normalize($recipient)), $signature) => Verification::Recipient,
            hash_equals($this->signature($tag, self::ANY_RECIPIENT), $signature) => Verification::Message,
            default => Verification::Forged,
        };
    }

    private function signature(string $tag, string $recipient): string
    {
        return substr(hash_hmac('sha256', "sender-bounce|{$this->localPart}|{$tag}|{$recipient}", $this->secret), 0, 16);
    }

    private static function normalize(string $address): string
    {
        return strtolower(trim($address));
    }
}
