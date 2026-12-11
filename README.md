# Sender Bounce

Stop sending to addresses that bounce. Every refusal costs reputation: mailbox providers watch the share of messages sent to addresses that do not exist, and a server that keeps hitting dead addresses ends up in spam.

Your application hands its messages to the local Postfix, which accepts them at once: the application believes they were delivered. The refusal of the receiving server comes later, as a delivery status notification sent to the envelope sender. Sender Bounce closes that loop, without any third-party sending service:

1. **Every message leaves with a signed envelope sender** (`Return-Path`): `bounces-myapp+n42-3f9c…@bounces.example.com`. The `From` header does not change.
2. **Postfix drops the notices in a Maildir owned by the application** (one Postfix alias per application, so several applications can share a server).
3. **`sender-bounce:process`** reads them every minute and hands each proven refusal to the application (an event by default).
4. **Before every message, suppressed recipients are removed**; a message left without recipient is not sent.

The storage of the suppression list belongs to your application (a table, a column on users…): you implement one interface.

Works with **Laravel** (12 or later) and **Symfony** (6.4 or later). PHP 8.2 or later.

## Why the notice cannot be forged

The signature covers the tag and, when the message has a single recipient, that recipient. Someone who received one of your messages can copy its `Return-Path`, but cannot use it to have another address suppressed. A notice whose code does not verify is ignored. A notice without any code (sent before installation) is accepted by default, which is safe while only the local Postfix writes into the Maildir; turn `accept_unsigned` off once your bounce domain receives mail from the internet.

## Installation

```bash
composer require uxcode-fr/sender-bounce
```

### Laravel

The service provider is discovered automatically. Configure it in `.env`:

```dotenv
SENDER_BOUNCE_DOMAIN=bounces.example.com
SENDER_BOUNCE_LOCAL_PART=bounces-myapp
# SENDER_BOUNCE_MAILDIR=/path/to/shared/storage/mail/bounces   (storage/mail/bounces by default)
```

Bind your suppression list and listen to refusals:

```php
// AppServiceProvider::register()
$this->app->bind(\SenderBounce\SuppressionList::class, \App\Mail\Suppressions::class);

// A listener
use SenderBounce\Laravel\MailBounced;

Event::listen(function (MailBounced $event) {
    Suppression::firstOrCreate(['address' => $event->bounce->recipient], ['reason' => $event->bounce->diagnostic]);
});
```

Schedule the command:

```php
Schedule::command('sender-bounce:process')->everyMinute()->withoutOverlapping(10);
```

Tag a message to know which one bounced (the tag comes back as `$event->bounce->tag`):

```php
public function headers(): Headers
{
    return new Headers(text: [\SenderBounce\MessageGuard::TAG_HEADER => 'n'.$this->notification->id]);
}
```

A message the person asked for right now (login link, address confirmation, account recovery) must reach them even if their address is suppressed, otherwise they could never confirm it again. Add the bypass header; the message is still signed, and a new refusal keeps the address suppressed:

```php
public function headers(): Headers
{
    return new Headers(text: [\SenderBounce\MessageGuard::BYPASS_HEADER => '1']);
}
```

Laravel derives the envelope sender from the `Return-Path` header, unless the message has a `Sender` header: do not set one.

### Symfony

```php
// config/bundles.php
SenderBounce\Symfony\SenderBounceBundle::class => ['all' => true],
```

```yaml
# config/packages/sender_bounce.yaml
sender_bounce:
    domain: bounces.example.com
    local_part: bounces-myapp
    suppression_list: App\Mail\Suppressions   # your SenderBounce\SuppressionList service
    # handler: App\Mail\BounceHandler         # instead of MailBouncedEvent
    # maildir: '%kernel.project_dir%/var/mail/bounces'
```

The tag and bypass headers work the same way (`MessageGuard::TAG_HEADER`, `MessageGuard::BYPASS_HEADER`). Listen to `SenderBounce\Symfony\MailBouncedEvent`, and run `bin/console sender-bounce:process` every minute (cron or Scheduler). The envelope sender is set when the message actually leaves, after Messenger if the mailer is asynchronous.

## Postfix

One application, one alias, one Maildir. On a server shared by several applications, give each its own local part: Postfix aliases ignore the domain.

```bash
# The bounce subdomain is local to this server. Never add the main domain of a site:
# Postfix would then deliver locally every message this server sends to it (contact forms…).
postconf -e "mydestination = $(postconf -h mydestination), bounces.example.com" 'recipient_delimiter = +'

# One alias table per application, owned by the application's user: Postfix delivers with its rights.
postconf -e "alias_maps = $(postconf -h alias_maps), hash:/etc/postfix/sender-bounce-myapp" \
            "alias_database = $(postconf -h alias_database), hash:/etc/postfix/sender-bounce-myapp"
echo 'bounces-myapp: /srv/myapp/shared/storage/mail/bounces/' > /etc/postfix/sender-bounce-myapp
postalias /etc/postfix/sender-bounce-myapp
chown www-data /etc/postfix/sender-bounce-myapp /etc/postfix/sender-bounce-myapp.db
postfix reload
```

The trailing slash asks for a Maildir. Check:

```bash
sendmail -bv bounces-myapp+test@bounces.example.com   # report: "delivered to maildir"
printf 'Subject: bounce test\n\ntest\n' | sendmail -f bounces-myapp+test@bounces.example.com sender.bounce.test.$(date +%s)@gmail.com
ls /srv/myapp/shared/storage/mail/bounces/new/          # the notice arrives within seconds
```

### DNS

The envelope sender domain is checked by SPF: publish one for the bounce subdomain, aligned with your `From` domain (DMARC relaxed alignment).

```
bounces.example.com.  TXT  "v=spf1 ip4:203.0.113.10 -all"
```

No MX is needed: the local Postfix writes the notices of the refusals it receives during delivery, which are most of them. To also receive the late notices of remote servers, add an MX for the bounce subdomain pointing to this server, open port 25, and set `accept_unsigned` to false.

## Lifting a suppression

An address never leaves the suppression list on its own: your application removes it when the address is confirmed again (a verification link, sent with the bypass header) or when an administrator lifts it.

## License

MIT
