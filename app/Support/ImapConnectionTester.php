<?php

namespace App\Support;

use App\Models\EmailChannel;
class ImapConnectionTester
{
    public function test(EmailChannel $channel): string
    {
        $client = new ImapMailboxClient($channel);

        try {
            $client->connect();
            $client->login();
            $client->selectMailbox();
        } finally {
            $client->logout();
        }

        return 'Connected and selected '.$channel->mailbox.'.';
    }
}
