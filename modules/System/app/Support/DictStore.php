<?php

namespace Modules\System\App\Support;

use Illuminate\Support\Facades\Cache;
use Modules\System\App\Models\DictItem;
use Modules\System\App\Models\DictType;

/**
 * 字典配置读取（Laravel 缓存 + 请求内缓存，支持多语言 JSON 解析）。
 */
final class DictStore
{
    private const CACHE_PREFIX = 'system:dict:options:v3:';

    /** @var array<string, list<array{value: string, label: string, i18n: array<string, string>, icon: string|null, color: string|null, sort: int}>> */
    private static array $requestCache = [];

    /**
     * @return list<array{value: string, label: string, i18n: array<string, string>, icon: string|null, color: string|null, sort: int}>
     */
    public static function options(string $typeCode, ?string $locale = null): array
    {
        if (! isset(self::$requestCache[$typeCode])) {
            $cached = Cache::rememberForever(self::cacheKey($typeCode), function () use ($typeCode) {
                return self::loadOptionsFromDatabase($typeCode);
            });
            self::$requestCache[$typeCode] = is_array($cached) ? $cached : [];
        }

        $raw = self::$requestCache[$typeCode];
        $preferred = $locale ?? app()->getLocale();

        return array_map(static function (array $item) use ($preferred): array {
            $i18n = is_array($item['i18n'] ?? null) ? $item['i18n'] : [];
            $resolved = $i18n !== [] ? SystemI18n::resolve($i18n, $preferred) : '';
            $icon = is_string($item['icon'] ?? null) ? trim($item['icon']) : '';
            $color = is_string($item['color'] ?? null) ? trim($item['color']) : '';

            return [
                'value' => (string) ($item['value'] ?? ''),
                'label' => $resolved !== '' ? $resolved : (string) ($item['label'] ?? ''),
                'i18n' => $i18n,
                'icon' => $icon !== '' ? $icon : null,
                'color' => $color !== '' ? $color : null,
                'sort' => (int) ($item['sort'] ?? 0),
            ];
        }, $raw);
    }

    /**
     * @return array<string, string>
     */
    public static function labelMap(string $typeCode, ?string $locale = null): array
    {
        $map = [];
        foreach (self::options($typeCode, $locale) as $item) {
            $map[$item['value']] = $item['label'];
        }

        return $map;
    }

    public static function forget(string $typeCode): void
    {
        unset(self::$requestCache[$typeCode]);
        Cache::forget(self::cacheKey($typeCode));
    }

    public static function forgetByTypeId(?int $typeId): void
    {
        if ($typeId === null) {
            return;
        }

        $code = DictType::query()->whereKey($typeId)->value('code');
        if (is_string($code) && $code !== '') {
            self::forget($code);
        }
    }

    public static function clearRequestCache(): void
    {
        self::$requestCache = [];
    }

    private static function cacheKey(string $typeCode): string
    {
        return self::CACHE_PREFIX.$typeCode;
    }

    /**
     * @return list<array{value: string, label: string, i18n: array<string, string>, icon: string|null, color: string|null, sort: int}>
     */
    private static function loadOptionsFromDatabase(string $typeCode): array
    {
        $type = DictType::query()
            ->where('code', $typeCode)
            ->where('status', 1)
            ->first();

        if (! $type) {
            return [];
        }

        return DictItem::query()
            ->where('dict_type_id', $type->id)
            ->where('status', 1)
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['value', 'label', 'i18n', 'icon', 'color', 'sort'])
            ->map(static function ($item): array {
                $i18n = [];
                if (is_array($item->i18n)) {
                    foreach ($item->i18n as $k => $v) {
                        if (is_scalar($v)) {
                            $trimmed = trim((string) $v);
                            if ($trimmed !== '') {
                                $i18n[(string) $k] = $trimmed;
                            }
                        }
                    }
                }
                $icon = is_string($item->icon) ? trim($item->icon) : '';
                $color = is_string($item->color) ? trim($item->color) : '';

                return [
                    'value' => (string) $item->value,
                    'label' => (string) $item->label,
                    'i18n' => $i18n,
                    'icon' => $icon !== '' ? $icon : null,
                    'color' => $color !== '' ? $color : null,
                    'sort' => (int) $item->sort,
                ];
            })
            ->all();
    }
}
