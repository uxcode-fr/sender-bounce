<?php

return [

    // Off: messages leave untouched (no Return-Path, no suppression).
    'enabled' => env('SENDER_BOUNCE_ENABLED', true),

    // Envelope sender: <local_part>+<tag>-<signature>@<domain>. The local part must be unique on the server (one
    // Postfix alias per application); the domain is a bounce subdomain listed in Postfix's mydestination.
    'local_part' => env('SENDER_BOUNCE_LOCAL_PART', 'bounces'),
    'domain' => env('SENDER_BOUNCE_DOMAIN'),

    // Signing key; the application key by default.
    'secret' => env('SENDER_BOUNCE_SECRET'),

    // Maildir Postfix writes into, as the application's user.
    'maildir' => env('SENDER_BOUNCE_MAILDIR', storage_path('mail/bounces')),

    // Notices without any code (sent before signing): safe to accept while only the local Postfix feeds the Maildir.
    'accept_unsigned' => env('SENDER_BOUNCE_ACCEPT_UNSIGNED', true),

    // Days a notice that could not be processed is kept in failed/.
    'failed_days' => 7,

];
