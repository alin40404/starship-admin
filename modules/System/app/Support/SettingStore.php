<?php

namespace Modules\System\App\Support;

use Illuminate\Support\Facades\Cache;
use Modules\System\App\Models\Setting;

/**
 * 系统配置键值读取（Laravel 缓存 + 请求内缓存，支持 type=i18n JSON 自动解析与旧纯字符串兼容）。
 */
final class SettingStore
{
    private const CACHE_KEY = 'system:settings:all';

    /** @var array<string, string|null>|null */
    private static ?array $cache = null;

    public static function get(string $key, ?string $default = null): ?string
    {
        self::load();

        $value = self::$cache[$key] ?? null;

        return $value !== null && $value !== '' ? $value : $default;
    }

    /**
     * 将配置值解析为多语言 map（JSON 对象原样清洗；旧纯字符串自动归入默认语种）。
     *
     * @return array<string, string>
     */
    public static function getI18nMap(string $key): array
    {
        $raw = trim((string) (self::get($key, '') ?? ''));
        if ($raw === '') {
            return [];
        }

        $decoded = self::decodeJsonObject($raw);
        if ($decoded !== null) {
            return $decoded;
        }

        return [SystemI18n::defaultCode(false) => $raw];
    }

    /**
     * 读取多语言配置并按 preferred 解析为当前语种文本；旧纯字符串原样返回。
     */
    public static function getLocalized(string $key, ?string $default = null, ?string $preferred = null): string
    {
        $raw = trim((string) (self::get($key, '') ?? ''));
        if ($raw === '') {
            return (string) ($default ?? '');
        }

        $decoded = self::decodeJsonObject($raw);
        if ($decoded !== null) {
            $resolved = SystemI18n::resolve($decoded, $preferred ?? app()->getLocale());

            return $resolved !== '' ? $resolved : (string) ($default ?? '');
        }

        return $raw;
    }

    public static function forget(): void
    {
        self::$cache = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, string>|null
     */
    private static function decodeJsonObject(string $raw): ?array
    {
        if (! str_starts_with($raw, '{')) {
            return null;
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }

        $clean = [];
        foreach ($decoded as $k => $v) {
            if (is_string($k) && is_scalar($v)) {
                $val = trim((string) $v);
                if ($val !== '') {
                    $clean[$k] = $val;
                }
            }
        }

        return $clean;
    }

    private static function load(): void
    {
        if (self::$cache !== null) {
            return;
        }

        self::$cache = Cache::rememberForever(self::CACHE_KEY, static function (): array {
            return Setting::query()->pluck('value', 'key')->all();
        });
    }
}
