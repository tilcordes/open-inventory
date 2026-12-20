<?php

declare(strict_types=1);

namespace OpenInventory\Tests\Unit;

use OpenInventory\Mail\MailException;
use OpenInventory\Mail\Mailer;
use OpenInventory\Mail\Message;
use OpenInventory\Mail\SmtpClient;
use OpenInventory\Tests\TestCase;

final class MailTest extends TestCase
{
    public function testHeaderInjectionIsRejected(): void
    {
        $this->assertThrows(MailException::class, fn () => new Message('a@example.com', 'A', "b@example.com\r\nBcc: x@example.com", '', 'S', 'B'));
        $this->assertThrows(MailException::class, fn () => new Message('a@example.com', "A\nBcc: x@example.com", 'b@example.com', '', 'S', 'B'));
        $this->assertThrows(MailException::class, fn () => new Message('a@example.com', 'A', 'b@example.com', '', "Hi\r\nBcc: x@example.com", 'B'));
        $this->assertThrows(MailException::class, fn () => new Message('not-an-address', 'A', 'b@example.com', '', 'S', 'B'));
    }

    public function testMessageEncoding(): void
    {
        $message = new Message('inventur@example.com', 'Müller GmbH', 'max@example.com', 'Max', 'Zugang für Max', "Hallo Max,\n.\nPasswort: äöü");
        $mime = $message->toMime('example.com');
        preg_match('/^Subject: (.*(?:\r\n[ \t].*)*)/m', $mime, $subject);
        $this->assertContains('=?UTF-8?B?', $subject[1]);
        $this->assertSame('Zugang für Max', mb_decode_mimeheader($subject[1]));
        $this->assertContains('From: =?UTF-8?B?', $mime);
        $this->assertContains('<inventur@example.com>', $mime);
        $this->assertContains('To: "Max" <max@example.com>', $mime);
        $this->assertContains('Content-Transfer-Encoding: quoted-printable', $mime);
        $this->assertContains('Passwort: =C3=A4=C3=B6=C3=BC', $mime);
        $this->assertSame("a\r\n..\r\nb\r\n..x", SmtpClient::dotStuff("a\n.\nb\r\n.x"));
    }

    public function testLogTransportWritesMessage(): void
    {
        $dir = OI_ROOT . '/storage/logs';
        $file = $dir . '/mail.log';
        $before = is_file($file) ? (string) file_get_contents($file) : null;
        $mailer = new Mailer(['transport' => 'log', 'from_address' => 'inventur@example.com', 'from_name' => 'Inventur'], $dir, 'example.com');
        $this->assertTrue($mailer->isConfigured());
        $mailer->send('max@example.com', 'Max', 'Test', 'Body text');
        $this->assertContains('Body text', (string) file_get_contents($file));
        if ($before === null) {
            unlink($file);
        } else {
            file_put_contents($file, $before);
        }
    }

    public function testUnconfiguredMailerRefuses(): void
    {
        $mailer = new Mailer(['transport' => 'smtp', 'host' => '', 'from_address' => 'a@example.com'], OI_ROOT . '/storage/logs', 'example.com');
        $this->assertFalse($mailer->isConfigured());
        $this->assertThrows(MailException::class, fn () => $mailer->send('b@example.com', '', 'S', 'B'));
    }

    public function testSmtpRefusesCredentialsWithoutEncryption(): void
    {
        $server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if ($server === false || !function_exists('pcntl_fork')) {
            $this->assertTrue(true);

            return;
        }
        $address = stream_socket_get_name($server, false);
        $port = (int) substr((string) $address, strrpos((string) $address, ':') + 1);
        $pid = pcntl_fork();
        if ($pid === 0) {
            $conn = @stream_socket_accept($server, 5);
            if ($conn !== false) {
                fwrite($conn, "220 test ESMTP\r\n");
                fgets($conn);
                fwrite($conn, "250-test\r\n250 AUTH PLAIN LOGIN\r\n");
                fgets($conn);
                fclose($conn);
            }
            exit(0);
        }
        $client = new SmtpClient([
            'host' => '127.0.0.1', 'port' => $port, 'encryption' => 'none', 'username' => 'user', 'password' => 'secret',
            'timeout' => 5, 'verify_peer' => true, 'allow_insecure_auth' => false, 'helo' => 'localhost',
        ]);
        $message = new Message('a@example.com', '', 'b@example.com', '', 'S', 'B');
        try {
            $client->send($message, 'example.com');
            $this->assertTrue(false, 'exception expected');
        } catch (MailException $e) {
            $this->assertContains('unencrypted', $e->getMessage());
        } finally {
            pcntl_waitpid($pid, $status);
            fclose($server);
        }
    }
}
