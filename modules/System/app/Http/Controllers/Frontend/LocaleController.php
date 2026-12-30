<?php

namespace Modules\System\App\Http\Controllers\Frontend;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cookie;
use Modules\System\App\Support\SystemI18n;

class LocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        $matched = SystemI18n::findByIdentifier($locale, true);
        if ($matched === null) {
            abort(404);
        }

        $canonicalCode = (string) ($matched['code'] ?? 'zh-CN');
        $request->session()->put('locale', $canonicalCode);

        $minutes = 60 * 24 * 365;

        return redirect()
            ->to($this->safeBackUrl($request))
            ->withCookie(Cookie::make('locale', $canonicalCode, $minutes));
    }

    protected function safeBackUrl(Request $request): string
    {
        $fallback = url('/');
        $previous = url()->previous();

        if (! is_string($previous) || $previous === '') {
            return $fallback;
        }

        if (! str_starts_with($previous, $request->getSchemeAndHttpHost())) {
            return $fallback;
        }

        // 避免切完语言又停在 /locale/...
        if (str_contains(parse_url($previous, PHP_URL_PATH) ?? '', '/locale/')) {
            return $fallback;
        }

        return $previous;
    }
}
