<?php

namespace Modules\System\App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Modules\System\App\Models\Language;
use Throwable;

/**
 * 底座通用国际化语言服务：
 * - 纯数组缓存（兼容禁用 PHP 对象反序列化的缓存驱动，避免 __PHP_Incomplete_Class）；
 * - 数据库未就绪（如 /install 安装前）时优雅回退内置默认语言，且不污染缓存；
 * - 统一桥接 BCP-47（zh-CN / en-US）与 Laravel 语言包目录（zh_CN / en）。
 */
final class SystemI18n
{
    public const CACHE_KEY_ACTIVE = 'system.i18n.active_languages_v1';

    public const CACHE_KEY_PORTAL = 'system.i18n.portal_languages_v1';

    /**
     * @return list<array<string, mixed>>
     */
    private static function builtinFallbackRows(): array
    {
        return [
            [
                'id' => 0,
                'code' => 'zh-CN',
                'laravel_locale' => 'zh_CN',
                'name' => '简体中文',
                'native_name' => '简体中文',
                'direction' => 'ltr',
                'fallback_code' => null,
                'is_default' => 1,
                'is_required' => 1,
                'sort' => 10,
                'enabled' => 1,
                'portal_enabled' => 1,
                'lock_version' => 0,
            ],
            [
                'id' => 0,
                'code' => 'en-US',
                'laravel_locale' => 'en',
                'name' => '英文',
                'native_name' => 'English',
                'direction' => 'ltr',
                'fallback_code' => 'zh-CN',
                'is_default' => 0,
                'is_required' => 1,
                'sort' => 20,
                'enabled' => 1,
                'portal_enabled' => 1,
                'lock_version' => 0,
            ],
        ];
    }

    /**
     * 获取全局启用语言列表（enabled = 1），供后台 <I18nInput />、登录页及 admin-api 判定使用。
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function activeLanguages(): Collection
    {
        $cached = Cache::get(self::CACHE_KEY_ACTIVE);
        if (is_array($cached) && $cached !== []) {
            return collect($cached);
        }

        try {
            $rows = Language::query()
                ->where('enabled', 1)
                ->orderByDesc('is_default')
                ->orderBy('sort')
                ->orderBy('id')
                ->get([
                    'id',
                    'code',
                    'laravel_locale',
                    'name',
                    'native_name',
                    'direction',
                    'fallback_code',
                    'is_default',
                    'is_required',
                    'sort',
                    'enabled',
                    'portal_enabled',
                    'lock_version',
                ])
                ->toArray();

            if ($rows !== []) {
                Cache::put(self::CACHE_KEY_ACTIVE, $rows, 3600);

                return collect($rows);
            }
        } catch (Throwable) {
            // 安装前或未迁移时优雅回退内置默认语言，不写入缓存
        }

        return collect(self::builtinFallbackRows());
    }

    /**
     * 获取前台可见语言列表（enabled = 1 && portal_enabled = 1），供门户/H5/Blade 主题切换器使用。
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function portalLanguages(): Collection
    {
        $cached = Cache::get(self::CACHE_KEY_PORTAL);
        if (is_array($cached) && $cached !== []) {
            return collect($cached);
        }

        try {
            $rows = Language::query()
                ->where('enabled', 1)
                ->where('portal_enabled', 1)
                ->orderByDesc('is_default')
                ->orderBy('sort')
                ->orderBy('id')
                ->get([
                    'id',
                    'code',
                    'laravel_locale',
                    'name',
                    'native_name',
                    'direction',
                    'fallback_code',
                    'is_default',
                    'is_required',
                    'sort',
                    'enabled',
                    'portal_enabled',
                    'lock_version',
                ])
                ->toArray();

            if ($rows !== []) {
                Cache::put(self::CACHE_KEY_PORTAL, $rows, 3600);

                return collect($rows);
            }
        } catch (Throwable) {
            // 安装前或未迁移时优雅回退内置默认语言，不写入缓存
        }

        return collect(self::builtinFallbackRows());
    }

    public static function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY_ACTIVE);
        Cache::forget(self::CACHE_KEY_PORTAL);
    }

    public static function defaultLanguage(bool $portalOnly = false): array
    {
        $list = $portalOnly ? self::portalLanguages() : self::activeLanguages();
        $default = $list->firstWhere('is_default', 1);
        if (is_array($default)) {
            return $default;
        }

        $first = $list->first();

        return is_array($first) ? $first : self::builtinFallbackRows()[0];
    }

    public static function defaultCode(bool $portalOnly = false): string
    {
        return (string) (self::defaultLanguage($portalOnly)['code'] ?? 'zh-CN');
    }

    /**
     * 按 BCP-47 码、laravel_locale、下划线/连字符互转查找语言配置；
     * 仅在 Accept-Language 等模糊协商场景下开启 $allowPrefix 允许主语言前缀回退（避免 zh-TW 误命中 zh-CN）。
     *
     * @return array<string, mixed>|null
     */
    public static function findByIdentifier(
        string $identifier,
        bool $portalOnly = false,
        bool $allowPrefix = false,
    ): ?array {
        $raw = trim($identifier);
        if ($raw === '') {
            return null;
        }

        $normalized = strtolower(str_replace('_', '-', $raw));
        $primaryPrefix = explode('-', $normalized)[0];
        $list = $portalOnly ? self::portalLanguages() : self::activeLanguages();

        // 1. 精确匹配 code 或 laravel_locale（忽略大小写与 _/- 差异）
        foreach ($list as $lang) {
            $code = strtolower(str_replace('_', '-', (string) ($lang['code'] ?? '')));
            $laravel = strtolower(str_replace('_', '-', (string) ($lang['laravel_locale'] ?? '')));
            if ($normalized === $code || ($laravel !== '' && $normalized === $laravel)) {
                return $lang;
            }
        }

        // 2. 仅模糊协商时允许前缀匹配（如 en-GB -> en-US, zh-SG -> zh-CN, ar -> ar-AE）
        if ($allowPrefix && $primaryPrefix !== '') {
            foreach ($list as $lang) {
                $code = strtolower(str_replace('_', '-', (string) ($lang['code'] ?? '')));
                $langPrefix = explode('-', $code)[0];
                if ($langPrefix === $primaryPrefix) {
                    return $lang;
                }
            }
        }

        return null;
    }

