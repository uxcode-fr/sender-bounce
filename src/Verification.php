<?php

declare(strict_types=1);

namespace SenderBounce;

/** How far a notice is proven to come from one of our messages. */
enum Verification: string
{
    /** Signed for this very recipient: the notice cannot be forged for another address. */
    case Recipient = 'recipient';

    /** Signed for a message with several recipients: it is ours, but the recipient is not bound. */
    case Message = 'message';

    /** No code at all: sent before signing was in place, or the code was lost. */
    case Unsigned = 'unsigned';

    /** A code that does not verify: forged or altered. Never acted upon. */
    case Forged = 'forged';
}
