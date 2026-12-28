@php
    use App\Support\Money;
@endphp
{{ config('app.name') }}
{{ __('alerts.due.title') }} – {{ $date->format('d.m.Y') }}
@foreach (['overdue' => $overdue, 'charges' => $due] as $section => $charges)
@if ($charges->isNotEmpty())

{{ __('alerts.due.'.$section) }} ({{ $charges->count() }})
@foreach ($charges as $charge)
- {{ $charge->customer->short_name }} | {{ $charge->description }} | {{ (new Money($charge->remainingAmount(), $charge->currency))->format() }} | {{ __('mail.column.due') }} {{ $charge->due_date->format('d.m.Y') }}@if ($section === 'overdue') | {{ __('charges.overdue_days', ['count' => $charge->daysOverdue()]) }}@endif@if (in_array($charge->id, $withoutReminderAddress, true)) | {{ __('alerts.due.no_reminder_email') }}@endif

  {{ $customerUrl($charge->customer_id) }}
@endforeach
@endif
@endforeach
@if ($freeServices->isNotEmpty())

{{ __('alerts.due.free') }} ({{ $freeServices->count() }})
{{ __('alerts.due.free_question') }}
@foreach ($freeServices as $service)
- {{ $service->customer->short_name }} | {{ $service->name }} | {{ __('mail.column.ends') }} {{ $service->end_date->format('d.m.Y') }}
  {{ $customerUrl($service->customer_id) }}
@endforeach
@endif
@foreach (['ssl' => [$certificates, 'ssl_expires_at'], 'domains' => [$domains, 'registration_expires_at']] as $section => [$items, $column])
@if ($items->isNotEmpty())

{{ __('alerts.due.'.$section) }} ({{ $items->count() }})
@foreach ($items as $item)
- {{ $item->customerService->customer->short_name }} | {{ $item->details['domain'] ?? $item->customerService->name }} | {{ __('mail.column.ends') }} {{ $item->{$column}->format('d.m.Y') }}@if ($section === 'domains' && $item->{$column}->toDateString() < $date->toDateString()) | {{ __('alerts.due.expired') }}@endif

  {{ $customerUrl($item->customerService->customer_id) }}
@endforeach
@endif
@endforeach

{{ __('mail.open_panel') }}: {{ $panelUrl }}
