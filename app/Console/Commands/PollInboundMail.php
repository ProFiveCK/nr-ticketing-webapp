<?php

namespace App\Console\Commands;

use App\Models\EmailChannel;
use App\Models\ImportedEmailMessage;
use App\Support\ImapMailboxClient;
use App\Support\InboundEmailImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PollInboundMail extends Command
{
    protected $signature = 'mail:poll-inbound {--channel= : Poll one email channel id} {--limit=25 : Maximum unread messages per channel}';

    protected $description = 'Poll active inbound email channels and import messages into tickets';

    public function handle(InboundEmailImporter $importer): int
    {
        $limit = max(1, min((int) $this->option('limit'), 100));
        $query = EmailChannel::with(['department', 'helpTopic'])->where('active', true);

        if ($this->option('channel')) {
            $query->whereKey($this->option('channel'));
        }

        $channels = $query->get();
        $createdOrUpdated = 0;

        foreach ($channels as $channel) {
            $this->line('Polling '.$channel->name.' ['.$channel->mailbox.']');
            $client = new ImapMailboxClient($channel);

            try {
                $client->connect();
                $client->login();
                $client->selectMailbox();

                $uids = array_slice($client->searchUnseenUids(), 0, $limit);

                foreach ($uids as $uid) {
                    if (ImportedEmailMessage::where('email_channel_id', $channel->id)->where('provider_uid', $uid)->exists()) {
                        continue;
                    }

                    $rawMessage = $client->fetchRawMessage($uid);
                    $ticket = $importer->importRaw($channel, $uid, $rawMessage);

                    if ($ticket) {
                        $createdOrUpdated++;
                        $this->line('Imported '.$uid.' -> '.$ticket->number);
                    }

                    if ($channel->mark_seen) {
                        $client->markSeen($uid);
                    }

                    $client->moveToProcessed($uid);
                }

                $channel->update(['last_polled_at' => now()]);
            } catch (\Throwable $exception) {
                Log::warning('Inbound email polling failed.', [
                    'email_channel_id' => $channel->id,
                    'error' => $exception->getMessage(),
                ]);

                $channel->update([
                    'last_test_status' => 'failed',
                    'last_test_message' => $exception->getMessage(),
                ]);

                $this->error($channel->name.': '.$exception->getMessage());
            } finally {
                $client->logout();
            }
        }

        $this->info('Imported or updated '.$createdOrUpdated.' ticket message(s).');

        return self::SUCCESS;
    }
}
