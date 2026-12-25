{{ config('app.name') }}
{{ __('alerts.problem.title') }}
@if ($moved->isNotEmpty())

{{ __('alerts.problem.moved') }} ({{ $moved->count() }})
@foreach ($moved as $item)
- {{ $item->customerService->customer->short_name }} | {{ $item->details['domain'] ?? $item->customerService->name }}
  {{ $customerUrl($item->customerService->customer_id) }}
@endforeach
@endif
@if ($servers->isNotEmpty())

{{ __('alerts.problem.servers') }} ({{ $servers->count() }})
@foreach ($servers as $server)
- {{ $server->name }} | {{ $server->last_read_at === null ? __('alerts.problem.never') : __('alerts.problem.last_success', ['moment' => $server->last_read_at->format('d.m.Y H:i')]) }}
@endforeach
@endif
@if ($services->isNotEmpty())

{{ __('alerts.problem.renewals') }} ({{ $services->count() }})
@foreach ($services as $service)
- {{ $service->customer->short_name }} | {{ $service->name }}
  {{ $customerUrl($service->customer_id) }}
@endforeach
@endif

{{ __('mail.open_panel') }}: {{ $panelUrl }}
