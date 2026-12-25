<x-mail::digest-message>
@foreach (['down' => $down, 'recovered' => $recovered] as $section => $incidents)
@if ($incidents->isNotEmpty())
<p class="dg-heading">{{ __('alerts.site.'.$section) }} ({{ $incidents->count() }})</p>
<table class="dg-table" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<th class="dg-th" width="30%" style="width: 30%;">{{ __('mail.column.customer') }}</th>
<th class="dg-th" width="40%" style="width: 40%;">{{ __('mail.column.site') }}</th>
<th class="dg-th" width="30%" style="width: 30%;">{{ __($section === 'down' ? 'mail.column.down_since' : 'mail.column.up_since') }}</th>
</tr>
@foreach ($incidents as $incident)
<tr>
<td class="dg-td"><a href="{{ $customerUrl($incident->item->customerService->customer_id) }}">{{ $incident->item->customerService->customer->short_name }}</a></td>
<td class="dg-td">{{ $incident->domain }}@if ($section === 'down' && $incident->reason)<span class="dg-note" style="color: #55555b;">{{ $incident->reason }}</span>@endif</td>
<td class="dg-td dg-nowrap">{{ ($section === 'down' ? $incident->started_at : $incident->ended_at)->format('d.m.Y H:i') }}</td>
</tr>
@endforeach
</table>
@endif
@endforeach

<x-mail::button :url="$panelUrl">{{ __('mail.open_panel') }}</x-mail::button>
</x-mail::digest-message>
