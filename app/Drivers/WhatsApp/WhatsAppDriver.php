<?php

namespace App\Drivers\WhatsApp;

interface WhatsAppDriver
{
    public function send(string $phone, string $body, ?string $templateKey = null): SendResult;
}
