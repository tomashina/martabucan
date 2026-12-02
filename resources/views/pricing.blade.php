@extends('layouts.site')
@section('body-class', 'interior-page')
@push('styles')<link rel="stylesheet" href="/assets/css/pages.css?v={{ substr(hash_file('sha256', public_path('assets/css/pages.css')), 0, 16) }}">@endpush
@section('content')
<x-page-heading :site="$site" :eyebrow="$site['prices']['eyebrow']">
    <x-slot:heading>{{ $site['prices']['title'] }} <span class="serif-accent">{{ $site['prices']['accent'] }}</span></x-slot:heading>
    <x-rich-text :text="$site['prices']['note']" />
</x-page-heading>
<section class="section pricing-page" aria-label="{{ $site['ui']['pricing_label'] }}">
    <div class="container pricing-page-grid">
        <aside class="pricing-intro-card">
            <x-icon name="tooth" />
            <h2>{{ $site['prices']['aside_title'] }}</h2>
            <x-rich-text :text="$site['prices']['aside_text']" />
            <a class="button" href="{{ \App\Support\SiteLocale::url('home') }}#kontakt">{{ $site['ui']['book_exam'] }}</a>
            <div class="pricing-payment">
                <x-icon name="credit-card" />
                <h3>{{ $site['ui']['payments_title'] }}</h3>
                <p>{{ $site['contact']['payment_note'] }}</p>
                <p class="payment-methods">{{ $site['ui']['payment_methods'] }}</p>
            </div>
        </aside>
        <div class="price-list">
            @if($priceVersion)
                <div class="price-downloads">
                    <a class="button" href="{{ route(app()->getLocale() === 'de' ? 'de.pricing.xml' : 'pricing.xml') }}">{{ $site['ui']['price_xml'] }}</a>
                    <a class="text-link" href="{{ route(app()->getLocale() === 'de' ? 'de.pricing.archive' : 'pricing.archive') }}">{{ $site['ui']['price_archive'] }}</a>
                </div>
            @endif
            @if(collect($site['prices']['items'])->contains('anchor_unverified', true))
                <p class="price-footnote" id="price-reference-note">{{ $site['ui']['price_reference_note'] }}</p>
            @endif
            <div class="price-list-heading"><span>{{ $site['ui']['price_service'] }}</span><span>{{ $site['ui']['price_amount'] }}</span></div>
            @foreach(collect($site['prices']['items'])->groupBy(fn ($price) => trim($price['category'] ?? '')) as $category => $prices)
                <div class="price-category" @if($category !== '') role="group" aria-labelledby="price-category-{{ $loop->index }}" @endif>
                    @if($category !== '')<h2 class="price-category-title" id="price-category-{{ $loop->index }}">{{ $category }}</h2>@endif
                    @foreach($prices as $price)
                        <div class="price-row">
                            <div><h3>{{ $price['name'] }}</h3>@if(!empty($price['detail']))<p>{{ $price['detail'] }}</p>@endif</div>
                            <span class="price-amount">
                                @if($price['amount'] !== null && $price['amount'] !== '')
                                    <span class="price-current">@if($price['from'])<small>{{ $site['ui']['price_from'] }} </small>@endif{{ number_format((float) $price['amount'], 2, ',', '.') }} €</span>
                                    @if(!empty($price['special_sale_name']) && ($price['special_sale'] ?? false))<span class="price-sale">{{ $price['special_sale_name'] }}</span>@endif
                                    @if(isset($price['anchor_amount']) && $price['anchor_amount'] !== '')
                                        @php $anchorDate = \App\Support\PricePublication::anchorDate($site['prices'], $price); @endphp
                                        <span class="price-reference">
                                            <span class="price-reference-label">@if($anchorDate){{ $site['ui']['price_on_date'] }} <time datetime="{{ $anchorDate }}">{{ \Carbon\Carbon::parse($anchorDate)->format(app()->getLocale() === 'hr' ? 'd.m.Y.' : 'd.m.Y') }}</time>@else{{ $site['ui']['reference_price'] }}@endif</span>
                                            <span>{{ number_format((float) $price['anchor_amount'], 2, ',', '.') }} €@if(!empty($price['anchor_unverified']))<sup aria-describedby="price-reference-note">*</sup>@endif</span>
                                        </span>
                                    @endif
                                @else<span class="price-pending">{{ $site['ui']['price_on_request'] }}</span>@endif
                            </span>
                        </div>
                    @endforeach
                </div>
            @endforeach
            @if($site['prices']['tax_note'] || $site['prices']['valid_from'])
                <p class="price-footnote">{{ $site['prices']['tax_note'] }}@if($site['prices']['valid_from']) {{ $site['ui']['price_valid_from'] }} {{ \Carbon\Carbon::parse($site['prices']['valid_from'])->format('d. m. Y.') }}@endif</p>
            @endif
            <p class="price-footnote">{{ $site['ui']['price_disclaimer'] }}</p>
            <a class="text-link" href="mailto:{{ $site['contact']['email'] }}?subject={{ rawurlencode($site['ui']['price_email_subject']) }}">{{ $site['ui']['price_quote'] }}</a>
        </div>
    </div>
</section>
@endsection
