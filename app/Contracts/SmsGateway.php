<?php

namespace App\Contracts;

interface SmsGateway
{
    /** Send a text message. Throws on failure so the queued job can retry. */
    public function send(string $phone, string $message): void;
}
