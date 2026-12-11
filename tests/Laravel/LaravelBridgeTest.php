<?php

declare(strict_types=1);

namespace SenderBounce\Tests\Laravel;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Orchestra\Testbench\TestCase;
use SenderBounce\Laravel\MailBounced;
use SenderBounce\Laravel\SenderBounceServiceProvider;
use SenderBounce\MessageGuard;
use SenderBounce\ReturnPath;
use SenderBounce\SuppressionList;
use SenderBounce\Tests\Notices;
use SenderBounce\Verification;

final class LaravelBridgeTest extends TestCase
{
    private string $maildir;

    protected function getPackageProviders($app): array
    {
        return [SenderBounceServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $this->maildir = Notices::maildir();
        $app['config']->set('mail.default', 'array');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('sender-bounce.domain', 'bounces.example.com');
        $app['config']->set('sender-bounce.local_part', 'bounces-app');
        $app['config']->set('sender-bounce.maildir', $this->maildir);
        $app->bind(SuppressionList::class, static fn () => new class implements SuppressionList
        {
            public function suppressed(array $addresses): array
            {
                return array_values(array_intersect($addresses, ['dead@example.com']));
            }
        });
    }

    protected function tearDown(): void
    {
        Notices::remove($this->maildir);
        parent::tearDown();
    }

    /** @return list<\Illuminate\Mail\SentMessage> */
    private function sent(): array
    {
        return iterator_to_array($this->app->make('mailer')->getSymfonyTransport()->messages());
    }

    public function test_every_message_leaves_with_a_signed_envelope_sender_and_its_tag(): void
    {
        Mail::raw('Hello', static function ($message): void {
            $message->to('bob@example.com')->from('noreply@example.com');
            $message->getSymfonyMessage()->getHeaders()->addTextHeader(MessageGuard::TAG_HEADER, 'n42');
        });

        $sent = $this->sent()[0];
        $code = $this->app->make(ReturnPath::class)->find($sent->getEnvelope()->getSender()->getAddress());
        self::assertSame('n42', $code['tag']);
        self::assertSame(Verification::Recipient, $this->app->make(ReturnPath::class)->verify($code['tag'], $code['signature'], 'bob@example.com'));
        self::assertSame('noreply@example.com', $sent->getOriginalMessage()->getFrom()[0]->getAddress());
        self::assertFalse($sent->getOriginalMessage()->getHeaders()->has(MessageGuard::TAG_HEADER));
    }

    public function test_a_suppressed_address_receives_nothing(): void
    {
        Mail::raw('Hello', static fn ($message) => $message->to('dead@example.com')->from('noreply@example.com'));
        Mail::raw('Hello', static fn ($message) => $message->to('dead@example.com')->cc('bob@example.com')->from('noreply@example.com'));

        self::assertCount(1, $this->sent());
        self::assertSame(['bob@example.com'], array_map(static fn ($a) => $a->getAddress(), $this->sent()[0]->getEnvelope()->getRecipients()));
    }

    public function test_the_command_dispatches_mail_bounced_for_each_refusal(): void
    {
        Event::fake([MailBounced::class]);
        $returnPath = $this->app->make(ReturnPath::class)->for(['bob@example.com'], 'n42');
        Notices::drop($this->maildir, Notices::postfix($returnPath, 'bob@example.com'));

        $this->artisan('sender-bounce:process')->assertSuccessful();

        Event::assertDispatched(MailBounced::class, static fn (MailBounced $event) => $event->bounce->recipient === 'bob@example.com' && $event->bounce->tag === 'n42');
    }
}
