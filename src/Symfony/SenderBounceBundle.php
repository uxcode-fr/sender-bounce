<?php

declare(strict_types=1);

namespace SenderBounce\Symfony;

use SenderBounce\BounceProcessor;
use SenderBounce\Maildir;
use SenderBounce\MessageGuard;
use SenderBounce\ReturnPath;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Symfony bridge: signs the envelope sender of every message, drops suppressed recipients (when `suppression_list`
 * names the application's SenderBounce\SuppressionList service), and reads the notices with
 * `bin/console sender-bounce:process`, which dispatches MailBouncedEvent (or calls the BounceHandler service named by
 * `handler`).
 *
 * ```yaml
 * # config/packages/sender_bounce.yaml
 * sender_bounce:
 *     domain: bounces.example.com
 *     local_part: bounces-myapp
 *     suppression_list: App\Mail\Suppressions
 * ```
 */
final class SenderBounceBundle extends AbstractBundle
{
    protected string $extensionAlias = 'sender_bounce';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('enabled')->defaultTrue()->end()
                ->scalarNode('local_part')->defaultValue('bounces')->end()
                ->scalarNode('domain')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('secret')->defaultValue('%kernel.secret%')->end()
                ->scalarNode('maildir')->defaultValue('%kernel.project_dir%/var/mail/bounces')->end()
                ->booleanNode('accept_unsigned')->defaultTrue()->end()
                ->integerNode('failed_days')->defaultValue(7)->min(1)->end()
                ->scalarNode('suppression_list')->defaultNull()->info('Service id of the application\'s SuppressionList')->end()
                ->scalarNode('handler')->defaultNull()->info('Service id of the application\'s BounceHandler; MailBouncedEvent by default')->end()
            ->end();
    }

    /** @param  array{enabled: bool, local_part: string, domain: string, secret: string, maildir: string, accept_unsigned: bool, failed_days: int, suppression_list: string|null, handler: string|null}  $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $container->services();
        $services->set(ReturnPath::class)->args([$config['local_part'], $config['domain'], $config['secret']]);
        $services->set(Maildir::class)->args([$config['maildir']]);
        $services->set(EventBounceHandler::class)->autowire();
        $services->set(MessageGuard::class)->args([
            new Reference(ReturnPath::class),
            $config['suppression_list'] === null ? null : new Reference($config['suppression_list']),
        ]);
        $services->set(BounceProcessor::class)->args([
            new Reference(ReturnPath::class),
            new Reference(Maildir::class),
            new Reference($config['handler'] ?? EventBounceHandler::class),
            $config['accept_unsigned'],
            $config['failed_days'],
            new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE),
        ]);
        $services->set(ProcessBouncesCommand::class)->args([new Reference(BounceProcessor::class)])->tag('console.command');
        if ($config['enabled']) {
            $services->set(GuardOutgoingMessage::class)->args([new Reference(MessageGuard::class)])->tag('kernel.event_subscriber');
        }
    }
}
