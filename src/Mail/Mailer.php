<?php

declare(strict_types=1);

namespace OpenInventory\Mail;

/**
 * Sends plain text e-mails via SMTP, the PHP mail() function or into a log file.
 */
final class Mailer
{
    /**
     * @param array<string,mixed> $config "mail" section of the configuration
     */
    public function __construct(#[\SensitiveParameter] private array $config, private string $logDirectory, private string $appHost)
    {
    }

    public function transport(): string
    {
        $transport = (string) ($this->config['transport'] ?? 'smtp');

        return in_array($transport, ['smtp', 'sendmail', 'log'], true) ? $transport : 'smtp';
    }

    public function isConfigured(): bool
    {
        if ($this->fromAddress() === '') {
            return false;
        }

        return $this->transport() !== 'smtp' || (string) ($this->config['host'] ?? '') !== '';
    }

    public function fromAddress(): string
    {
        return trim((string) ($this->config['from_address'] ?? ''));
    }

    /** @return array<string,string> Non-secret settings for display */
    public function describe(): array
    {
        return [
            'transport' => $this->transport(),
            'host' => (string) ($this->config['host'] ?? ''),
            'port' => (string) ($this->config['port'] ?? ''),
            'encryption' => (string) ($this->config['encryption'] ?? ''),
            'from' => $this->fromAddress(),
        ];
    }

    public function send(string $toAddress, string $toName, string $subject, string $body): void
    {
        if (!$this->isConfigured()) {
            throw new MailException('E-mail delivery is not configured.');
        }
        $message = new Message(
            $this->fromAddress(),
            trim((string) ($this->config['from_name'] ?? '')),
            $toAddress,
            $toName,
            $subject,
            $body
        );
        $domain = $this->messageIdDomain();

        match ($this->transport()) {
            'log' => $this->sendToLog($message, $domain),
            'sendmail' => $this->sendWithMailFunction($message, $domain),
            default => (new SmtpClient([
                'host' => (string) ($this->config['host'] ?? ''),
                'port' => (int) ($this->config['port'] ?? 587),
                'encryption' => in_array($this->config['encryption'] ?? 'tls', ['tls', 'ssl', 'none'], true) ? (string) $this->config['encryption'] : 'tls',
                'username' => (string) ($this->config['username'] ?? ''),
                'password' => (string) ($this->config['password'] ?? ''),
                'timeout' => (int) ($this->config['timeout'] ?? 15),
                'verify_peer' => (bool) ($this->config['verify_peer'] ?? true),
                'allow_insecure_auth' => (bool) ($this->config['allow_insecure_auth'] ?? false),
                'helo' => $this->heloName(),
            ]))->send($message, $domain),
        };
    }

    private function sendToLog(Message $message, string $domain): void
    {
        $entry = '=== ' . gmdate('Y-m-d H:i:s') . " UTC ===\r\n" . $message->toMime($domain) . "\r\n\r\n";
        $file = rtrim($this->logDirectory, '/') . '/mail.log';
        if (@file_put_contents($file, $entry, FILE_APPEND | LOCK_EX) === false) {
            throw new MailException('The mail log could not be written.');
        }
        @chmod($file, 0600);
    }

    private function sendWithMailFunction(Message $message, string $domain): void
    {
        $headers = $message->headers($domain);
        $to = $headers['To'];
        $subject = $headers['Subject'];
        unset($headers['To'], $headers['Subject']);
        $ok = @mail($to, $subject, $message->encodedBody(), $headers, '-f' . $message->fromAddress);
        if (!$ok) {
            throw new MailException('The PHP mail() function failed.');
        }
    }

    private function messageIdDomain(): string
    {
        $from = $this->fromAddress();
        $domain = substr($from, (int) strrpos($from, '@') + 1);

        return preg_match('/^[A-Za-z0-9.-]+$/', $domain) === 1 ? $domain : 'localhost';
    }

    private function heloName(): string
    {
        $host = $this->appHost;

        return preg_match('/^[A-Za-z0-9.-]{1,253}$/', $host) === 1 ? $host : 'localhost';
    }
}
