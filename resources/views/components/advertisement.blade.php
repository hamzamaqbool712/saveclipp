@props(['placement', 'page' => null, 'adminPreview' => false])
@php
    $pageKey = $page ?: request()->route()?->getName();
    $advertisementService = app(\App\Services\AdvertisementService::class);
    $mode = $advertisementService->mode();
    $advertisements = $advertisementService->forPlacement($placement, $pageKey, $adminPreview);
    if ($adminPreview && $advertisements->isEmpty()) {
        $default = collect($advertisementService->dummyDefaults())->firstWhere('placement', $placement);
        if ($default) {
            $advertisements = collect([\App\Models\Advertisement::make(array_merge($default, ['provider' => 'dummy', 'is_enabled' => true]))]);
        }
    }
@endphp
@foreach($advertisements as $advertisement)
    @if($mode === 'dummy' || ($adminPreview && $advertisement->provider === 'dummy'))
        @php
            $size = $advertisement->size ?: 'responsive';
            $variant = match ($advertisement->placement) {
                'blog_sidebar', 'in_article' => 'violet',
                'dashboard', 'history' => 'mint',
                'footer' => 'sunset',
                default => 'blue',
            };
            $deviceClasses = collect(['desktop' => $advertisement->desktop_enabled ?? true, 'tablet' => $advertisement->tablet_enabled ?? true, 'mobile' => $advertisement->mobile_enabled ?? true])->filter()->keys()->map(fn ($device) => 'ad-device-'.$device)->implode(' ');
        @endphp
        <div class="ad-slot ad-slot-{{ $size }} {{ $deviceClasses }}" data-ad-placement="{{ $advertisement->placement }}" data-ad-mode="dummy">
            <div class="ad-demo-card ad-demo-{{ $variant }}" role="complementary" aria-label="Advertisement demo">
                <span class="ad-demo-label">Advertisement · Demo</span>
                <div class="ad-demo-content">
                    @if($advertisement->image_url)
                        <img src="{{ $advertisement->image_url }}" alt="" class="ad-demo-image" loading="lazy">
                    @else
                        <span class="ad-demo-mark" aria-hidden="true"><svg viewBox="0 0 32 32" fill="none"><path d="M8 21.5 13.5 16 17 19.5 23.5 13 26 15.5V25H8v-3.5Z" fill="currentColor" opacity=".8"/><circle cx="12" cy="11" r="2.5" fill="currentColor"/><path d="M7 6.5h18a2.5 2.5 0 0 1 2.5 2.5v14a2.5 2.5 0 0 1-2.5 2.5H7A2.5 2.5 0 0 1 4.5 23V9A2.5 2.5 0 0 1 7 6.5Z" stroke="currentColor" stroke-width="1.5"/></svg></span>
                    @endif
                    <div class="ad-demo-copy"><strong>{{ $advertisement->title ?: $advertisement->name }}</strong><p>{{ $advertisement->description ?: 'A thoughtful sample advertisement for this placement.' }}</p><button type="button" class="ad-demo-action" tabindex="-1" aria-disabled="true">Learn more <span aria-hidden="true">→</span></button></div><span class="ad-demo-spark" aria-hidden="true"></span>
                </div>
            </div>
        </div>
    @elseif($mode === 'live' && $advertisement->code && ($advertisement->provider !== 'adsense' || config('admin.allow_custom_ad_html')))
        @php($safeCode = preg_replace(['/<!--[\s\S]*?-->/i', '/<script\b[^>]*>[\s\S]*?<\/script>/i', '/\son\w+\s*=\s*(["\']).*?\1/i', '/javascript:/i'], '', $advertisement->code))
        <div class="ad-slot ad-slot-{{ $advertisement->size ?: 'responsive' }}" data-ad-placement="{{ $advertisement->placement }}" data-ad-mode="live">{!! $safeCode !!}</div>
    @endif
@endforeach
