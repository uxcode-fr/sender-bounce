<?php

declare(strict_types=1);

namespace SenderBounce\Tests\Symfony;

use PHPUnit\Framework\TestCase;
use SenderBounce\ReturnPath;
use SenderBounce\SuppressionList;
use SenderBounce\Symfony\MailBouncedEvent;
use SenderBounce\Symfony\SenderBounceBundle;
use SenderBounce\Tests\Notices;
use SenderBounce\Verification;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Mailer\Event\SentMessageEvent;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class SymfonyBridgeTest extends TestCase
{
    private string $maildir;

    private Kernel $kernel;

    protected function setUp(): void
    {
        $this->maildir = Notices::maildir();
        $this->kernel = new TestKernel($this->maildir);
        $this->kernel->boot();
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        // The framework installs its own exception handler at boot.
        restore_exception_handler();
        Notices::remove($this->maildir);
        Notices::remove($this->kernel->getCacheDir());
    }

    public function test_messages_leave_with_a_signed_envelope_sender_and_suppressed_recipients_are_dropped(): void
    {
        $container = $this->kernel->getContainer();
        $sent = [];
        $container->get('event_dispatcher')->addListener(SentMessageEvent::class, static function (SentMessageEvent $event) use (&$sent): void {
            $sent[] = $event->getMessage();
        });
        $mailer = $container->get('test.mailer');
        $mailer->send((new Email)->from('noreply@example.com')->to('bob@example.com')->text('Hello'));
        $mailer->send((new Email)->from('noreply@example.com')->to('dead@example.com')->text('Hello'));

        self::assertCount(1, $sent);
        $returnPath = $container->get('test.return_path');
        $code = $returnPath->find($sent[0]->getEnvelope()->getSender()->getAddress());
        self::assertSame(Verification::Recipient, $returnPath->verify($code['tag'], $code['signature'], 'bob@example.com'));
    }

    public function test_the_command_dispatches_mail_bounced_event(): void
    {
        $container = $this->kernel->getContainer();
        $received = [];
        $container->get('event_dispatcher')->addListener(MailBouncedEvent::class, static function (MailBouncedEvent $event) use (&$received): void {
            $received[] = $event->bounce->recipient;
        });
        Notices::drop($this->maildir, Notices::postfix($container->get('test.return_path')->for(['bob@example.com']), 'bob@example.com'));

        $tester = new CommandTester((new Application($this->kernel))->find('sender-bounce:process'));

        self::assertSame(0, $tester->execute([]));
        self::assertSame(['bob@example.com'], $received);
    }
}

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(private readonly string $maildir)
    {
        parent::__construct('test', false);
    }

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle, new SenderBounceBundle];
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/sender-bounce-kernel-'.md5($this->maildir);
    }

    public function getLogDir(): string
    {
        return $this->getCacheDir().'/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['secret' => 'test', 'test' => true, 'mailer' => ['dsn' => 'null://null'], 'http_method_override' => false]);
        $container->extension('sender_bounce', [
            'domain' => 'bounces.example.com',
            'local_part' => 'bounces-app',
            'maildir' => $this->maildir,
            'suppression_list' => TestSuppressions::class,
        ]);
        $services = $container->services();
        $services->set(TestSuppressions::class);
        $services->alias('test.mailer', MailerInterface::class)->public();
        $services->alias('test.return_path', ReturnPath::class)->public();
    }
}

final class TestSuppressions implements SuppressionList
{
    public function suppressed(array $addresses): array
    {
        return array_values(array_intersect($addresses, ['dead@example.com']));
    }
}
