<?php

namespace Modules\System\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\System\App\Models\Language;
use Modules\System\App\Support\SystemI18n;

class LanguageSeeder extends Seeder
{
    public function run(): void
    {
        $languages = [
            ['code' => 'zh-CN', 'laravel_locale' => 'zh_CN', 'name' => '简体中文', 'native_name' => '简体中文', 'direction' => 'ltr', 'fallback_code' => null, 'is_default' => 1, 'is_required' => 1, 'sort' => 10, 'enabled' => 1, 'portal_enabled' => 1],
            ['code' => 'en-US', 'laravel_locale' => 'en', 'name' => '英文', 'native_name' => 'English', 'direction' => 'ltr', 'fallback_code' => 'zh-CN', 'is_default' => 0, 'is_required' => 1, 'sort' => 20, 'enabled' => 1, 'portal_enabled' => 1],
            ['code' => 'zh-TW', 'laravel_locale' => 'zh_TW', 'name' => '繁体中文', 'native_name' => '繁體中文', 'direction' => 'ltr', 'fallback_code' => 'zh-CN', 'is_default' => 0, 'is_required' => 0, 'sort' => 30, 'enabled' => 1, 'portal_enabled' => 0],
            // 以下 11 种为全球出海常用预置语言，默认停用，运营在后台一键开启即可生效
            ['code' => 'vi-VN', 'laravel_locale' => 'vi', 'name' => '越南语', 'native_name' => 'Tiếng Việt', 'direction' => 'ltr', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 40, 'enabled' => 0, 'portal_enabled' => 0],
            ['code' => 'th-TH', 'laravel_locale' => 'th', 'name' => '泰语', 'native_name' => 'ภาษาไทย', 'direction' => 'ltr', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 50, 'enabled' => 0, 'portal_enabled' => 0],
            ['code' => 'es-ES', 'laravel_locale' => 'es', 'name' => '西班牙语', 'native_name' => 'Español', 'direction' => 'ltr', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 60, 'enabled' => 0, 'portal_enabled' => 0],
            ['code' => 'ar-AE', 'laravel_locale' => 'ar', 'name' => '阿拉伯语', 'native_name' => 'العربية', 'direction' => 'rtl', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 70, 'enabled' => 0, 'portal_enabled' => 0],
            ['code' => 'de-DE', 'laravel_locale' => 'de', 'name' => '德语', 'native_name' => 'Deutsch', 'direction' => 'ltr', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 80, 'enabled' => 0, 'portal_enabled' => 0],
            ['code' => 'tr-TR', 'laravel_locale' => 'tr', 'name' => '土耳其语', 'native_name' => 'Türkçe', 'direction' => 'ltr', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 90, 'enabled' => 0, 'portal_enabled' => 0],
            ['code' => 'fr-FR', 'laravel_locale' => 'fr', 'name' => '法语', 'native_name' => 'Français', 'direction' => 'ltr', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 100, 'enabled' => 0, 'portal_enabled' => 0],
            ['code' => 'pt-BR', 'laravel_locale' => 'pt_BR', 'name' => '葡萄牙语', 'native_name' => 'Português', 'direction' => 'ltr', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 110, 'enabled' => 0, 'portal_enabled' => 0],
            ['code' => 'ko-KR', 'laravel_locale' => 'ko', 'name' => '韩语', 'native_name' => '한국어', 'direction' => 'ltr', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 120, 'enabled' => 0, 'portal_enabled' => 0],
            ['code' => 'ja-JP', 'laravel_locale' => 'ja', 'name' => '日语', 'native_name' => '日本語', 'direction' => 'ltr', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 130, 'enabled' => 0, 'portal_enabled' => 0],
            ['code' => 'id-ID', 'laravel_locale' => 'id', 'name' => '印度尼西亚语', 'native_name' => 'Bahasa Indonesia', 'direction' => 'ltr', 'fallback_code' => 'en-US', 'is_default' => 0, 'is_required' => 0, 'sort' => 140, 'enabled' => 0, 'portal_enabled' => 0],
        ];

        foreach ($languages as $row) {
            // 使用 firstOrCreate 避免重跑 Seeder 覆盖运营手动调整过的启停或前台发布状态
            Language::query()->firstOrCreate(['code' => $row['code']], $row);
        }

        SystemI18n::clearCache();
    }
}
