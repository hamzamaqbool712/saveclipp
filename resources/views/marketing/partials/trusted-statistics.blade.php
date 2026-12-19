@php($ratingSettings = [...($ratingSettings ?? []), 'endpoint' => route('ratings.store')])
@if(($trustedStatistics['enabled'] ?? false) && !empty($trustedStatistics['cards']))
    <section id="trusted-statistics" class="trusted-statistics soft-section" style="--trusted-bg: {{ $trustedStatistics['colors']['background'] ?? '#f7f5ff' }}; --trusted-heading: {{ $trustedStatistics['colors']['heading'] ?? '#111936' }}; --trusted-description: {{ $trustedStatistics['colors']['description'] ?? '#68728f' }}; --trusted-number: {{ $trustedStatistics['colors']['number'] ?? '#5b21d6' }}; --trusted-icon-bg: {{ $trustedStatistics['colors']['icon_background'] ?? '#eee7ff' }}; --trusted-section-padding: {{ $trustedStatistics['appearance']['section_padding'] ?? 64 }}px; --trusted-card-padding: {{ $trustedStatistics['appearance']['card_padding'] ?? 24 }}px; --trusted-card-radius: {{ $trustedStatistics['appearance']['card_radius'] ?? 16 }}px; --trusted-columns: {{ $trustedStatistics['appearance']['columns'] ?? 4 }};">
        <div class="section-shell">
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-3xl font-semibold tracking-tight sm:text-4xl" style="color: var(--trusted-heading)">{{ $trustedStatistics['heading'] }}</h2>
                <p class="mt-2 text-base leading-7" style="color: var(--trusted-description)">{{ $trustedStatistics['description'] }}</p>
            </div>

            <div class="trusted-stat-grid mt-8">
                @foreach($trustedStatistics['cards'] as $card)
                    <article class="trusted-stat-card" style="--trusted-card: {{ $card['card_background'] ?? ($trustedStatistics['colors']['card'] ?? '#ffffff') }}; --trusted-border: {{ $trustedStatistics['colors']['border'] ?? '#e5e7f1' }}; --trusted-card-text: {{ $card['card_text_color'] ?? ($trustedStatistics['colors']['heading'] ?? '#111936') }}; --trusted-card-icon: {{ $card['icon_color'] ?? ($trustedStatistics['colors']['number'] ?? '#5b21d6') }};" x-data="statCounter(@js($card['value']), @js($card['numeric_value']), @js($card['metric'] ?? $card['key']), @js($card['animate']), @js($trustedStatistics['appearance']['counter_duration'] ?? 900))" x-init="init($el)">
                        <span class="trusted-stat-icon"><i data-lucide="{{ $card['icon'] }}" aria-hidden="true"></i></span>
                        <strong class="trusted-stat-value" data-user-rating-value="{{ ($card['key'] ?? '') === 'user_rating' ? 'true' : 'false' }}" x-text="display">{{ $card['value'] }}</strong>
                        <span class="trusted-stat-title">{{ $card['title'] }}</span>
                        @if(!empty($card['description']))<span class="trusted-stat-description">{{ $card['description'] }}</span>@endif
                        @if(($card['key'] ?? '') === 'user_rating' && ($ratingSettings['enabled'] ?? false) && ($ratingSettings['homepage_link_visible'] ?? true))
                            <button type="button" class="mt-3 inline-flex items-center justify-center gap-1 text-xs font-semibold text-purple transition hover:gap-2" @click="$dispatch('open-rating-popup')">Rate your experience <i data-lucide="arrow-right" class="h-3.5 w-3.5"></i></button>
                        @endif
                    </article>
                @endforeach
            </div>

            @if($trustedStatistics['illustrative'] ?? false)
            @endif
        </div>
    </section>
    <div x-data="ratingPopup(@js($ratingSettings ?? []))" @open-rating-popup.window="openPopup()" x-cloak>
        <div x-show="open" x-transition.opacity class="fixed inset-0 z-[100] grid place-items-end justify-center bg-[#101638]/55 p-3 sm:place-items-center sm:p-6" @click.self="closePopup()" @keydown.escape.window="closePopup()" role="dialog" aria-modal="true" aria-label="Rate your experience">
            <div x-show="open" x-transition:enter="transition duration-[var(--rating-duration)] ease-out" x-transition:enter-start="translate-y-8 opacity-0 sm:translate-y-0 sm:scale-95" x-transition:enter-end="translate-y-0 opacity-100 sm:scale-100" class="w-full max-w-[480px] rounded-3xl border border-violet-100 bg-white p-6 text-ink shadow-2xl dark:border-slate-700 dark:bg-slate-900 dark:text-white" style="--rating-duration: {{ $ratingSettings['animation_duration'] ?? 400 }}ms">
                <div class="flex items-start justify-between gap-4"><div><h2 class="text-xl font-semibold" x-text="settings.popup_heading"></h2><p class="mt-2 text-sm text-ink-soft" x-text="settings.popup_description"></p></div><button type="button" class="grid h-9 w-9 place-items-center rounded-full border border-slate-200 text-ink-soft transition hover:text-ink dark:border-slate-700 dark:text-slate-300" @click="closePopup()" aria-label="Close rating dialog"><i data-lucide="x" class="h-4 w-4"></i></button></div>
                <div x-show="!success">
                <div class="mt-6 flex justify-center gap-2" role="radiogroup" aria-label="Select your rating"><template x-for="score in 5" :key="score"><button type="button" class="grid h-11 w-11 place-items-center rounded-xl transition hover:scale-105" :class="selected === score ? 'bg-violet-100 dark:bg-violet-950/50' : ''" :style="`color: ${settings.star_color}`" @click="select(score)" :aria-label="labels[score]" :aria-checked="selected === score" role="radio"><i data-lucide="star" class="h-8 w-8" :class="selected >= score ? 'fill-current' : ''"></i></button></template></div>
                <p class="mt-2 text-center text-sm font-medium text-ink-soft" x-text="selected ? labels[selected] : 'Select your rating'"></p>
                <textarea x-show="settings.feedback_enabled" x-model="comment" rows="3" maxlength="2000" class="mt-5 w-full resize-none rounded-xl border border-slate-200 bg-transparent px-4 py-3 text-sm outline-none transition focus:border-purple dark:border-slate-700" placeholder="Share your feedback, suggestions or issues..." :required="settings.feedback_required"></textarea>
                <p x-show="error" x-text="error" class="mt-3 text-sm font-medium text-rose-600" role="alert"></p>
                <div class="mt-5 flex items-center gap-3"><button type="button" class="min-h-12 flex-1 rounded-xl bg-gradient-to-r from-violet-500 to-indigo-500 px-4 py-3 text-sm font-semibold text-white shadow-lg shadow-violet-200 transition disabled:cursor-not-allowed disabled:opacity-50 dark:shadow-none" :disabled="!selected || submitting" @click="submit()"><span x-text="submitting ? 'Submitting...' : settings.submit_label"></span></button><button type="button" class="shrink-0 px-2 text-sm font-semibold text-ink-soft" @click="closePopup()" x-text="settings.not_now_label"></button></div>
                </div>
                <div x-show="success" x-transition class="py-8 text-center"><span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-emerald-100 text-emerald-600"><i data-lucide="check" class="h-7 w-7"></i></span><h3 class="mt-4 text-lg font-semibold" x-text="settings.thank_you_heading"></h3><p class="mt-2 text-sm text-ink-soft" x-text="settings.thank_you_description"></p><button type="button" class="mt-6 rounded-xl bg-emerald-600 px-6 py-3 text-sm font-semibold text-white" @click="closePopup()">Done</button></div>
            </div>
        </div>
    </div>
@endif
