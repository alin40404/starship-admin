@extends('system::layouts.app')

@section('title', __('system::frontend.home_title').' — '.(($siteBranding['name'] ?? '') ?: config('app.name', 'Starship')))

@section('content')
    <h1>{{ __('system::frontend.home_title') }}</h1>
    <p class="sub">{{ __('system::frontend.home_lede') }}</p>
    <div class="btn-row">
        @auth('member')
            @if (Route::has('member.account'))
                <a class="btn" href="{{ route('member.account') }}">{{ __('system::frontend.member_account') }}</a>
            @endif
            @if (Route::has('member.logout'))
                <form method="post" action="{{ route('member.logout') }}">
                    @csrf
                    <button class="btn btn--ghost" type="submit">{{ __('system::frontend.member_logout') }}</button>
                </form>
            @endif
        @else
            @if (Route::has('member.login'))
                <a class="btn" href="{{ route('member.login') }}">{{ __('system::frontend.member_login') }}</a>
            @endif
            @if (Route::has('member.register'))
                <a class="btn btn--ghost" href="{{ route('member.register') }}">{{ __('system::frontend.member_register') }}</a>
            @endif
        @endauth
    </div>
@endsection
