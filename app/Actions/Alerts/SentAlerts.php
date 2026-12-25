<?php

namespace App\Actions\Alerts;

use App\Enums\AlertKind;
use App\Models\SentAlert;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The memory of the one-time alerts: which records still have to be announced, and marking them
 * after the e-mail went out.
 */
class SentAlerts
{
    /**
     * The records not yet announced for their current date.
     *
     * @template TModel of Model
     *
     * @param  Collection<int, TModel>  $records
     * @param  Closure(TModel): CarbonInterface  $date
     * @return Collection<int, TModel>
     */
    public function unsent(AlertKind $kind, Collection $records, Closure $date): Collection
    {
        if ($records->isEmpty()) {
            return $records;
        }

        $sent = SentAlert::query()
            ->where('kind', $kind)
            ->whereIn('subject_id', $records->map(fn (Model $record): mixed => $record->getKey())->all())
            ->get()
            ->map(fn (SentAlert $alert): string => $alert->subject_id.'|'.$alert->on_date->toDateString())
            ->flip();

        /** @var Collection<int, TModel> $unsent */
        $unsent = $records
            ->reject(fn (Model $record): bool => $sent->has($record->getKey().'|'.$date($record)->toDateString()))
            ->values();

        return $unsent;
    }

    /**
     * @template TModel of Model
     *
     * @param  Collection<int, TModel>  $records
     * @param  Closure(TModel): CarbonInterface  $date
     */
    public function record(AlertKind $kind, Collection $records, Closure $date, CarbonInterface $now): void
    {
        foreach ($records as $record) {
            SentAlert::query()->firstOrCreate(
                ['kind' => $kind, 'subject_id' => $record->getKey(), 'on_date' => $date($record)->copy()->startOfDay()],
                ['sent_at' => $now],
            );
        }
    }
}
