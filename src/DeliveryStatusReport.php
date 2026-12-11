<?php

declare(strict_types=1);

namespace SenderBounce;

/**
 * Reads a delivery status notification (RFC 3464). The `message/delivery-status` part tells, for each recipient, what
 * happened to the message. Only refusals (`Action: failed`) are kept: a delay warning, an out-of-office reply or a human
 * answer has none. External input: the message is truncated and every field bounded.
 */
final class DeliveryStatusReport
{
    /** Bytes read from a notice: the useful part sits in the first kilobytes. */
    public const MAX_BYTES = 262144;

    private const MAX_RECIPIENTS = 10;

    /**
     * Refused recipients.
     *
     * @return list<array{recipient: string, status: string|null, diagnostic: string|null, smtp_code: int|null}>
     */
    public static function failures(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", substr($raw, 0, self::MAX_BYTES));
        if (preg_match('/^content-type:[ \t]*+message\/(?:global-)?delivery-status\b[^\n]*+(?:\n[ \t][^\n]*+)*+\n/im', $raw, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return [];
        }
        // Body of the part: after its headers, up to the next boundary.
        $body = substr($raw, $match[0][1] + strlen($match[0][0]));
        $start = str_starts_with($body, "\n") ? 0 : strpos($body, "\n\n");
        $body = $start === false ? '' : ltrim(substr($body, $start), "\n");
        $end = preg_match('/^--/m', $body, $boundary, PREG_OFFSET_CAPTURE) === 1 ? $boundary[0][1] : strlen($body);
        // Unfold continued lines, then one block per recipient.
        $body = preg_replace('/\n[ \t]++/', ' ', substr($body, 0, $end)) ?? '';

        $failures = [];
        foreach (preg_split('/\n[ \t]*+\n/', $body) ?: [] as $block) {
            $fields = self::fields($block);
            if (strtolower($fields['action'] ?? '') !== 'failed' || ! isset($fields['final-recipient'])) {
                continue;
            }
            $recipient = strtolower(trim(self::afterType($fields['final-recipient']), " <>\t"));
            if (strlen($recipient) > 254 || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }
            $diagnostic = isset($fields['diagnostic-code']) ? self::clean(self::afterType($fields['diagnostic-code'])) : '';
            $failures[] = [
                'recipient' => $recipient,
                'status' => preg_match('/^[245]\.\d{1,3}+\.\d{1,3}+/', $fields['status'] ?? '', $code) === 1 ? $code[0] : null,
                'diagnostic' => $diagnostic === '' ? null : $diagnostic,
                'smtp_code' => preg_match('/^([45]\d\d)\b/', $diagnostic, $smtp) === 1 ? (int) $smtp[1] : null,
            ];
            if (count($failures) >= self::MAX_RECIPIENTS) {
                break;
            }
        }

        return $failures;
    }

    /** @return array<string, string> fields of the block, lowercase names */
    private static function fields(string $block): array
    {
        $fields = [];
        foreach (explode("\n", $block) as $line) {
            if (preg_match('/^([a-z][a-z0-9-]{0,40}+):[ \t]*+(.*)$/i', $line, $field) === 1) {
                $fields[strtolower($field[1])] ??= $field[2];
            }
        }

        return $fields;
    }

    /** Value after its type (`rfc822; a@b.fr`, `smtp; 550 …`). */
    private static function afterType(string $value): string
    {
        $semicolon = strpos($value, ';');

        return trim($semicolon === false ? $value : substr($value, $semicolon + 1));
    }

    /** Text from a remote server: valid UTF-8, no control character, one line, truncated. */
    private static function clean(string $text): string
    {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $text = preg_replace('/[\x00-\x1F\x7F]++/u', ' ', $text) ?? '';

        return mb_substr(trim(preg_replace('/\s{2,}+/u', ' ', $text) ?? ''), 0, 300);
    }
}
