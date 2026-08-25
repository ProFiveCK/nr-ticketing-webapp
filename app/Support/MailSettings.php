<?php

namespace App\Support;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;

class MailSettings
{
    public static function apply(): void
    {
        if (Mail::getFacadeRoot() instanceof MailFake) {
            return;
        }

        $settings = SystemSetting::query()
            ->whereIn('group', ['general', 'email'])
            ->pluck('value', 'key');

        $host = $settings->get('smtp_host') ?: config('mail.mailers.smtp.host');
        $port = (int) ($settings->get('smtp_port') ?: config('mail.mailers.smtp.port'));
        $scheme = $settings->get('smtp_scheme') ?: null;
        $username = $settings->get('smtp_username') ?: null;
        $password = $settings->get('smtp_password') ?: null;
        $fromAddress = $settings->get('support_email') ?: config('mail.from.address');
        $fromName = $settings->get('portal_name') ?: config('mail.from.name');

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => $host,
            'mail.mailers.smtp.port' => $port,
            'mail.mailers.smtp.scheme' => $scheme,
            'mail.mailers.smtp.username' => $username,
            'mail.mailers.smtp.password' => $password,
            'mail.from.address' => $fromAddress,
            'mail.from.name' => $fromName,
        ]);

        Mail::purge('smtp');
    }
}
