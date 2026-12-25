<?php

namespace App\Enums;

/**
 * What a one-time alert e-mail was about (U-45); stored in `sent_alerts`, never shown.
 */
enum AlertKind: string
{
    case SiteDown = 'site_down';
    case SiteUp = 'site_up';
    case ChargeDue = 'charge_due';
    case ChargeOverdue = 'charge_overdue';
    case FreeServiceEnding = 'free_service_ending';
    case SslExpiring = 'ssl_expiring';
    case DomainExpiring = 'domain_expiring';
    case DomainMoved = 'domain_moved';
    case ServerUnreachable = 'server_unreachable';
    case RenewalFailed = 'renewal_failed';
}
