<?php
declare(strict_types=1);

namespace RelaisAsso\Auth;

/** "mail" : fonction mail() PHP (hébergement mutualisé). "log" : écrit dans un fichier, pour le dev. */
final class MailTransport implements Mailer
{
    public function __construct(private string $transport, private string $from, private string $logFile) {}

    public function send(string $to, string $subject, string $body): void
    {
        if ($this->transport === 'mail') {
            $headers = "From: {$this->from}\r\nContent-Type: text/plain; charset=utf-8";
            mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers);
            return;
        }
        file_put_contents($this->logFile, "--- $to | $subject\n$body\n", FILE_APPEND);
    }
}
