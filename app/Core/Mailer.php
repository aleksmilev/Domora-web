<?php
declare(strict_types=1);

namespace App\Core;

final class Mailer
{
    /** @param array<string, mixed> $mailConfig */
    public function __construct(
        private array $mailConfig,
        private string $storageDir,
        private Logger $log,
    ) {
    }

    public function send(string $to, string $subject, string $textBody, ?string $replyTo = null): bool
    {
        $this->assertSafeHeaderValue($to, 'to');
        $this->assertSafeHeaderValue($subject, 'subject');
        if ($replyTo !== null) {
            $this->assertSafeHeaderValue($replyTo, 'replyTo');
        }

        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Invalid to address.');
        }
        if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Invalid reply-to address.');
        }

        $from = (string) ($this->mailConfig['from'] ?? '');
        $fromName = (string) ($this->mailConfig['from_name'] ?? '');
        if ($from === '' || filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Invalid from address in mail config.');
        }

        $encodedSubject = mb_encode_mimeheader($subject, 'UTF-8', 'B');
        $encodedFromName = mb_encode_mimeheader($fromName, 'UTF-8', 'B');
        $domain = substr(strrchr($from, '@') ?: '@localhost', 1);
        $messageId = '<' . bin2hex(random_bytes(12)) . '@' . $domain . '>';

        $headerLines = [
            'From: ' . $encodedFromName . ' <' . $from . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'Message-ID: ' . $messageId,
        ];
        if ($replyTo !== null) {
            $headerLines[] = 'Reply-To: ' . $replyTo;
        }

        $headers = implode("\r\n", $headerLines);
        $body = chunk_split(base64_encode($textBody), 76, "\r\n");

        $transport = (string) ($this->mailConfig['transport'] ?? 'mail');
        if ($transport === 'file') {
            return $this->writeFile($to, $encodedSubject, $headers, $body);
        }

        // mail.enabled=false switches real sending off (e.g. on a staging copy).
        if (($this->mailConfig['enabled'] ?? true) === false) {
            $this->log->info('mail disabled by config', ['toDomain' => $domain]);
            return false;
        }

        $ok = @mail($to, $encodedSubject, $body, $headers, '-f' . $from);
        if (!$ok) {
            $this->log->warning('mail() failed', ['toDomain' => $domain]);
        }
        return $ok;
    }

    private function assertSafeHeaderValue(string $value, string $label): void
    {
        if (str_contains($value, "\r") || str_contains($value, "\n")) {
            throw new \InvalidArgumentException('Invalid ' . $label . ' value.');
        }
    }

    private function writeFile(string $to, string $encodedSubject, string $headers, string $body): bool
    {
        $dir = rtrim($this->storageDir, '/') . '/mail';
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create mail storage directory.');
        }

        $name = gmdate('Y-m-d-His') . '-' . bin2hex(random_bytes(4)) . '.eml';
        $path = $dir . '/' . $name;
        $message = 'To: ' . $to . "\r\n"
            . 'Subject: ' . $encodedSubject . "\r\n"
            . $headers . "\r\n\r\n"
            . $body;
        $written = file_put_contents($path, $message);
        return $written !== false;
    }
}
