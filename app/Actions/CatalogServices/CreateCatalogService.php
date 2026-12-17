<?php

namespace App\Actions\CatalogServices;

use App\Enums\Currency;
use App\Enums\ServiceType;
use App\Models\CatalogService;

class CreateCatalogService
{
    /**
     * Add a service to the catalog. `details` keeps only the keys of the type (the model drops the rest and blank
     * values); the price is in minor units.
     *
     * @param  array{type: ServiceType, name: string, price: int, currency: Currency, notes?: ?string, details?: array<string, mixed>|null}  $attributes
     */
    public function handle(array $attributes): CatalogService
    {
        return CatalogService::query()->create([
            'type' => $attributes['type'],
            'name' => $attributes['name'],
            'price' => $attributes['price'],
            'currency' => $attributes['currency'],
            'notes' => $attributes['notes'] ?? null,
            'details' => $attributes['type']->onlyCatalogDetails($attributes['details'] ?? []),
        ]);
    }
}
