<?php

namespace App\Console\Commands;

use App\Actions\Alerts\SendDueAlerts as SendDueAlertsAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:send-due-alerts')]
#[Description('E-mail the charges, free services and certificates that come due and were not announced yet')]
class SendDueAlerts extends Command
{
    public function handle(SendDueAlertsAction $sendDueAlerts): int
    {
        $this->components->info(__('alerts.result', ['count' => $sendDueAlerts->handle()]));

        return self::SUCCESS;
    }
}
