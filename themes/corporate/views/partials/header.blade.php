<header class="site-header">
    <div class="site-header__inner">
        <a class="site-brand" href="{{ url('/') }}">
            <img
                class="site-brand__logo"
                src="{{ theme_asset('images/logo.png') }}"
                width="28"
                height="28"
                alt=""
            >
            <span>{{ ($siteBranding['name'] ?? '') ?: ($theme['title'] ?? 'Starship') }}</span>
        </a>

        <ul class="site-nav">
            <li>
                <a href="{{ url('/') }}" @class(['is-active' => request()->is('/')])>{{ __('theme::ui.nav_home') }}</a>
            </li>
            <li>
                <a href="{{ url('/') }}#solutions">{{ __('theme::ui.nav_solutions') }}</a>
            </li>
            <li>
                <a href="{{ url('/') }}#cases">{{ __('theme::ui.nav_cases') }}</a>
            </li>
            <li>
                <a href="{{ url('/') }}#about">{{ __('theme::ui.nav_about') }}</a>
            </li>
        </ul>

        <div class="site-header__actions">
            @php
                $navLanguages = isset($portalLanguages) && is_array($portalLanguages) && count($portalLanguages) > 0
                    ? $portalLanguages
                    : (class_exists(\Modules\System\App\Support\SystemI18n::class)
                        ? \Modules\System\App\Support\SystemI18n::portalLanguages()->values()->all()
                        : []);
                $activeLangCode = $currentLanguage['code'] ?? str_replace('_', '-', app()->getLocale());
                $activeLang = collect($navLanguages)->firstWhere('code', $activeLangCode) ?? ($navLanguages[0] ?? null);
            @endphp
            @if (count($navLanguages) > 2)
                <div class="site-locale site-locale--dropdown" aria-label="Language">
                    <details class="site-locale-dropdown">
                        <summary class="site-locale-dropdown__trigger">
                            <span>{{ $activeLang['native_name'] ?? $activeLangCode }}</span>
                            <span class="site-locale-dropdown__caret" aria-hidden="true">▾</span>
                        </summary>
                        <div class="site-locale-dropdown__menu" role="menu">
                            @foreach ($navLanguages as $lang)
                                <a
                                    href="{{ route('system.locale', ['locale' => $lang['code']]) }}"
                                    role="menuitem"
                                    @class(['is-active' => $activeLangCode === ($lang['code'] ?? '')])
                                >{{ $lang['native_name'] ?? $lang['code'] }}</a>
                            @endforeach
                        </div>
                    </details>
                </div>
            @elseif (count($navLanguages) > 0)
                <div class="site-locale" aria-label="Language">
                    @foreach ($navLanguages as $i => $lang)
                        @if ($i > 0)
                            <span class="site-locale__sep">/</span>
                        @endif
                        <a
                            href="{{ route('system.locale', ['locale' => $lang['code']]) }}"
                            @class(['is-active' => $activeLangCode === ($lang['code'] ?? '')])
                        >{{ $lang['native_name'] ?? $lang['code'] }}</a>
                    @endforeach
                </div>
            @endif

            @auth('member')
                <a
                    class="site-header__login"
                    href="{{ route('member.account') }}"
                    @class(['is-active' => request()->is('member/account')])
                >{{ __('theme::ui.nav_account') }}</a>
                <form class="site-header__logout" method="post" action="{{ route('member.logout') }}">
                    @csrf
                    <button type="submit">{{ __('theme::ui.nav_logout') }}</button>
                </form>
            @else
                <a
                    class="site-header__login"
                    href="{{ route('member.login') }}"
                    @class(['is-active' => request()->is('member/login')])
                >
                    <svg class="site-header__login-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M10 17l5-5-5-5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M15 12H3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                        <path d="M15 4h4a2 2 0 012 2v12a2 2 0 01-2 2h-4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                    </svg>
                    {{ __('theme::ui.nav_login') }}
                </a>
            @endauth
        </div>
    </div>
</header>
