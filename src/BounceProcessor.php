<?php

declare(strict_types=1);

namespace SenderBounce;

use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Reads the notices of the Maildir and hands every proven refusal to the application.
 *
 * - A notice whose code does not verify is forged: ignored, whatever it says.
 * - A notice without any code (sent before signing was in place) is accepted only when `acceptUnsigned` is on, which
 *   is safe while the Maildir is fed by the local Postfix alone (no MX for the bounce domain).
 * - Each notice is isolated: one that fails is set aside in `failed/` and never blocks the others.
 */
final class BounceProcessor
{
    public function __construct(
        private readonly ReturnPath $returnPath,
        private readonly Maildir $maildir,
        private readonly BounceHandler $handler,
        private readonly bool $acceptUnsigned = true,
        private readonly int $failedDays = 7,
        private readonly LoggerInterface $logger = new NullLogger,
    ) {}

    public function process(int $limit = 500): ProcessResult
    {
        $result = new ProcessResult;
        foreach ($this->maildir->waiting($limit) as $file) {
            $result->notices++;
            try {
                $raw = $this->maildir->read($file);
                $code = $this->returnPath->find($raw);
                foreach (DeliveryStatusReport::failures($raw) as $failure) {
                    $verification = $code === null ? Verification::Unsigned : $this->returnPath->verify($code['tag'], $code['signature'], $failure['recipient']);
                    if ($verification === Verification::Forged || ($verification === Verification::Unsigned && ! $this->acceptUnsigned)) {
                        $result->ignored++;
                        $this->logger->warning('[SenderBounce.Process] notice_ignored', ['file' => basename($file), 'verification' => $verification->value]);

                        continue;
                    }
                    $this->handler->handle(new Bounce($failure['recipient'], $failure['status'], $failure['diagnostic'], $failure['smtp_code'], $code['tag'] ?? null, $verification));
                    $result->bounces++;
                }
                $this->maildir->delete($file);
            } catch (\Throwable $e) {
                $result->setAside++;
                $this->logger->warning('[SenderBounce.Process] notice_set_aside', ['file' => basename($file), 'exception' => $e::class, 'message' => mb_substr($e->getMessage(), 0, 200)]);
                $this->maildir->setAside($file);
            }
        }
        $this->maildir->purgeFailed($this->failedDays);

        return $result;
    }
}
