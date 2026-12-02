<?php

use App\Models\SiteContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function () {
            foreach (['prices', 'de.prices'] as $key) {
                $record = SiteContent::where('key', $key)->lockForUpdate()->first();
                $prices = $record?->value;
                if (($prices['anchor_date'] ?? null) !== '2026-11-16' ||
                    ($prices['valid_from'] ?? null) !== '2026-11-16') continue;

                $prices['anchor_date'] = '2026-09-10';
                foreach ($prices['items'] as $index => $item) {
                    if (empty($item['anchor_date'])) $prices['items'][$index]['anchor_unverified'] = true;
                }
                $record->update(['value' => $prices]);
            }

            $record = SiteContent::where('key', 'ui')->first();
            if (($record?->value['price_on_date'] ?? null) === 'Cijena na') {
                $record->update(['value' => array_replace($record->value, ['price_on_date' => 'Cijena na dan'])]);
            }
        });
    }

    public function down(): void
    {
        // Published versions are permanent. Later editorial changes must survive a rollback.
    }
};
