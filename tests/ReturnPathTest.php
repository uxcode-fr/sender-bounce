<?php

declare(strict_types=1);

namespace SenderBounce\Tests;

use PHPUnit\Framework\TestCase;
use SenderBounce\ReturnPath;
use SenderBounce\Verification;

final class ReturnPathTest extends TestCase
{
    private ReturnPath $returnPath;

    protected function setUp(): void
    {
        $this->returnPath = new ReturnPath('bounces-app', 'bounces.example.com', 'secret');
    }

    public function test_a_single_recipient_code_proves_the_notice_for_that_recipient_only(): void
    {
        $address = $this->returnPath->for(['Bob@Example.com'], 'n42');
        $code = $this->returnPath->find("To: {$address}");

        self::assertMatchesRegularExpression('/^bounces-app\+n42-[0-9a-f]{16}@bounces\.example\.com$/', $address);
        self::assertSame('n42', $code['tag']);
        self::assertSame(Verification::Recipient, $this->returnPath->verify($code['tag'], $code['signature'], 'bob@example.com'));
        // Someone who received the message cannot reuse its Return-Path to have another address suppressed.
        self::assertSame(Verification::Forged, $this->returnPath->verify($code['tag'], $code['signature'], 'victim@example.com'));
    }

    public function test_a_message_with_several_recipients_is_proven_but_not_bound_to_one(): void
    {
        $code = $this->returnPath->find($this->returnPath->for(['a@example.com', 'b@example.com']));

        self::assertSame(Verification::Message, $this->returnPath->verify($code['tag'], $code['signature'], 'b@example.com'));
    }

    public function test_a_code_signed_by_another_application_or_altered_is_forged(): void
    {
        $other = new ReturnPath('bounces-app', 'bounces.example.com', 'other secret');
        $code = $this->returnPath->find($other->for(['bob@example.com']));

        self::assertSame(Verification::Forged, $this->returnPath->verify($code['tag'], $code['signature'], 'bob@example.com'));
        self::assertSame(Verification::Forged, $this->returnPath->verify('n43', $this->returnPath->find($this->returnPath->for(['bob@example.com'], 'n42'))['signature'], 'bob@example.com'));
    }

    public function test_another_application_local_part_is_not_read(): void
    {
        $other = new ReturnPath('bounces-other', 'bounces.example.com', 'secret');

        self::assertNull($this->returnPath->find($other->for(['bob@example.com'])));
    }

    public function test_it_refuses_a_tag_or_local_part_out_of_bounds(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->returnPath->for(['bob@example.com'], 'N-42');
    }
}
