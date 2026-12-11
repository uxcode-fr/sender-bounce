<?php

declare(strict_types=1);

namespace SenderBounce\Tests;

use PHPUnit\Framework\TestCase;
use SenderBounce\DeliveryStatusReport;

final class DeliveryStatusReportTest extends TestCase
{
    public function test_it_reads_a_refusal_with_its_folded_diagnostic(): void
    {
        $failures = DeliveryStatusReport::failures(Notices::postfix('bounces@example.com', 'Bob@Example.com'));

        self::assertSame([[
            'recipient' => 'bob@example.com',
            'status' => '5.1.1',
            'diagnostic' => '550 5.1.1 <Bob@Example.com>: Recipient address rejected: User unknown',
            'smtp_code' => 550,
        ]], $failures);
    }

    public function test_a_delay_warning_an_out_of_office_reply_or_a_bad_address_is_not_a_refusal(): void
    {
        self::assertSame([], DeliveryStatusReport::failures(Notices::postfix('bounces@example.com', 'bob@example.com', 'delayed', '4.4.1')));
        self::assertSame([], DeliveryStatusReport::failures("From: bob@example.com\nAuto-Submitted: auto-replied\n\nAway.\nAction: failed\nFinal-Recipient: rfc822; bob@example.com\n"));
        self::assertSame([], DeliveryStatusReport::failures(Notices::postfix('bounces@example.com', 'not-an-address')));
    }

    public function test_a_temporary_failure_given_up_still_counts(): void
    {
        $failures = DeliveryStatusReport::failures(Notices::postfix('bounces@example.com', 'bob@example.com', 'failed', '4.4.1'));

        self::assertSame('4.4.1', $failures[0]['status']);
    }
}
