<?php

namespace Modules\System\App\Support;

/**
 * 栏目分类类型（字典 category_type）。
 */
final class CategoryType
{
    public const DICT_TYPE_CODE = 'category_type';

    /**
     * @return list<array{value: string, label: string, i18n: array<string, string>, sort: int}>
     */
    public static function options(?string $locale = null): array
    {
        return DictStore::options(self::DICT_TYPE_CODE, $locale);
    }

    /**
     * @return array<string, string>
     */
    public static function labelMap(?string $locale = null): array
    {
        return DictStore::labelMap(self::DICT_TYPE_CODE, $locale);
    }

    public static function isValid(?string $type): bool
    {
        if ($type === null || $type === '') {
            return false;
        }

        return array_key_exists($type, self::labelMap());
    }
}
