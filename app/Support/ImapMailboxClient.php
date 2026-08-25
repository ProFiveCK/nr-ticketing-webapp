<?php

namespace App\Support;

use App\Models\EmailChannel;
use RuntimeException;

class ImapMailboxClient
{
    private int $tagNumber = 0;

    /**
     * @var resource|null
     */
    private $socket = null;

    public function __construct(private readonly EmailChannel $channel)
    {
    }

    public function connect(): void
    {
        $transport = match ($this->channel->encryption) {
            'ssl' => 'ssl',
            'tls', 'none' => 'tcp',
            default => throw new RuntimeException('Unsupported IMAP encryption setting.'),
        };

        $socket = @stream_socket_client(
            $transport.'://'.$this->channel->host.':'.$this->channel->port,
            $errno,
            $error,
            12,
            STREAM_CLIENT_CONNECT
        );

        if (! $socket) {
            throw new RuntimeException('Could not connect to IMAP server.');
        }

        $this->socket = $socket;
        stream_set_timeout($this->socket, 20);

        if ($this->channel->encryption === 'tls') {
            $this->readGreeting();
            $this->command('STARTTLS');

            if (! stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('Could not start TLS for IMAP connection.');
            }

            return;
        }

        $this->readGreeting();
    }

    public function login(): void
    {
        $this->command('LOGIN '.$this->quote($this->channel->username).' '.$this->quote((string) $this->channel->password));
    }

    public function selectMailbox(): void
    {
        $this->command('SELECT '.$this->quote($this->channel->mailbox));
    }

    /**
     * @return list<string>
     */
    public function searchUnseenUids(): array
    {
        $response = $this->command('UID SEARCH UNSEEN');

        foreach (preg_split('/\r\n|\n|\r/', $response) as $line) {
            if (str_starts_with($line, '* SEARCH')) {
                preg_match_all('/\d+/', $line, $matches);

                return $matches[0] ?? [];
            }
        }

        return [];
    }

    public function fetchRawMessage(string $uid): string
    {
        $tag = $this->nextTag();
        fwrite($this->socket(), $tag.' UID FETCH '.$uid." RFC822\r\n");

        $raw = '';
        $tail = '';

        while (! feof($this->socket())) {
            $line = fgets($this->socket(), 4096);

            if ($line === false) {
                break;
            }

            if (preg_match('/\{(\d+)\}\r?\n$/', $line, $matches)) {
                $length = (int) $matches[1];
                $raw = stream_get_contents($this->socket(), $length);
                continue;
            }

            $tail .= $line;

            if (str_starts_with($line, $tag.' ')) {
                if (! preg_match('/^'.preg_quote($tag, '/').'\s+OK\b/i', $line)) {
                    throw new RuntimeException($this->safeFailure($line));
                }

                return $raw;
            }
        }

        throw new RuntimeException('IMAP server did not return the requested message.');
    }

    public function markSeen(string $uid): void
    {
        $this->command('UID STORE '.$uid.' +FLAGS.SILENT (\\Seen)');
    }

    public function moveToProcessed(string $uid): void
    {
        if (blank($this->channel->processed_mailbox)) {
            return;
        }

        try {
            $this->command('UID MOVE '.$uid.' '.$this->quote($this->channel->processed_mailbox));
        } catch (\Throwable) {
            $this->command('UID COPY '.$uid.' '.$this->quote($this->channel->processed_mailbox));
            $this->command('UID STORE '.$uid.' +FLAGS.SILENT (\\Deleted)');
            $this->command('EXPUNGE', expectOk: false);
        }
    }

    public function logout(): void
    {
        if (! $this->socket) {
            return;
        }

        try {
            $this->command('LOGOUT', expectOk: false);
        } finally {
            fclose($this->socket);
            $this->socket = null;
        }
    }

    public function command(string $command, bool $expectOk = true): string
    {
        $tag = $this->nextTag();
        fwrite($this->socket(), $tag.' '.$command."\r\n");

        return $this->readTaggedResponse($tag, $expectOk);
    }

    private function readGreeting(): string
    {
        $line = fgets($this->socket(), 4096);

        if ($line === false) {
            throw new RuntimeException('IMAP server did not send a greeting.');
        }

        return $line;
    }

    private function readTaggedResponse(string $tag, bool $expectOk): string
    {
        $response = '';

        while (! feof($this->socket())) {
            $line = fgets($this->socket(), 4096);

            if ($line === false) {
                break;
            }

            $response .= $line;

            if (str_starts_with($line, $tag.' ')) {
                if ($expectOk && ! preg_match('/^'.preg_quote($tag, '/').'\s+OK\b/i', $line)) {
                    throw new RuntimeException($this->safeFailure($line));
                }

                return $response;
            }
        }

        throw new RuntimeException('IMAP server did not return a complete response.');
    }

    private function nextTag(): string
    {
        $this->tagNumber++;

        return 'A'.str_pad((string) $this->tagNumber, 4, '0', STR_PAD_LEFT);
    }

    private function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    private function socket()
    {
        if (! $this->socket) {
            throw new RuntimeException('IMAP connection is not open.');
        }

        return $this->socket;
    }

    private function safeFailure(string $line): string
    {
        $line = preg_replace('/\s+/', ' ', trim($line));

        return str($line)->limit(180)->toString() ?: 'IMAP command failed.';
    }
}
