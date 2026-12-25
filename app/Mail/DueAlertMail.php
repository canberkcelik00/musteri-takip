<?php

namespace App\Mail;

use App\Models\Charge;
use App\Models\CustomerService;
use App\Models\CustomerServiceItem;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What comes due (U-45). Sent synchronously by SendDueAlerts; there is no queue worker on the
 * hosting.
 */
class DueAlertMail extends Mailable
{
    /**
     * @param  Collection<int, Charge>  $due
     * @param  Collection<int, Charge>  $overdue
     * @param  Collection<int, CustomerService>  $freeServices
     * @param  Collection<int, CustomerServiceItem>  $certificates
     * @param  Collection<int, CustomerServiceItem>  $domains
     * @param  list<int>  $withoutReminderAddress  ids of the due charges whose customer cannot be reminded
     */
    public function __construct(
        public readonly Collection $due,
        public readonly Collection $overdue,
        public readonly Collection $freeServices,
        public readonly Collection $certificates,
        public readonly Collection $domains,
        public readonly array $withoutReminderAddress,
        public readonly Carbon $date,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('alerts.due.subject', [
            'count' => $this->due->count() + $this->overdue->count() + $this->freeServices->count() + $this->certificates->count() + $this->domains->count(),
            'date' => $this->date->format('d.m.Y'),
        ]));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.due-alert',
            text: 'mail.due-alert-text',
            with: [
                'customerUrl' => fn (int $customerId): string => route('app.customers.show', $customerId),
                'panelUrl' => route('app.today'),
            ],
        );
    }
}
