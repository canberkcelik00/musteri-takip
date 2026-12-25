<?php

namespace App\Mail;

use App\Models\SiteIncident;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;

/**
 * The sites that went down and the ones that answer again (U-45). Sent synchronously by
 * SendSiteAlerts; there is no queue worker on the hosting.
 */
class SiteAlertMail extends Mailable
{
    /**
     * @param  Collection<int, SiteIncident>  $down
     * @param  Collection<int, SiteIncident>  $recovered
     */
    public function __construct(
        public readonly Collection $down,
        public readonly Collection $recovered,
    ) {}

    public function envelope(): Envelope
    {
        $subject = match (true) {
            $this->down->count() === 1 => __('alerts.site.subject_down_one', ['domain' => $this->down->first()?->domain]),
            $this->down->isNotEmpty() => __('alerts.site.subject_down', ['count' => $this->down->count()]),
            $this->recovered->count() === 1 => __('alerts.site.subject_up_one', ['domain' => $this->recovered->first()?->domain]),
            default => __('alerts.site.subject_up', ['count' => $this->recovered->count()]),
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.site-alert',
            text: 'mail.site-alert-text',
            with: [
                'customerUrl' => fn (int $customerId): string => route('app.customers.show', $customerId),
                'panelUrl' => route('app.today'),
            ],
        );
    }
}
