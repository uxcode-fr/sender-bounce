<?php

declare(strict_types=1);

namespace SenderBounce\Tests;

use PHPUnit\Framework\TestCase;
use SenderBounce\Bounce;
use SenderBounce\BounceHandler;
use SenderBounce\BounceProcessor;
use SenderBounce\Maildir;
use SenderBounce\ReturnPath;
use SenderBounce\Verification;

final class BounceProcessorTest extends TestCase
{
    private string $maildir;

    private ReturnPath $returnPath;

    /** @var \ArrayObject<int, Bounce> */
    private \ArrayObject $handled;

    protected function setUp(): void
    {
        $this->maildir = Notices::maildir();
        $this->handled = new \ArrayObject;
        $this->returnPath = new ReturnPath('bounces-app', 'bounces.example.com', 'secret');
    }

    protected function tearDown(): void
    {
        Notices::remove($this->maildir);
    }

    private function processor(bool $acceptUnsigned = true): BounceProcessor
    {
        $handler = new class($this->handled) implements BounceHandler
        {
            /** @param  \ArrayObject<int, Bounce>  $handled */
            public function __construct(private \ArrayObject $handled) {}

            public function handle(Bounce $bounce): void
            {
                $this->handled[] = $bounce;
            }
        };

        return new BounceProcessor($this->returnPath, new Maildir($this->maildir), $handler, $acceptUnsigned);
    }

    public function test_a_signed_refusal_reaches_the_application_and_the_notice_is_deleted(): void
    {
        $file = Notices::drop($this->maildir, Notices::postfix($this->returnPath->for(['bob@example.com'], 'n42'), 'bob@example.com'));

        $result = $this->processor()->process();

        self::assertSame(1, $result->bounces);
        self::assertSame(['bob@example.com', 'n42', Verification::Recipient, 550], [$this->handled[0]->recipient, $this->handled[0]->tag, $this->handled[0]->verification, $this->handled[0]->smtpCode]);
        self::assertFileDoesNotExist($file);
    }

    public function test_a_forged_notice_is_ignored_even_when_unsigned_notices_are_accepted(): void
    {
        // Return-Path copied from a message sent to someone else.
        Notices::drop($this->maildir, Notices::postfix($this->returnPath->for(['attacker@example.com']), 'victim@example.com'));

        $result = $this->processor()->process();

        self::assertSame([0, 1], [$result->bounces, $result->ignored]);
        self::assertCount(0, $this->handled);
    }

    public function test_an_unsigned_notice_is_accepted_only_when_allowed(): void
    {
        Notices::drop($this->maildir, Notices::postfix('bounces-app@bounces.example.com', 'bob@example.com'));
        self::assertSame(0, $this->processor(acceptUnsigned: false)->process()->bounces);

        Notices::drop($this->maildir, Notices::postfix('bounces-app@bounces.example.com', 'bob@example.com'));
        $this->processor()->process();
        self::assertSame(Verification::Unsigned, $this->handled[0]->verification);
        self::assertNull($this->handled[0]->tag);
    }

    public function test_a_notice_that_fails_is_set_aside_without_blocking_the_others(): void
    {
        mkdir($this->maildir.'/new/0-unreadable');
        mkdir($this->maildir.'/failed');
        touch($this->maildir.'/failed/old', time() - 8 * 86400);
        Notices::drop($this->maildir, Notices::postfix($this->returnPath->for(['bob@example.com']), 'bob@example.com'), '1-notice');

        $result = $this->processor()->process();

        self::assertSame([1, 1], [$result->bounces, $result->setAside]);
        self::assertDirectoryExists($this->maildir.'/failed/0-unreadable');
        self::assertFileDoesNotExist($this->maildir.'/failed/old');
    }
}
