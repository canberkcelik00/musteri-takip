{{ config('app.name') }}
{{ __('usage.mail.title') }} – {{ $date->format('d.m.Y') }}

{{ __('usage.mail.intro', ['percent' => $threshold]) }}

@include('mail.usage-alerts-text', ['alerts' => $alerts, 'customerUrl' => $customerUrl])

{{ __('mail.open_panel') }}: {{ $panelUrl }}
