@php
    use App\Support\Money;
@endphp
<x-mail::digest-message>
<p class="dg-title">{{ __('alerts.due.title') }} – {{ $date->format('d.m.Y') }}</p>

@foreach (['overdue' => $overdue, 'charges' => $due] as $section => $charges)
@if ($charges->isNotEmpty())
<p class="dg-heading">{{ __('alerts.due.'.$section) }} ({{ $charges->count() }})</p>
<table class="dg-table" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<th class="dg-th" width="28%" style="width: 28%;">{{ __('mail.column.customer') }}</th>
<th class="dg-th" width="34%" style="width: 34%;">{{ __('mail.column.service') }}</th>
<th class="dg-th dg-num" width="18%" style="width: 18%;">{{ __('mail.column.remaining') }}</th>
<th class="dg-th" width="20%" style="width: 20%;">{{ __($section === 'overdue' ? 'mail.column.overdue' : 'mail.column.due') }}</th>
</tr>
@foreach ($charges as $charge)
<tr>
<td class="dg-td"><a href="{{ $customerUrl($charge->customer_id) }}">{{ $charge->customer->short_name }}</a></td>
<td class="dg-td">{{ $charge->description }}@if (in_array($charge->id, $withoutReminderAddress, true))<span class="dg-note" style="color: #55555b;">{{ __('alerts.due.no_reminder_email') }}</span>@endif</td>
<td class="dg-td dg-num">{{ (new Money($charge->remainingAmount(), $charge->currency))->format() }}</td>
<td class="dg-td dg-nowrap">{{ $charge->due_date->format('d.m.Y') }}@if ($section === 'overdue')<br>@include('mail.digest.badge', ['color' => 'danger', 'label' => __('charges.overdue_days', ['count' => $charge->daysOverdue()])])@endif</td>
</tr>
@endforeach
</table>
@endif
@endforeach

@if ($freeServices->isNotEmpty())
<p class="dg-heading">{{ __('alerts.due.free') }} ({{ $freeServices->count() }})</p>
<p class="dg-hint">{{ __('alerts.due.free_question') }}</p>
<table class="dg-table" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<th class="dg-th" width="30%" style="width: 30%;">{{ __('mail.column.customer') }}</th>
<th class="dg-th" width="50%" style="width: 50%;">{{ __('mail.column.service') }}</th>
<th class="dg-th" width="20%" style="width: 20%;">{{ __('mail.column.ends') }}</th>
</tr>
@foreach ($freeServices as $service)
<tr>
<td class="dg-td"><a href="{{ $customerUrl($service->customer_id) }}">{{ $service->customer->short_name }}</a></td>
<td class="dg-td">{{ $service->name }}</td>
<td class="dg-td dg-nowrap">{{ $service->end_date->format('d.m.Y') }}</td>
</tr>
@endforeach
</table>
@endif

@foreach (['ssl' => [$certificates, 'ssl_expires_at'], 'domains' => [$domains, 'registration_expires_at']] as $section => [$items, $column])
@if ($items->isNotEmpty())
<p class="dg-heading">{{ __('alerts.due.'.$section) }} ({{ $items->count() }})</p>
<table class="dg-table" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<th class="dg-th" width="30%" style="width: 30%;">{{ __('mail.column.customer') }}</th>
<th class="dg-th" width="50%" style="width: 50%;">{{ __('mail.column.domain') }}</th>
<th class="dg-th" width="20%" style="width: 20%;">{{ __('mail.column.ends') }}</th>
</tr>
@foreach ($items as $item)
<tr>
<td class="dg-td"><a href="{{ $customerUrl($item->customerService->customer_id) }}">{{ $item->customerService->customer->short_name }}</a></td>
<td class="dg-td">{{ $item->details['domain'] ?? $item->customerService->name }}</td>
<td class="dg-td dg-nowrap">{{ $item->{$column}->format('d.m.Y') }}@if ($section === 'domains' && $item->{$column}->toDateString() < $date->toDateString())<br>@include('mail.digest.badge', ['color' => 'danger', 'label' => __('alerts.due.expired')])@endif</td>
</tr>
@endforeach
</table>
@endif
@endforeach

<x-mail::button :url="$panelUrl">{{ __('mail.open_panel') }}</x-mail::button>
</x-mail::digest-message>
