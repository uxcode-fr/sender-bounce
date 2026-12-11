<?php

declare(strict_types=1);

namespace SenderBounce\Tests;

/** Delivery status notifications as Postfix writes them, and a temporary Maildir. */
final class Notices
{
    public static function postfix(string $to, string $recipient, string $action = 'failed', string $status = '5.1.1'): string
    {
        return <<<MAIL
            Return-Path: <>
            X-Original-To: {$to}
            From: MAILER-DAEMON@mx1 (Mail Delivery System)
            Subject: Undelivered Mail Returned to Sender
            To: {$to}
            Content-Type: multipart/report; report-type=delivery-status;
            \tboundary="4D88321CBD.1733861471/mx1"

            --4D88321CBD.1733861471/mx1
            Content-Description: Notification
            Content-Type: text/plain; charset=us-ascii

            I'm sorry to have to inform you that your message could not be delivered.

            --4D88321CBD.1733861471/mx1
            Content-Description: Delivery report
            Content-Type: message/delivery-status

            Reporting-MTA: dns; mx1
            Arrival-Date: Thu, 10 Dec 2026 22:21:11 +0100 (CET)

            Final-Recipient: rfc822; {$recipient}
            Original-Recipient: rfc822;{$recipient}
            Action: {$action}
            Status: {$status}
            Diagnostic-Code: smtp; 550 5.1.1 <{$recipient}>: Recipient address
                rejected: User unknown

            --4D88321CBD.1733861471/mx1
            Content-Description: Undelivered Message Headers
            Content-Type: text/rfc822-headers

            From: App <noreply@example.com>
            To: {$recipient}

            --4D88321CBD.1733861471/mx1--
            MAIL;
    }

    public static function maildir(): string
    {
        $path = sys_get_temp_dir().'/sender-bounce-'.bin2hex(random_bytes(6));
        mkdir($path.'/new', 0777, true);

        return $path;
    }

    public static function drop(string $maildir, string $content, string $name = ''): string
    {
        $file = $maildir.'/new/'.($name !== '' ? $name : bin2hex(random_bytes(6)).'.mx1');
        file_put_contents($file, $content);

        return $file;
    }

    public static function remove(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }
}
