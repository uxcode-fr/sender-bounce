<?php

declare(strict_types=1);

namespace SenderBounce\Symfony;

use SenderBounce\BounceProcessor;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Reads the notices of the Maildir. Schedule it every minute. */
#[AsCommand(name: 'sender-bounce:process', description: 'Reads delivery status notifications and hands refused addresses to the application')]
final class ProcessBouncesCommand extends Command
{
    public function __construct(private readonly BounceProcessor $processor)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Notices read at most', '500');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln($this->processor->process(max(1, min((int) $input->getOption('limit'), 5000)))->summary());

        return Command::SUCCESS;
    }
}
