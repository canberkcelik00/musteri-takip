{{ config('app.name') }}
@foreach (['down' => $down, 'recovered' => $recovered] as $section => $incidents)
@if ($incidents->isNotEmpty())

{{ __('alerts.site.'.$section) }} ({{ $incidents->count() }})
@foreach ($incidents as $incident)
- {{ $incident->item->customerService->customer->short_name }} | {{ $incident->domain }} | {{ __($section === 'down' ? 'mail.column.down_since' : 'mail.column.up_since') }} {{ ($section === 'down' ? $incident->started_at : $incident->ended_at)->format('d.m.Y H:i') }}@if ($section === 'down' && $incident->reason) | {{ $incident->reason }}@endif

  {{ $customerUrl($incident->item->customerService->customer_id) }}
@endforeach
@endif
@endforeach

{{ __('mail.open_panel') }}: {{ $panelUrl }}
