<?php

declare(strict_types=1);

namespace SenderBounce;

/** What one pass over the Maildir did. */
final class ProcessResult
{
    /** Notices read (files). */
    public int $notices = 0;

    /** Refused recipients handed to the application. */
    public int $bounces = 0;

    /** Refusals ignored: forged code, or unsigned while unsigned notices are refused. */
    public int $ignored = 0;

    /** Notices that could not be processed, moved to `failed/`. */
    public int $setAside = 0;

    public function summary(): string
    {
        return "{$this->notices} notice(s), {$this->bounces} bounce(s), {$this->ignored} ignored, {$this->setAside} set aside.";
    }
}
