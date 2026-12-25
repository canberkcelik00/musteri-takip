<?php

namespace App\Mail;

use App\Models\CustomerService;
use App\Models\CustomerServiceItem;
use App\Models\Server;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/**
 * The problems that need attention (U-45). Sent synchronously by SendProblemAlerts; there is no
 * queue worker on the hosting.
 */
class ProblemAlertMail extends Mailable
{
    /**
     * @param  Collection<int, CustomerServiceItem>  $moved
     * @param  Collection<int, Server>  $servers
     * @param  Collection<int, CustomerService>  $services
     */
    public function __construct(
        public readonly Collection $moved,
        public readonly Collection $servers,
        public readonly Collection $services,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('alerts.problem.subject', [
            'count' => $this->moved->count() + $this->servers->count() + $this->services->count(),
        ]));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.problem-alert',
            text: 'mail.problem-alert-text',
            with: [
                'customerUrl' => fn (int $customerId): string => route('app.customers.show', $customerId),
                'panelUrl' => route('app.today'),
            ],
        );
    }
}
