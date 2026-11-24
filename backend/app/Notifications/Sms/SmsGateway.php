<?php

namespace App\Notifications\Sms;

/**
 * The contract of an SMS provider. A school plugs its provider in by implementing this interface and
 * naming the implementation in AppServiceProvider.
 */
interface SmsGateway
{
    public function send(string $to, string $message): void;
}
