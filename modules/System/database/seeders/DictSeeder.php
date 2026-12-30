<?php

namespace Modules\System\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\System\App\Models\DictItem;
use Modules\System\App\Models\DictType;
use Modules\System\App\Support\DictStore;

class DictSeeder extends Seeder
{
    public function run(): void
    {
        $type = $this->seedType('sys_status', '通用状态', ['zh-CN' => '通用状态', 'en-US' => 'Common Status'], '启用 / 禁用');
        $this->seedItem($type->id, '1', '启用', ['zh-CN' => '启用', 'en-US' => 'Enabled'], 1);
        $this->seedItem($type->id, '0', '禁用', ['zh-CN' => '禁用', 'en-US' => 'Disabled'], 2);
        DictStore::forget('sys_status');

        $attachmentCategory = $this->seedType('attachment_category', '附件分类', ['zh-CN' => '附件分类', 'en-US' => 'Attachment Category'], '附件管理分类');
        $categories = [
            ['value' => 'image', 'label' => '图片', 'i18n' => ['zh-CN' => '图片', 'en-US' => 'Image'], 'sort' => 10, 'icon' => 'lucide:image', 'color' => 'green'],
            ['value' => 'video', 'label' => '视频', 'i18n' => ['zh-CN' => '视频', 'en-US' => 'Video'], 'sort' => 20, 'icon' => 'lucide:video', 'color' => 'purple'],
            ['value' => 'audio', 'label' => '音频', 'i18n' => ['zh-CN' => '音频', 'en-US' => 'Audio'], 'sort' => 25, 'icon' => 'lucide:music', 'color' => 'magenta'],
            ['value' => 'document', 'label' => '文档', 'i18n' => ['zh-CN' => '文档', 'en-US' => 'Document'], 'sort' => 30, 'icon' => 'lucide:file-text', 'color' => 'blue'],
            ['value' => 'resources', 'label' => '资源', 'i18n' => ['zh-CN' => '资源', 'en-US' => 'Resources'], 'sort' => 40, 'icon' => 'lucide:package', 'color' => 'orange'],
        ];
        foreach ($categories as $item) {
            $this->seedItem($attachmentCategory->id, $item['value'], $item['label'], $item['i18n'], $item['sort'], $item['icon'], $item['color']);
        }
        DictItem::query()
            ->where('dict_type_id', $attachmentCategory->id)
            ->whereIn('value', ['default', 'avatar'])
            ->update(['status' => 0]);
        DictStore::forget('attachment_category');

        $categoryType = $this->seedType('category_type', '栏目类型', ['zh-CN' => '栏目类型', 'en-US' => 'Column Type'], '分类管理栏目类型');
        $categoryTypes = [
            ['value' => 'default', 'label' => '默认', 'i18n' => ['zh-CN' => '默认', 'en-US' => 'Default'], 'sort' => 0, 'icon' => 'lucide:folder', 'color' => 'default'],
            ['value' => 'page', 'label' => '单页', 'i18n' => ['zh-CN' => '单页', 'en-US' => 'Page'], 'sort' => 10, 'icon' => 'lucide:file-text', 'color' => 'blue'],
            ['value' => 'article', 'label' => '文章', 'i18n' => ['zh-CN' => '文章', 'en-US' => 'Article'], 'sort' => 20, 'icon' => 'lucide:newspaper', 'color' => 'green'],
            ['value' => 'test', 'label' => '测试', 'i18n' => ['zh-CN' => '测试', 'en-US' => 'Test'], 'sort' => 30, 'icon' => 'lucide:flask-conical', 'color' => 'purple'],
        ];
        foreach ($categoryTypes as $item) {
            $this->seedItem($categoryType->id, $item['value'], $item['label'], $item['i18n'], $item['sort'], $item['icon'], $item['color']);
        }
        DictStore::forget('category_type');

        $siteTimezone = $this->seedType('site_timezone', '站点时区', ['zh-CN' => '站点时区', 'en-US' => 'Site Timezone'], '平台配置-站点默认展示时区');
        $timezones = [
            ['value' => 'UTC', 'label' => 'UTC (GMT+0)', 'sort' => 10],
            ['value' => 'Asia/Shanghai', 'label' => 'Asia/Shanghai (GMT+8)', 'sort' => 20],
            ['value' => 'Asia/Hong_Kong', 'label' => 'Asia/Hong_Kong (GMT+8)', 'sort' => 30],
            ['value' => 'Asia/Taipei', 'label' => 'Asia/Taipei (GMT+8)', 'sort' => 40],
            ['value' => 'Asia/Tokyo', 'label' => 'Asia/Tokyo (GMT+9)', 'sort' => 50],
            ['value' => 'Asia/Seoul', 'label' => 'Asia/Seoul (GMT+9)', 'sort' => 60],
            ['value' => 'Asia/Singapore', 'label' => 'Asia/Singapore (GMT+8)', 'sort' => 70],
            ['value' => 'Europe/London', 'label' => 'Europe/London (GMT+0)', 'sort' => 80],
            ['value' => 'Europe/Paris', 'label' => 'Europe/Paris (GMT+1)', 'sort' => 90],
            ['value' => 'America/New_York', 'label' => 'America/New_York (GMT-5)', 'sort' => 100],
            ['value' => 'America/Los_Angeles', 'label' => 'America/Los_Angeles (GMT-8)', 'sort' => 110],
        ];
        foreach ($timezones as $item) {
            $this->seedItem($siteTimezone->id, $item['value'], $item['label'], null, $item['sort']);
        }
        DictStore::forget('site_timezone');
    }

    /**
     * @param  array<string, string>|null  $i18n
     */
    private function seedType(string $code, string $name, ?array $i18n, string $remark): DictType
    {
        $existing = DictType::query()->where('code', $code)->first();
        if ($existing === null) {
            return DictType::query()->create([
                'code' => $code,
                'name' => $name,
                'i18n' => $i18n,
                'status' => 1,
                'remark' => $remark,
            ]);
        }

        // 仅在 i18n 为空时补全默认译文，不覆盖用户已编辑内容
        if ($i18n !== null && ($existing->i18n === null || $existing->i18n === [])) {
            $existing->update(['i18n' => $i18n]);
        }

        return $existing;
    }

    /**
     * @param  array<string, string>|null  $i18n
     */
    private function seedItem(
        int $dictTypeId,
        string $value,
        string $label,
        ?array $i18n,
        int $sort,
        ?string $icon = null,
        ?string $color = null,
    ): DictItem {
        $existing = DictItem::query()
            ->where('dict_type_id', $dictTypeId)
            ->where('value', $value)
            ->first();

        if ($existing === null) {
            return DictItem::query()->create([
                'dict_type_id' => $dictTypeId,
                'value' => $value,
                'label' => $label,
                'i18n' => $i18n,
                'icon' => $icon,
                'color' => $color,
                'sort' => $sort,
                'status' => 1,
            ]);
        }

        $patch = [];
        if ($i18n !== null && ($existing->i18n === null || $existing->i18n === [])) {
            $patch['i18n'] = $i18n;
        }
        if ($icon !== null && ($existing->icon === null || trim($existing->icon) === '')) {
            $patch['icon'] = $icon;
        }
        if ($color !== null && ($existing->color === null || trim($existing->color) === '')) {
            $patch['color'] = $color;
        }
        if ($patch !== []) {
            $existing->update($patch);
        }

        return $existing;
    }
}
