<?php

declare(strict_types=1);

namespace SenderBounce\Laravel;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\ServiceProvider;
use SenderBounce\BounceHandler;
use SenderBounce\BounceProcessor;
use SenderBounce\Maildir;
use SenderBounce\MessageGuard;
use SenderBounce\ReturnPath;
use SenderBounce\SuppressionList;

/**
 * Laravel bridge: signs the Return-Path of every message, drops suppressed recipients (when the application binds a
 * SuppressionList), and reads the notices with `php artisan sender-bounce:process`, which dispatches MailBounced (or
 * calls the application's BounceHandler when it binds one).
 */
final class SenderBounceServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/sender-bounce.php', 'sender-bounce');

        $this->app->singleton(ReturnPath::class, static function ($app): ReturnPath {
            $config = $app['config'];
            $secret = (string) ($config->get('sender-bounce.secret') ?: $config->get('app.key'));
            $domain = (string) $config->get('sender-bounce.domain');

            return new ReturnPath((string) $config->get('sender-bounce.local_part'), $domain, $secret);
        });
        $this->app->singleton(Maildir::class, static fn ($app): Maildir => new Maildir((string) $app['config']->get('sender-bounce.maildir')));
        $this->app->singleton(MessageGuard::class, static fn ($app): MessageGuard => new MessageGuard(
            $app->make(ReturnPath::class),
            $app->bound(SuppressionList::class) ? $app->make(SuppressionList::class) : null,
        ));
        $this->app->singleton(BounceProcessor::class, static fn ($app): BounceProcessor => new BounceProcessor(
            $app->make(ReturnPath::class),
            $app->make(Maildir::class),
            $app->bound(BounceHandler::class) ? $app->make(BounceHandler::class) : $app->make(EventBounceHandler::class),
            (bool) $app['config']->get('sender-bounce.accept_unsigned'),
            (int) $app['config']->get('sender-bounce.failed_days'),
            $app->make('log'),
        ));
    }

    public function boot(Dispatcher $events): void
    {
        $this->publishes([__DIR__.'/../../config/sender-bounce.php' => config_path('sender-bounce.php')], 'sender-bounce-config');
        if ($this->app->runningInConsole()) {
            $this->commands([ProcessBouncesCommand::class]);
        }
        if ($this->app['config']->get('sender-bounce.enabled') && $this->app['config']->get('sender-bounce.domain')) {
            $events->listen(MessageSending::class, GuardOutgoingMessage::class);
        }
    }
}
