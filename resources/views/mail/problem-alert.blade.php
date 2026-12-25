<x-mail::digest-message>
<p class="dg-title">{{ __('alerts.problem.title') }}</p>

@if ($moved->isNotEmpty())
<p class="dg-heading">{{ __('alerts.problem.moved') }} ({{ $moved->count() }})</p>
@foreach ($moved as $item)
<p><a href="{{ $customerUrl($item->customerService->customer_id) }}">{{ $item->customerService->customer->short_name }}</a> – {{ $item->details['domain'] ?? $item->customerService->name }}</p>
@endforeach
@endif

@if ($servers->isNotEmpty())
<p class="dg-heading">{{ __('alerts.problem.servers') }} ({{ $servers->count() }})</p>
@foreach ($servers as $server)
<p>{{ $server->name }} – {{ $server->last_read_at === null ? __('alerts.problem.never') : __('alerts.problem.last_success', ['moment' => $server->last_read_at->format('d.m.Y H:i')]) }}</p>
@endforeach
@endif

@if ($services->isNotEmpty())
<p class="dg-heading">{{ __('alerts.problem.renewals') }} ({{ $services->count() }})</p>
@foreach ($services as $service)
<p><a href="{{ $customerUrl($service->customer_id) }}">{{ $service->customer->short_name }}</a> – {{ $service->name }}</p>
@endforeach
@endif

<x-mail::button :url="$panelUrl">{{ __('mail.open_panel') }}</x-mail::button>
</x-mail::digest-message>
