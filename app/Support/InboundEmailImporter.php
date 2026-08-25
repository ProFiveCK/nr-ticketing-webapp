<?php

namespace App\Support;

use App\Models\EmailChannel;
use App\Models\HelpTopic;
use App\Models\ImportedEmailMessage;
use App\Models\Priority;
use App\Models\SlaPlan;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Address;

class InboundEmailImporter
{
    public function __construct(private readonly TicketNotifier $notifier)
    {
    }

    public function importRaw(EmailChannel $channel, string $uid, string $rawMessage): ?Ticket
    {
        if (ImportedEmailMessage::where('email_channel_id', $channel->id)->where('provider_uid', $uid)->exists()) {
            return null;
        }

        $parsed = $this->parse($rawMessage);

        return DB::transaction(function () use ($channel, $uid, $parsed): Ticket {
            $requester = User::firstOrCreate(
                ['email' => $parsed['from_email']],
                ['name' => $parsed['from_name'], 'password' => str()->password(32), 'role' => 'requester']
            );

            $ticket = $this->findThreadTicket($parsed['subject'], $parsed['body']);
            $action = 'replied';

            if (! $ticket) {
                $helpTopic = $this->resolveHelpTopic($channel);
                $ticket = Ticket::create([
                    'subject' => $parsed['subject'],
                    'requester_id' => $requester->id,
                    'department_id' => $channel->department_id,
                    'help_topic_id' => $helpTopic->id,
                    'priority_id' => $helpTopic->priority_id,
                    'sla_plan_id' => $helpTopic->sla_plan_id,
                    'due_at' => $helpTopic->slaPlan ? now()->addHours($helpTopic->slaPlan->resolution_hours) : null,
                ]);
                $action = 'created';
            }

            TicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id' => $requester->id,
                'type' => 'reply',
                'body' => $parsed['body'],
                'attachments' => [],
            ]);

            TicketEvent::create([
                'ticket_id' => $ticket->id,
                'user_id' => $requester->id,
                'event' => $action === 'created' ? 'ticket.created.email' : 'ticket.reply.email',
                'properties' => [
                    'source' => 'email',
                    'email_channel_id' => $channel->id,
                    'mailbox' => $channel->mailbox,
                    'provider_uid' => $uid,
                    'message_id' => $parsed['message_id'],
                ],
            ]);

            ImportedEmailMessage::create([
                'email_channel_id' => $channel->id,
                'ticket_id' => $ticket->id,
                'provider_uid' => $uid,
                'message_id' => $parsed['message_id'],
                'action' => $action,
                'subject' => $parsed['subject'],
                'received_at' => $parsed['date'],
            ]);

            $this->notifier->notifyDepartmentAgents($ticket, $action === 'created' ? 'created' : 'reply', $requester->name);

            return $ticket;
        });
    }

    /**
     * @return array{subject:string,from_email:string,from_name:string,body:string,message_id:?string,date:?\Carbon\CarbonImmutable}
     */
    private function parse(string $rawMessage): array
    {
        [$rawHeaders, $body] = preg_split("/\r\n\r\n|\n\n|\r\r/", $rawMessage, 2) + ['', ''];
        $headers = $this->parseHeaders($rawHeaders);
        $from = $this->parseFrom($headers['from'] ?? '');
        $subject = str($this->decodeHeader($headers['subject'] ?? 'Email support request'))->limit(180, '')->trim()->toString();
        $textBody = $this->extractBody($headers['content-type'] ?? '', $body);

        return [
            'subject' => $subject !== '' ? $subject : 'Email support request',
            'from_email' => $from['email'],
            'from_name' => $from['name'],
            'body' => str($textBody)->replaceMatches('/[ \t]+\n/', "\n")->squish()->limit(8000)->toString(),
            'message_id' => str($headers['message-id'] ?? '')->trim('<> ')->limit(190, '')->toString() ?: null,
            'date' => $this->parseDate($headers['date'] ?? null),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function parseHeaders(string $rawHeaders): array
    {
        $headers = [];
        $current = null;

        foreach (preg_split('/\r\n|\n|\r/', $rawHeaders) as $line) {
            if (preg_match('/^[ \t]+/', $line) && $current) {
                $headers[$current] .= ' '.trim($line);
                continue;
            }

            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $current = strtolower(trim($name));
                $headers[$current] = trim($value);
            }
        }

        return $headers;
    }

    /**
     * @return array{email:string,name:string}
     */
    private function parseFrom(string $from): array
    {
        try {
            $address = Address::create($this->decodeHeader($from));

            return [
                'email' => strtolower($address->getAddress()),
                'name' => $address->getName() ?: $address->getAddress(),
            ];
        } catch (\Throwable) {
            preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $from, $matches);
            $email = strtolower($matches[0] ?? 'unknown-requester@example.invalid');

            return ['email' => $email, 'name' => $email];
        }
    }

    private function extractBody(string $contentType, string $body): string
    {
        if (preg_match('/boundary="?([^";]+)"?/i', $contentType, $matches)) {
            $boundary = preg_quote($matches[1], '/');
            $parts = preg_split('/--'.$boundary.'(?:--)?\r?\n/', $body) ?: [];

            foreach ($parts as $part) {
                [$partHeaders, $partBody] = preg_split("/\r\n\r\n|\n\n|\r\r/", $part, 2) + ['', ''];
                $headers = $this->parseHeaders($partHeaders);

                if (str_contains(strtolower($headers['content-type'] ?? ''), 'text/plain')) {
                    return $this->decodeBody($partBody, $headers['content-transfer-encoding'] ?? '');
                }
            }

            foreach ($parts as $part) {
                [$partHeaders, $partBody] = preg_split("/\r\n\r\n|\n\n|\r\r/", $part, 2) + ['', ''];
                $headers = $this->parseHeaders($partHeaders);

                if (str_contains(strtolower($headers['content-type'] ?? ''), 'text/html')) {
                    return trim(html_entity_decode(strip_tags($this->decodeBody($partBody, $headers['content-transfer-encoding'] ?? ''))));
                }
            }
        }

        if (str_contains(strtolower($contentType), 'text/html')) {
            return trim(html_entity_decode(strip_tags($this->decodeBody($body, ''))));
        }

        return $this->decodeBody($body, '');
    }

    private function decodeBody(string $body, string $encoding): string
    {
        return match (strtolower(trim($encoding))) {
            'base64' => base64_decode($body, true) ?: '',
            'quoted-printable' => quoted_printable_decode($body),
            default => trim($body),
        };
    }

    private function decodeHeader(string $value): string
    {
        if (function_exists('iconv_mime_decode')) {
            return iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: $value;
        }

        return $value;
    }

    private function findThreadTicket(string $subject, string $body): ?Ticket
    {
        preg_match('/FIN-\d{4}-\d{6}/', $subject."\n".$body, $matches);

        return isset($matches[0]) ? Ticket::where('number', $matches[0])->first() : null;
    }

    private function parseDate(?string $date): mixed
    {
        if (blank($date)) {
            return null;
        }

        try {
            return \Carbon\CarbonImmutable::parse($date);
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveHelpTopic(EmailChannel $channel): HelpTopic
    {
        if ($channel->helpTopic) {
            return $channel->helpTopic;
        }

        $topic = HelpTopic::where('department_id', $channel->department_id)->where('active', true)->first();

        if ($topic) {
            return $topic;
        }

        return HelpTopic::create([
            'name' => 'Email Support - '.$channel->department->name,
            'department_id' => $channel->department_id,
            'priority_id' => Priority::orderBy('level')->firstOrFail()->id,
            'sla_plan_id' => SlaPlan::where('active', true)->first()?->id,
        ]);
    }
}