    /**
     * 从 Accept-Language 请求头按权重顺序提取候选语言码列表。
     *
     * @return list<string>
     */
    public static function parseAcceptLanguage(Request $request): array
    {
        $header = trim((string) $request->header('Accept-Language', ''));
        if ($header === '') {
            return [];
        }

        $candidates = [];
        foreach (explode(',', $header) as $index => $part) {
            $segments = explode(';', trim($part));
            $tag = trim($segments[0] ?? '');
            if ($tag === '' || $tag === '*') {
                continue;
            }

            $q = 1.0;
            foreach (array_slice($segments, 1) as $param) {
                $kv = explode('=', trim($param), 2);
                if (count($kv) === 2 && strtolower(trim($kv[0])) === 'q') {
                    $parsed = filter_var(trim($kv[1]), FILTER_VALIDATE_FLOAT);
                    if ($parsed !== false) {
                        $q = max(0.0, min(1.0, (float) $parsed));
                    }
                }
            }

            if ($q > 0.0) {
                $candidates[] = ['tag' => $tag, 'q' => $q, 'order' => $index];
            }
        }

        usort($candidates, static fn (array $a, array $b): int => $b['q'] <=> $a['q'] ?: $a['order'] <=> $b['order']);

        return array_values(array_column($candidates, 'tag'));
    }

    /**
     * 从 Accept-Language 请求头提取优先语言码（如 en-US,en;q=0.9 -> en-US）。
     */
    public static function preferredLocale(Request $request): ?string
    {
        $list = self::parseAcceptLanguage($request);

        return $list[0] ?? null;
    }

    /**
     * 未手填 laravel_locale 时从 BCP-47 自动派生 Laravel 语言包目录名。
     */
    public static function deriveLaravelLocale(string $code): string
    {
        $normalized = str_replace('_', '-', trim($code));
        $lower = strtolower($normalized);

        if ($lower === 'en' || str_starts_with($lower, 'en-')) {
            return 'en';
        }
        if ($lower === 'zh-cn' || $lower === 'zh') {
            return 'zh_CN';
        }
        if ($lower === 'zh-tw' || $lower === 'zh-hk') {
            return str_replace('-', '_', $normalized);
        }

        $parts = explode('-', $normalized);
        if (count($parts) === 2) {
            return strtolower($parts[0]).'_'.strtoupper($parts[1]);
        }

        return strtolower($parts[0]);
    }

