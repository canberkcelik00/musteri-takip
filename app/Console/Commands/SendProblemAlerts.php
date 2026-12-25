<?php

namespace App\Console\Commands;

use App\Actions\Alerts\SendProblemAlerts as SendProblemAlertsAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:send-problem-alerts')]
#[Description('E-mail the moved domains, unreadable servers and failed renewals that were not announced yet')]
class SendProblemAlerts extends Command
{
    public function handle(SendProblemAlertsAction $sendProblemAlerts): int
    {
        $this->components->info(__('alerts.result', ['count' => $sendProblemAlerts->handle()]));

        return self::SUCCESS;
    }
}
