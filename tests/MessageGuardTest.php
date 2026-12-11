<?php

declare(strict_types=1);

namespace SenderBounce\Tests;

use PHPUnit\Framework\TestCase;
use SenderBounce\MessageGuard;
use SenderBounce\ReturnPath;
use SenderBounce\SuppressionList;
use SenderBounce\Verification;
use Symfony\Component\Mime\Email;

final class MessageGuardTest extends TestCase
{
    private ReturnPath $returnPath;

    private MessageGuard $guard;

    protected function setUp(): void
    {
        $this->returnPath = new ReturnPath('bounces-app', 'bounces.example.com', 'secret');
        $suppressions = new class implements SuppressionList
        {
            public function suppressed(array $addresses): array
            {
                return array_values(array_intersect($addresses, ['dead@example.com']));
            }
        };
        $this->guard = new MessageGuard($this->returnPath, $suppressions);
    }

    public function test_suppressed_recipients_are_removed_and_the_return_path_signed_for_the_others(): void
    {
        $email = (new Email)->to('Dead@Example.com', 'bob@example.com')->bcc('dead@example.com');
        $email->getHeaders()->addTextHeader(MessageGuard::TAG_HEADER, 'n42');

        self::assertTrue($this->guard->filter($email));
        $returnPath = $this->guard->returnPathFor($email);

        self::assertSame(['bob@example.com'], array_map(static fn ($a) => $a->getAddress(), $email->getTo()));
        self::assertSame([], $email->getBcc());
        self::assertFalse($email->getHeaders()->has(MessageGuard::TAG_HEADER));
        $code = $this->returnPath->find($returnPath);
        self::assertSame('n42', $code['tag']);
        self::assertSame(Verification::Recipient, $this->returnPath->verify($code['tag'], $code['signature'], 'bob@example.com'));
    }

    public function test_a_message_left_without_recipient_is_not_sent(): void
    {
        self::assertFalse($this->guard->filter((new Email)->to('dead@example.com')));
    }

    public function test_a_message_asked_for_by_the_person_reaches_a_suppressed_address(): void
    {
        $email = (new Email)->to('dead@example.com');
        $email->getHeaders()->addTextHeader(MessageGuard::BYPASS_HEADER, '1');

        self::assertTrue($this->guard->filter($email));
        self::assertSame(['dead@example.com'], array_map(static fn ($a) => $a->getAddress(), $email->getTo()));
        self::assertFalse($email->getHeaders()->has(MessageGuard::BYPASS_HEADER));
    }

    public function test_an_invalid_tag_falls_back_to_the_default_one(): void
    {
        $email = (new Email)->to('bob@example.com');
        $email->getHeaders()->addTextHeader(MessageGuard::TAG_HEADER, '../etc');

        self::assertSame('m', $this->returnPath->find($this->guard->returnPathFor($email))['tag']);
    }
}
