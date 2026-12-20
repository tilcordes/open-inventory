<?php

declare(strict_types=1);

namespace OpenInventory\Mail;

/**
 * Minimal SMTP client supporting STARTTLS, implicit TLS and AUTH PLAIN/LOGIN.
 */
final class SmtpClient
{
    /** @var resource|null */
    private $socket = null;

    /**
     * @param array{host:string,port:int,encryption:string,username:string,password:string,timeout:int,verify_peer:bool,allow_insecure_auth:bool,helo:string} $config
     */
    public function __construct(#[\SensitiveParameter] private array $config)
    {
    }

    public function send(Message $message, string $messageIdDomain): void
    {
        try {
            $this->connect();
            $this->command('MAIL FROM:<' . $message->fromAddress . '>', [250]);
            $this->command('RCPT TO:<' . $message->toAddress . '>', [250, 251]);
            $this->command('DATA', [354]);
            $this->write(self::dotStuff($message->toMime($messageIdDomain)) . "\r\n.\r\n");
            $this->expect([250]);
            $this->quit();
        } finally {
            $this->close();
        }
    }

    private function connect(): void
    {
        $host = $this->config['host'];
        $port = $this->config['port'];
        $encryption = $this->config['encryption'];
        $timeout = max(1, $this->config['timeout']);
        if ($host === '') {
            throw new MailException('No SMTP host configured.');
        }

        $verify = $this->config['verify_peer'];
        $context = stream_context_create(['ssl' => [
            'verify_peer' => $verify,
            'verify_peer_name' => $verify,
            'allow_self_signed' => !$verify,
            'peer_name' => $host,
            'SNI_enabled' => true,
            'crypto_method' => self::cryptoMethod(),
        ]]);
        $scheme = $encryption === 'ssl' ? 'ssl' : 'tcp';
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            sprintf('%s://%s:%d', $scheme, $host, $port),
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT,
            $context
        );
        if (!is_resource($socket)) {
            throw new MailException(sprintf('Could not connect to the SMTP server %s:%d (%s).', $host, $port, $errstr !== '' ? $errstr : 'error ' . $errno));
        }
        $this->socket = $socket;
        stream_set_timeout($socket, $timeout);

        $this->expect([220]);
        $capabilities = $this->ehlo();

        if ($encryption === 'tls') {
            if (!self::hasCapability($capabilities, 'STARTTLS')) {
                throw new MailException('The SMTP server does not support STARTTLS.');
            }
            $this->command('STARTTLS', [220]);
            if (@stream_socket_enable_crypto($socket, true, self::cryptoMethod()) !== true) {
                throw new MailException('The TLS handshake with the SMTP server failed.');
            }
            $capabilities = $this->ehlo();
        }

        if ($this->config['username'] !== '') {
            if ($encryption === 'none' && !$this->config['allow_insecure_auth']) {
                throw new MailException('Refusing to send SMTP credentials over an unencrypted connection.');
            }
            $this->authenticate($capabilities);
        }
    }

    /** @param list<string> $capabilities */
    private function authenticate(array $capabilities): void
    {
        $auth = '';
        foreach ($capabilities as $line) {
            if (str_starts_with(strtoupper($line), 'AUTH')) {
                $auth .= ' ' . strtoupper($line);
            }
        }
        $user = $this->config['username'];
        $password = $this->config['password'];

        if (str_contains($auth, 'PLAIN') || $auth === '') {
            $this->command('AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $password), [235], true);

            return;
        }
        if (str_contains($auth, 'LOGIN')) {
            $this->command('AUTH LOGIN', [334]);
            $this->command(base64_encode($user), [334], true);
            $this->command(base64_encode($password), [235], true);

            return;
        }

        throw new MailException('The SMTP server offers no supported authentication method (PLAIN or LOGIN).');
    }

    /** @return list<string> */
    private function ehlo(): array
    {
        $lines = $this->command('EHLO ' . $this->config['helo'], [250]);

        return array_map(static fn (string $line): string => trim(substr($line, 4)), $lines);
    }

    /** @param list<string> $capabilities */
    private static function hasCapability(array $capabilities, string $name): bool
    {
        foreach ($capabilities as $capability) {
            if (strtoupper(strtok($capability, ' ') ?: '') === $name) {
                return true;
            }
        }

        return false;
    }

    private function quit(): void
    {
        try {
            $this->command('QUIT', [221]);
        } catch (MailException) {
            // The message was accepted already.
        }
    }

    /**
     * @param list<int> $expected
     * @return list<string>
     */
    private function command(string $command, array $expected, bool $sensitive = false): array
    {
        $this->write($command . "\r\n");

        return $this->expect($expected, $sensitive ? '[credentials]' : $command);
    }

    /**
     * @param list<int> $expected
     * @return list<string>
     */
    private function expect(array $expected, string $context = ''): array
    {
        $lines = [];
        while (true) {
            $line = $this->socket === null ? false : fgets($this->socket, 2048);
            if ($line === false) {
                $meta = $this->socket === null ? [] : stream_get_meta_data($this->socket);
                throw new MailException(!empty($meta['timed_out']) ? 'The SMTP server did not respond in time.' : 'The SMTP connection was closed unexpectedly.');
            }
            $line = rtrim($line, "\r\n");
            $lines[] = $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
            if (count($lines) > 100) {
                throw new MailException('Invalid response from the SMTP server.');
            }
        }
        $code = (int) substr($lines[count($lines) - 1], 0, 3);
        if (!in_array($code, $expected, true)) {
            $reply = mb_substr(end($lines) ?: '', 0, 200);
            throw new MailException(trim(sprintf('Unexpected SMTP response %s %s', $context !== '' ? 'to ' . strtok($context, ' ') . ':' : ':', $reply)));
        }

        return $lines;
    }

    private function write(string $data): void
    {
        if ($this->socket === null) {
            throw new MailException('No SMTP connection.');
        }
        $length = strlen($data);
        $written = 0;
        while ($written < $length) {
            $result = @fwrite($this->socket, substr($data, $written));
            if ($result === false || $result === 0) {
                throw new MailException('Writing to the SMTP server failed.');
            }
            $written += $result;
        }
    }

    private function close(): void
    {
        if ($this->socket !== null) {
            @fclose($this->socket);
            $this->socket = null;
        }
    }

    public static function dotStuff(string $data): string
    {
        $data = (string) preg_replace('/(?<!\r)\n/', "\r\n", $data);

        return (string) preg_replace('/^\./m', '..', $data);
    }

    private static function cryptoMethod(): int
    {
        $method = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
        if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
            $method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
        }

        return $method;
    }
}
