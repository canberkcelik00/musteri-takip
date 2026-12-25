<?php

namespace App\Console\Commands;

use App\Actions\Alerts\SendSiteAlerts as SendSiteAlertsAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:send-site-alerts')]
#[Description('E-mail the sites that went down or answer again and were not announced yet')]
class SendSiteAlerts extends Command
{
    public function handle(SendSiteAlertsAction $sendSiteAlerts): int
    {
        $this->components->info(__('alerts.result', ['count' => $sendSiteAlerts->handle()]));

        return self::SUCCESS;
    }
}
