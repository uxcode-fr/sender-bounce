<?php

declare(strict_types=1);

namespace SenderBounce\Laravel;

use Illuminate\Console\Command;
use SenderBounce\BounceProcessor;

/** Reads the notices of the Maildir. Schedule it every minute. */
final class ProcessBouncesCommand extends Command
{
    protected $signature = 'sender-bounce:process {--limit=500 : Notices read at most}';

    protected $description = 'Reads delivery status notifications and hands refused addresses to the application';

    public function handle(BounceProcessor $processor): int
    {
        $this->line($processor->process(max(1, min((int) $this->option('limit'), 5000)))->summary());

        return self::SUCCESS;
    }
}