    /**
     * 按当前已启用语言列表规范化并校验多语言 JSON 字段。
     *
     * @param  array<string, mixed>|null  $input
     * @return array<string, string>
     *
     * @throws ValidationException
     */
    public static function normalizeAndValidate(
        ?array $input,
        string $field = 'i18n',
        int $maxLen = 100,
        bool $enforceRequired = true,
    ): array {
        $active = self::activeLanguages();
        if ($active->isEmpty()) {
            $clean = [];
            foreach (is_array($input) ? $input : [] as $k => $v) {
                $val = is_scalar($v) ? trim((string) $v) : '';
                if ($val !== '') {
                    $clean[(string) $k] = $val;
                }
            }

            return $clean;
        }

        $source = is_array($input) ? $input : [];
        $result = [];
        $errors = [];

        foreach ($active as $lang) {
            $code = (string) ($lang['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $label = (string) (($lang['native_name'] ?? '') ?: $code);
            $raw = $source[$code] ?? '';
            $value = is_scalar($raw) ? trim((string) $raw) : '';

            if ($enforceRequired && (int) ($lang['is_required'] ?? 0) === 1 && $value === '') {
                $errors["{$field}.{$code}"] = [
                    __('system::messages.i18n_required', ['lang' => $label]),
                ];

                continue;
            }

            if ($value !== '' && mb_strlen($value) > $maxLen) {
                $errors["{$field}.{$code}"] = [
                    __('system::messages.i18n_max', [
                        'lang' => $label,
                        'max' => $maxLen,
                    ]),
                ];

                continue;
            }

            if ($value !== '') {
                $result[$code] = $value;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $result;
    }

    /**
     * 按回退链取词：preferred -> preferred 的 fallback_code -> 默认语言 -> en-US -> zh-CN -> 首个非空值。
     *
     * @param  array<string, mixed>|null  $map
     */
    public static function resolve(?array $map, ?string $preferred = null): string
    {
        if (! is_array($map) || $map === []) {
            return '';
        }

        $candidates = [];
        if ($preferred !== null && trim($preferred) !== '') {
            $preferred = trim($preferred);
            $candidates[] = $preferred;

            $matched = self::findByIdentifier($preferred, false);
            if ($matched !== null) {
                $matchedCode = (string) ($matched['code'] ?? '');
                if ($matchedCode !== '') {
                    $candidates[] = $matchedCode;
                }
                $fallbackCode = (string) ($matched['fallback_code'] ?? '');
                if ($fallbackCode !== '') {
                    $candidates[] = $fallbackCode;
                }
            }
        }

        $candidates[] = self::defaultCode(false);
        $candidates[] = 'en-US';
        $candidates[] = 'zh-CN';
        $candidates = array_values(array_unique(array_filter($candidates)));

        foreach ($candidates as $code) {
            $val = isset($map[$code]) && is_scalar($map[$code]) ? trim((string) $map[$code]) : '';
            if ($val !== '') {
                return $val;
            }
        }

        // 若 preferred 为简码（如 en / zh），尝试匹配同前缀 key
        if ($preferred !== null && $preferred !== '') {
            $prefix = strtolower(explode('-', str_replace('_', '-', $preferred))[0]);
            foreach ($map as $key => $val) {
                if (str_starts_with(strtolower((string) $key), $prefix) && is_scalar($val)) {
                    $str = trim((string) $val);
                    if ($str !== '') {
                        return $str;
                    }
                }
            }
        }

        foreach ($map as $val) {
            if (is_scalar($val)) {
                $str = trim((string) $val);
                if ($str !== '') {
                    return $str;
                }
            }
        }

        return '';
    }

    /**
     * 从主题/插件 manifest.json 提取指定字段的多语言 map。
     * 同时兼容 `i18n.{field}.{locale}` 与 `i18n.{locale}.{field}` 两种结构。
     *
     * @param  array<string, mixed>  $manifest
     * @return array<string, string>
     */
    public static function extractManifestFieldMap(
        array $manifest,
        string $field,
        ?string $fallback = null,
    ): array {
        $result = [];
        $i18n = $manifest['i18n'] ?? null;

        if (is_array($i18n)) {
            if (isset($i18n[$field]) && is_array($i18n[$field])) {
                foreach ($i18n[$field] as $locale => $value) {
                    if (is_string($locale) && is_scalar($value)) {
                        $trimmed = trim((string) $value);
                        if ($trimmed !== '') {
                            $result[$locale] = $trimmed;
                        }
                    }
                }
            } else {
                foreach ($i18n as $locale => $bucket) {
                    if (is_string($locale) && is_array($bucket) && isset($bucket[$field]) && is_scalar($bucket[$field])) {
                        $trimmed = trim((string) $bucket[$field]);
                        if ($trimmed !== '') {
                            $result[$locale] = $trimmed;
                        }
                    }
                }
            }
        }

        $fallbackText = trim((string) ($fallback ?? ''));
        if ($result === [] && $fallbackText !== '') {
            $result[self::defaultCode(false)] = $fallbackText;
        }

        return $result;
    }

    /**
     * 解析主题/插件 manifest.json 的本地化字段值。
     *
     * @param  array<string, mixed>  $manifest
     */
    public static function resolveManifestField(
        array $manifest,
        string $field,
        ?string $fallback = null,
        ?string $preferred = null,
    ): string {
        $map = self::extractManifestFieldMap($manifest, $field, $fallback);
        $resolved = self::resolve($map, $preferred ?? app()->getLocale());

        return $resolved !== '' ? $resolved : trim((string) ($fallback ?? ''));
    }
}
