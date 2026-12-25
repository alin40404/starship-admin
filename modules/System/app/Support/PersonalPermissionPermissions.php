<?php

namespace Modules\System\App\Support;

/**
 * 个人权限（/permission/personal-permissions）按钮权限，与前端 constants/personal-permission-permissions.ts 保持一致。
 */
final class PersonalPermissionPermissions
{
    public const MANAGE = 'system.personal_permissions';

    public const QUERY = 'system.personal_permissions.query';

    public const CONFIG = 'system.personal_permissions.config';

    public const COPY = 'system.personal_permissions.copy';

    /**
     * @return list<array{name: string, title: string, permission: string, sort: int}>
     */
    public static function buttonDefinitions(): array
    {
        return [
            ['name' => 'Query', 'title' => '查询', 'permission' => self::QUERY, 'sort' => 1],
            ['name' => 'Config', 'title' => '配置', 'permission' => self::CONFIG, 'sort' => 2],
            ['name' => 'Copy', 'title' => '复制', 'permission' => self::COPY, 'sort' => 3],
        ];
    }
}
