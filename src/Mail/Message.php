<?php

declare(strict_types=1);

namespace OpenInventory\Mail;

/**
 * A plain text e-mail encoded as UTF-8 / quoted-printable.
 */
final class Message
{
    public function __construct(
        public readonly string $fromAddress,
        public readonly string $fromName,
        public readonly string $toAddress,
        public readonly string $toName,
        public readonly string $subject,
        public readonly string $body,
    ) {
        foreach ([$fromAddress, $toAddress] as $address) {
            if (!self::isValidAddress($address)) {
                throw new MailException('Invalid e-mail address.');
            }
        }
        foreach ([$fromName, $toName, $subject] as $header) {
            if (preg_match('/[\r\n\0]/', $header) === 1) {
                throw new MailException('Header values must not contain line breaks.');
            }
        }
    }

    public static function isValidAddress(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_EMAIL) !== false && preg_match('/[\r\n\0<>]/', $address) !== 1;
    }

    /** @return array<string,string> */
    public function headers(string $messageIdDomain): array
    {
        return [
            'Date' => date('r'),
            'From' => self::formatAddress($this->fromAddress, $this->fromName),
            'To' => self::formatAddress($this->toAddress, $this->toName),
            'Subject' => self::encodeHeader($this->subject),
            'Message-ID' => '<' . bin2hex(random_bytes(16)) . '@' . $messageIdDomain . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => 'quoted-printable',
            'Auto-Submitted' => 'auto-generated',
        ];
    }

    public function encodedBody(): string
    {
        $body = str_replace(["\r\n", "\r"], "\n", $this->body);
        $body = str_replace("\n", "\r\n", $body);

        return quoted_printable_encode($body);
    }

    /** Complete message as sent via SMTP (headers, blank line, body). */
    public function toMime(string $messageIdDomain): string
    {
        $lines = [];
        foreach ($this->headers($messageIdDomain) as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        return implode("\r\n", $lines) . "\r\n\r\n" . $this->encodedBody();
    }

    public static function formatAddress(string $address, string $name): string
    {
        if ($name === '') {
            return $address;
        }
        if (preg_match('/^[A-Za-z0-9 !#$%&\'*+\-\/=?^_`{|}~.]*$/', $name) === 1) {
            return '"' . $name . '" <' . $address . '>';
        }

        return self::encodeHeader($name) . ' <' . $address . '>';
    }

    public static function encodeHeader(string $value): string
    {
        if (preg_match('/[^\x20-\x7E]/', $value) !== 1) {
            return $value;
        }

        return mb_encode_mimeheader($value, 'UTF-8', 'B', "\r\n");
    }
}
