<?php

namespace Modules\System\App\Support;

/**
 * 语言管理（/platform/languages）按钮权限，与前端 constants/language-permissions.ts 保持一致。
 */
final class LanguagePermissions
{
    public const QUERY = 'system.languages.query';

    public const CREATE = 'system.languages.create';

    public const UPDATE = 'system.languages.update';

    public const STATUS = 'system.languages.status';

    public const BATCH_STATUS = 'system.languages.batch_status';

    /**
     * @return list<array{name: string, title: string, permission: string, sort: int}>
     */
    public static function buttonDefinitions(): array
    {
        return [
            ['name' => 'Query', 'title' => '查询', 'permission' => self::QUERY, 'sort' => 1],
            ['name' => 'Create', 'title' => '新增语言', 'permission' => self::CREATE, 'sort' => 2],
            ['name' => 'Update', 'title' => '编辑', 'permission' => self::UPDATE, 'sort' => 3],
            ['name' => 'Status', 'title' => '切换状态', 'permission' => self::STATUS, 'sort' => 4],
            ['name' => 'BatchStatus', 'title' => '批量改状态', 'permission' => self::BATCH_STATUS, 'sort' => 5],
        ];
    }
}
