<?php

namespace App\Notifications\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Sends nothing. Records that a message would have been sent, with the number masked and the text left out.
 */
class LogSmsGateway implements SmsGateway
{
    public function send(string $to, string $message): void
    {
        Log::info('SMS accepted by the log driver.', ['to' => str_repeat('*', max(0, strlen($to) - 3)).substr($to, -3), 'length' => mb_strlen($message)]);
    }
}
