<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\MailerInterface;

final class FakeMailer implements MailerInterface
{
    public int $sent = 0;

    public function send(string $toEmail, string $toName, string $subject, string $textBody): void
    {
        $this->sent++;
    }
}
