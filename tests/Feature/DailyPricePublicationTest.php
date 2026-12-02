<?php

namespace Tests\Feature;

use App\Models\PriceListVersion;
use App\Models\SiteContent;
use Carbon\CarbonImmutable;
use Database\Seeders\PriceListSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyPricePublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_zagreb_day_publishes_unchanged_prices_once_and_preserves_old_downloads(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-16 22:55:00', 'UTC'));
        $this->seed(PriceListSeeder::class);
        $originals = PriceListVersion::all()->keyBy('locale');
        $originalXml = $originals->map(fn ($version) => $version->xml());
        $this->artisan('prices:publish-daily')->assertSuccessful();
        $this->assertSame(2, PriceListVersion::count());

        // Still 16 November in UTC, but already 17 November in Croatia.
        $this->travelTo(CarbonImmutable::parse('2026-11-16 23:05:00', 'UTC'));
        $this->artisan('prices:publish-daily')->assertSuccessful();
        $this->assertSame(4, PriceListVersion::count());
        foreach (['hr' => '/cjenik.xml', 'de' => '/de/preise.xml'] as $locale => $url) {
            $latest = PriceListVersion::where('locale', $locale)->latest('id')->firstOrFail();
            $this->assertSame($originals[$locale]->payload, $latest->payload);
            $this->assertSame('2026-11-17', $latest->published_at->timezone('Europe/Zagreb')->toDateString());
            $this->assertNotSame($originals[$locale]->filename(), $latest->filename());
            $this->get($url)->assertRedirect(route('pricing.download', $latest));
            $this->assertSame($originalXml[$locale], $this->get(route('pricing.download', $originals[$locale]))->assertOk()->getContent());
            $xml = simplexml_load_string($this->get(route('pricing.download', $latest))->assertOk()->getContent());
            $this->assertSame('2026-11-17T00:05:00+01:00', (string) $xml->datum_objave);
            $this->assertSame('2026-11-16', (string) $xml->vrijedi_od);
            $this->assertSame('2026-09-10', (string) $xml->usluge->usluga[0]->sidrena_cijena['datum']);
        }

        $this->artisan('prices:publish-daily')->assertSuccessful();
        $this->travel(1)->hours();
        $this->artisan('prices:publish-daily')->assertSuccessful();
        $this->assertSame(4, PriceListVersion::count());

        $prices = SiteContent::section('prices');
        $prices['items'][0]['amount'] = 25;
        SiteContent::updateOrCreate(['key' => 'prices'], ['value' => $prices]);
        $this->assertSame(5, PriceListVersion::count());
        $this->artisan('prices:publish-daily')->assertSuccessful();
        $this->assertSame(5, PriceListVersion::count());

        $this->travelTo(CarbonImmutable::parse('2026-11-18 00:05:00', 'Europe/Zagreb'));
        $this->artisan('prices:publish-daily')->assertSuccessful();
        $this->assertSame(7, PriceListVersion::count());
        $this->assertSame('25.00', PriceListVersion::where('locale', 'hr')->latest('id')->firstOrFail()->payload['items'][0]['amount']);
    }

    public function test_external_daily_job_refreshes_both_downloads_once_and_reports_incomplete_data(): void
    {
        $this->seed(PriceListSeeder::class);
        $this->travel(1)->days();
        $result = $this->getJson('/cjenik/dnevna-objava')->assertOk();
        foreach (['hr', 'de'] as $locale) {
            $version = PriceListVersion::where('locale', $locale)->latest('id')->firstOrFail();
            $result->assertJsonPath("files.$locale.url", route('pricing.download', $version));
            $this->assertCount(36, simplexml_load_string($this->get(route('pricing.download', $version))->assertOk()->getContent())->usluge->usluga);
        }
        $this->getJson('/cjenik/dnevna-objava')->assertExactJson($result->json());
        $this->artisan('prices:publish-daily')->assertSuccessful();
        $this->assertSame(4, PriceListVersion::count());

        $prices = SiteContent::section('prices', 'de');
        $prices['items'][0]['amount'] = null;
        SiteContent::where('key', 'de.prices')->firstOrFail()->update(['value' => $prices]);
        $this->getJson('/cjenik/dnevna-objava')->assertStatus(503)->assertJsonMissingPath('files.de');
        $this->assertSame(4, PriceListVersion::count());
    }

    public function test_incomplete_locale_fails_without_replacing_its_history_and_other_locale_still_publishes(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-16 12:00:00', 'Europe/Zagreb'));
        $this->seed(PriceListSeeder::class);
        $original = PriceListVersion::where('locale', 'de')->firstOrFail();
        $xml = $original->xml();
        $prices = SiteContent::section('prices', 'de');
        $prices['items'][0]['anchor_amount'] = null;
        SiteContent::withoutEvents(fn () => SiteContent::where('key', 'de.prices')->firstOrFail()->update(['value' => $prices]));

        $this->travel(1)->days();
        $this->artisan('prices:publish-daily')
            ->expectsOutput('DE: cjenik nije potpun; dnevna XML verzija nije objavljena.')
            ->assertFailed();
        $this->assertSame(2, PriceListVersion::where('locale', 'hr')->count());
        $this->assertSame(1, PriceListVersion::where('locale', 'de')->count());
        $this->assertSame($xml, $this->get(route('pricing.download', $original))->assertOk()->getContent());
    }

    public function test_scheduler_retries_hourly_and_daylight_saving_repeat_does_not_duplicate_publication(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-24 23:55:00', 'Europe/Zagreb'));
        $this->seed(PriceListSeeder::class);
        $schedule = app(Schedule::class);

        // Both UTC instants are 02:05 locally during the autumn clock change.
        foreach (['2026-10-25 00:05:00', '2026-10-25 01:05:00'] as $utcTime) {
            $this->travelTo(CarbonImmutable::parse($utcTime, 'UTC'));
            $events = collect($schedule->dueEvents($this->app))
                ->filter(fn ($event) => str_contains($event->command ?? '', 'prices:publish-daily'));
            $this->assertCount(1, $events);
            $this->artisan('prices:publish-daily')->assertSuccessful();
            $this->assertSame(4, PriceListVersion::count());
        }

        $this->travel(1)->minutes();
        $this->assertCount(0, collect($schedule->dueEvents($this->app))
            ->filter(fn ($event) => str_contains($event->command ?? '', 'prices:publish-daily')));
    }
}
