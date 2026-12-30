<?php

namespace Modules\System\App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\View;
use Modules\System\App\Support\SiteConfig;
use Modules\System\App\Support\SystemI18n;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class SetLocale
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $isAdminApi = $this->isAdminApiRequest($request);
        $current = $this->resolveLanguage($request, ! $isAdminApi);
        $laravelLocale = (string) (($current['laravel_locale'] ?? '') ?: 'zh_CN');

        App::setLocale($laravelLocale);

        // 将当前语言（含 direction）、前台可见语言列表及站点多语言品牌信息共享给全部 Blade 视图
        if (! $isAdminApi) {
            $siteBranding = [];
            try {
                $siteBranding = SiteConfig::branding((string) ($current['code'] ?? ''));
            } catch (Throwable) {
                // 安装前或未建表时安全忽略
            }

            View::share([
                'currentLanguage' => $current,
                'portalLanguages' => SystemI18n::portalLanguages()->values()->all(),
                'siteBranding' => $siteBranding,
            ]);
        }

        return $next($request);
    }

    /**
     * @return array<string, mixed>
     */
    protected function resolveLanguage(Request $request, bool $portalOnly): array
    {
        // admin-api：只认 Accept-Language，避免前台 /locale 写入的 cookie/session 盖过管理端语言
        if (! $portalOnly) {
            return $this->fromAcceptLanguage($request, false)
                ?? SystemI18n::defaultLanguage(false);
        }

        // 前台 web / 公开 api：cookie → session → Accept-Language → 默认
        $cookieLocale = $request->cookie('locale');
        if (is_string($cookieLocale) && $cookieLocale !== '') {
            $matched = SystemI18n::findByIdentifier($cookieLocale, true);
            if ($matched !== null) {
                return $matched;
            }
        }

        if ($request->hasSession()) {
            $sessionLocale = $request->session()->get('locale');
            if (is_string($sessionLocale) && $sessionLocale !== '') {
                $matched = SystemI18n::findByIdentifier($sessionLocale, true);
                if ($matched !== null) {
                    return $matched;
                }
            }
        }

        return $this->fromAcceptLanguage($request, true)
            ?? SystemI18n::defaultLanguage(true);
    }

    protected function isAdminApiRequest(Request $request): bool
    {
        return $request->is('admin-api', 'admin-api/*');
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function fromAcceptLanguage(Request $request, bool $portalOnly): ?array
    {
        foreach (SystemI18n::parseAcceptLanguage($request) as $tag) {
            $matched = SystemI18n::findByIdentifier($tag, $portalOnly, true);
            if ($matched !== null) {
                return $matched;
            }
        }

        return null;
    }
}
