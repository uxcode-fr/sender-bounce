<?php

declare(strict_types=1);

namespace SenderBounce;

/**
 * Addresses the application no longer sends to. The storage belongs to the application (a table, a column on its
 * users…); the bridges ask it before every message and drop suppressed recipients.
 *
 * An address leaves the list only through an explicit action of the application: the address is confirmed again
 * (verification link) or an administrator lifts it. Never on its own after some time.
 */
interface SuppressionList
{
    /**
     * Suppressed addresses among these.
     *
     * @param  list<string>  $addresses  lowercase
     * @return list<string> lowercase
     */
    public function suppressed(array $addresses): array;
}
