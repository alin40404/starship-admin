<header class="site-header">
    <div class="container site-header__inner">
        <a class="site-brand" href="{{ url('/') }}">
            <img
                class="site-brand__logo"
                src="{{ theme_asset('images/logo.svg') }}"
                width="28"
                height="28"
                alt=""
            >
            <span>{{ ($siteBranding['name'] ?? '') ?: ($theme['title'] ?? 'Starship') }}</span>
            <span class="site-brand__tagline">Hello · Default</span>
        </a>
        <ul class="site-nav">
            <li>
                <a href="{{ url('/') }}" @class(['is-active' => request()->is('/')])>{{ __('theme::ui.nav_home') }}</a>
            </li>
            @auth('member')
                <li>
                    <a
                        href="{{ route('member.account') }}"
                        @class(['is-active' => request()->is('member/account')])
                    >{{ __('theme::ui.nav_account') }}</a>
                </li>
                <li>
                    <form class="site-nav__logout" method="post" action="{{ route('member.logout') }}">
                        @csrf
                        <button type="submit">{{ __('theme::ui.nav_logout') }}</button>
                    </form>
                </li>
            @else
                <li>
                    <a
                        href="{{ route('member.login') }}"
                        @class(['is-active' => request()->is('member/login')])
                    >{{ __('theme::ui.nav_login') }}</a>
                </li>
                <li>
                    <a
                        href="{{ route('member.register') }}"
                        @class(['is-active' => request()->is('member/register')])
                    >{{ __('theme::ui.nav_register') }}</a>
                </li>
            @endauth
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
                <li class="site-locale site-locale--dropdown" aria-label="Language">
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
                </li>
            @elseif (count($navLanguages) > 0)
                <li class="site-locale" aria-label="Language">
                    @foreach ($navLanguages as $i => $lang)
                        @if ($i > 0)
                            <span class="site-locale__sep">/</span>
                        @endif
                        <a
                            href="{{ route('system.locale', ['locale' => $lang['code']]) }}"
                            @class(['is-active' => $activeLangCode === ($lang['code'] ?? '')])
                        >{{ $lang['native_name'] ?? $lang['code'] }}</a>
                    @endforeach
                </li>
            @endif
        </ul>
    </div>
</header>
