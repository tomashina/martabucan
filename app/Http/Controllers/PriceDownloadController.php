<?php

namespace App\Http\Controllers;

use App\Models\PriceListVersion;
use App\Models\SiteContent;
use App\Support\PricePublication;
use App\Support\SiteLocale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\View\View;

class PriceDownloadController
{
    public function daily(PricePublication $publication): JsonResponse
    {
        $files = [];
        foreach (array_keys(SiteLocale::LANGUAGES) as $locale) {
            $version = $publication->publish($locale, ensureToday: true);
            if ($version) $files[$locale] = [
                'url' => route('pricing.download', $version),
                'published_at' => $version->published_at->timezone('Europe/Zagreb')->toIso8601String(),
            ];
        }

        $complete = count($files) === count(SiteLocale::LANGUAGES);
        return response()->json(['files' => $files], $complete ? 200 : 503, ['Cache-Control' => 'no-store']);
    }

    public function current(PricePublication $publication): RedirectResponse
    {
        $version = $publication->current(app()->getLocale());
        abort_unless($version, 503, 'Cjenik za preuzimanje još nije potpun.');
        return redirect()->route('pricing.download', $version)->header('Cache-Control', 'no-store');
    }

    public function download(PriceListVersion $version): Response
    {
        return response($version->xml(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$version->filename().'"',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
            'Access-Control-Allow-Origin' => '*',
        ]);
    }

    public function archive(): View
    {
        $site = SiteContent::allSections(app()->getLocale());
        return view('pricing-archive', [
            'site' => $site, 'title' => $site['ui']['price_archive'],
            'versions' => PriceListVersion::where('locale', app()->getLocale())->latest('id')->paginate(20),
        ]);
    }
}
