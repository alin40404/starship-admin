<?php

namespace Modules\System\App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\System\App\Models\Admin;
use Modules\System\App\Models\AdminMenu;
use Modules\System\App\Models\ExceptionLog;
use Modules\System\App\Models\Menu;

class AdminPermissionService
{
    public function __construct(
        protected ModuleMenuFilter $moduleMenuFilter,
    ) {}

    /**
     * 管理员仅由角色赋予的菜单 ID（不含个人追加与个人收回）。
     *
     * @return list<int>
     */
    public function roleMenuIds(Admin $admin): array
    {
        if ((int) $admin->is_super === 1) {
            return Menu::query()
                ->where('status', 1)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();
        }

        $roles = $admin->roles()->get(['roles.id', 'roles.code']);
        if ($roles->isEmpty()) {
            return [];
        }

        if ($roles->contains(static fn ($role): bool => (string) $role->code === 'super_admin')) {
            return Menu::query()
                ->where('status', 1)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();
        }

        $roleIds = $roles->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        return DB::table('role_menu')
            ->whereIn('role_id', $roleIds)
            ->pluck('menu_id')
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * 操作者自身可分配的菜单 ID 上限（禁止越权分配）。
     *
     * @return list<int>
     */
    public function assignableMenuIds(Admin $operator): array
    {
        return $this->accessibleMenus($operator)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * 当前管理员可访问的菜单行（含因子节点而补全的父级），status=1。
     *
     * 权限合并公式：(角色权限 ∪ 个人追加 grant) − 个人收回 deny
     */
    public function accessibleMenus(Admin $admin): Collection
    {
        if ((int) $admin->is_super === 1) {
            $menus = Menu::query()
                ->where('status', 1)
                ->orderBy('sort')
                ->orderBy('id')
                ->get();
        } else {
            $roleMenuIds = $this->roleMenuIds($admin);
            $grantIds = AdminMenu::menuIdsByAdmin((int) $admin->id, AdminMenu::MODE_GRANT);
            $denyIds = AdminMenu::menuIdsByAdmin((int) $admin->id, AdminMenu::MODE_DENY);

            if ($grantIds === [] && $denyIds === []) {
                if ($roleMenuIds === []) {
                    return collect();
                }

                $expanded = $this->expandMenuIdsWithAncestors(collect($roleMenuIds));

                $menus = Menu::query()
                    ->whereIn('id', $expanded)
                    ->where('status', 1)
                    ->orderBy('sort')
                    ->orderBy('id')
                    ->get();
            } else {
                $menus = $this->resolveMergedActiveMenus($roleMenuIds, $grantIds, $denyIds);
            }
        }

        return $this->excludeDisabledModuleMenus($menus);
    }

    /**
     * 按 (角色权限 ∪ grant) − deny 解析有效启用菜单集合，并自动补全祖先目录/菜单、裁剪空目录。
     *
     * @param  list<int>  $roleMenuIds
     * @param  list<int>  $grantIds
     * @param  list<int>  $denyIds
     * @return Collection<int, Menu>
     */
    private function resolveMergedActiveMenus(array $roleMenuIds, array $grantIds, array $denyIds): Collection
    {
        $allActive = Menu::query()
            ->where('status', 1)
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        if ($allActive->isEmpty()) {
            return collect();
        }

        $activeById = [];
        $childrenMap = [];
        $parentMap = [];
        foreach ($allActive as $menu) {
            $id = (int) $menu->id;
            $parentId = (int) $menu->parent_id;
            $activeById[$id] = $menu;
            $parentMap[$id] = $parentId;
            if ($parentId > 0) {
                $childrenMap[$parentId][] = $id;
            }
        }

        $isConcrete = static function (int $id) use ($activeById, $childrenMap): bool {
            if (! isset($activeById[$id])) {
                return false;
            }
            if ((int) $activeById[$id]->type !== 1) {
                return true;
            }

            return ! isset($childrenMap[$id]) || $childrenMap[$id] === [];
        };

        $roleConcrete = [];
        foreach ($roleMenuIds as $id) {
            if ($isConcrete($id)) {
                $roleConcrete[$id] = true;
            }
        }

        $grantConcrete = [];
        foreach ($grantIds as $id) {
            if ($isConcrete($id)) {
                $grantConcrete[$id] = true;
            }
        }

        // 收回非目录节点时，同步级联收回其下级子节点（如收回某菜单时同时收回其按钮权限）
        $expandedDeny = [];
        $denyStack = [];
        foreach ($denyIds as $id) {
            if (! isset($activeById[$id])) {
                continue;
            }
            if ((int) $activeById[$id]->type === 1 && isset($childrenMap[$id]) && $childrenMap[$id] !== []) {
                continue;
            }
            $expandedDeny[$id] = true;
            $denyStack[] = $id;
        }
        while ($denyStack !== []) {
            $current = (int) array_pop($denyStack);
            foreach ($childrenMap[$current] ?? [] as $childId) {
                if (! isset($expandedDeny[$childId])) {
                    $expandedDeny[$childId] = true;
                    $denyStack[] = $childId;
                }
            }
        }

        $effectiveConcrete = [];
        foreach (array_keys($roleConcrete + $grantConcrete) as $id) {
            if (! isset($expandedDeny[$id])) {
                $effectiveConcrete[$id] = true;
            }
        }

        if ($effectiveConcrete === []) {
            return collect();
        }

        $expanded = $effectiveConcrete;
        $stack = array_keys($effectiveConcrete);
        while ($stack !== []) {
            $id = (int) array_pop($stack);
            $parentId = $parentMap[$id] ?? 0;
            if ($parentId > 0 && isset($activeById[$parentId]) && ! isset($expanded[$parentId])) {
                $expanded[$parentId] = true;
                $stack[] = $parentId;
            }
        }

        return $allActive
            ->filter(static fn (Menu $menu): bool => isset($expanded[(int) $menu->id]))
            ->values();
    }

    /**
     * 权限标识列表（菜单/按钮上配置的 permission），用于前端按钮显隐。
     *
     * @return list<string>
     */
    public function permissionCodes(Admin $admin): array
    {
        $menus = $this->accessibleMenus($admin);

        return $menus
            ->pluck('permission')
            ->filter(fn (?string $p) => $p !== null && $p !== '')
            ->unique()
            ->values()
            ->all();
    }

    public function hasPermission(Admin $admin, string $permission): bool
    {
        if ((int) $admin->is_super === 1) {
            return true;
        }

        return in_array($permission, $this->permissionCodes($admin), true);
    }

    /**
     * @param  list<string>  $permissions
     */
    public function hasAnyPermission(Admin $admin, array $permissions): bool
    {
        if ((int) $admin->is_super === 1) {
            return true;
        }

        $codes = array_flip($this->permissionCodes($admin));

        foreach ($permissions as $permission) {
            if (isset($codes[$permission])) {
                return true;
            }
        }

        return false;
    }

    /**
     * 侧边栏用菜单树（仅 visible=1）。
     *
     * @return array<int, mixed>
     */
    public function menuTreeForAdmin(Admin $admin): array
    {
        $rows = $this->accessibleMenus($admin)->filter(
            fn (Menu $m) => (int) data_get($m->mergedOtherSettings(), 'hide_menu', 0) !== 1
        );

        return $this->applyExceptionLogUnreadBadge($this->buildTree($rows, 0));
    }

    /**
     * @param  array<int, mixed>  $tree
     * @return array<int, mixed>
     */
    private function applyExceptionLogUnreadBadge(array $tree): array
    {
        try {
            $unread = ExceptionLog::query()->where('is_read', 0)->count();
        } catch (\Throwable) {
            return $tree;
        }

        $badge = $unread > 0 ? ($unread > 99 ? '99+' : (string) $unread) : null;

        $containsExceptionLog = function (array $node) use (&$containsExceptionLog): bool {
            if (($node['path'] ?? null) === '/monitor/exception-logs') {
                return true;
            }
            foreach ($node['children'] ?? [] as $child) {
                if (is_array($child) && $containsExceptionLog($child)) {
                    return true;
                }
            }

            return false;
        };

        $walk = function (array &$nodes) use (&$walk, $badge, $containsExceptionLog): void {
            foreach ($nodes as &$node) {
                if (! empty($node['children']) && is_array($node['children'])) {
                    $walk($node['children']);
                }

                $isSelf = ($node['path'] ?? null) === '/monitor/exception-logs';
                if (! $isSelf && ! $containsExceptionLog($node)) {
                    continue;
                }

                // 叶子显示未读数字；祖先（如「监控中心」）仅显示小红点
                if ($badge === null) {
                    $node['badge'] = null;
                    $node['badge_type'] = null;
                    $node['badge_variants'] = null;
                } elseif ($isSelf) {
                    $node['badge'] = $badge;
                    $node['badge_type'] = 'normal';
                    $node['badge_variants'] = 'destructive';
                } else {
                    $node['badge'] = null;
                    $node['badge_type'] = 'dot';
                    $node['badge_variants'] = 'destructive';
                }
            }
            unset($node);
        };

        $walk($tree);

        return $tree;
    }

    /**
     * @param  Collection<int, Menu>  $rows
     * @return array<int, mixed>
     */
    private function buildTree(Collection $rows, int $parentId): array
    {
        $branch = [];

        foreach ($rows->where('parent_id', $parentId) as $item) {
            $os = Menu::expandOtherSettingsForApi($item);
            $branch[] = [
                'id' => $item->id,
                'parent_id' => $item->parent_id,
                'type' => $item->type,
                'name' => $item->name,
                'title' => $item->title,
                'path' => $item->path,
                'active_path' => $item->active_path,
                'component' => $item->component,
                'permission' => $item->permission,
                'icon' => $item->icon,
                'active_icon' => $item->active_icon,
                'badge_type' => $item->badge_type,
                'badge' => $item->badge,
                'badge_variants' => $item->badge_variants,
                'link_url' => $item->link_url,
                'iframe_src' => $item->iframe_src,
                'sort' => $item->sort,
                'visible' => $os['visible'],
                'keep_alive' => $os['keep_alive'],
                'affix_tab' => $os['affix_tab'],
                'status' => $item->status,
                'remark' => $item->remark,
                'hide_submenu' => $os['hide_submenu'],
                'hide_in_breadcrumb' => $os['hide_in_breadcrumb'],
                'hide_in_tab' => $os['hide_in_tab'],
                'children' => $this->buildTree($rows, (int) $item->id),
            ];
        }

        return $branch;
    }

    /**
     * @param  Collection<int, Menu>  $menus
     */
    private function excludeDisabledModuleMenus(Collection $menus): Collection
    {
        $excluded = $this->moduleMenuFilter->excludedMenuIds($menus);
        if ($excluded === []) {
            return $menus;
        }

        $excludedSet = array_fill_keys($excluded, true);

        return $menus
            ->filter(static fn (Menu $menu) => ! isset($excludedSet[(int) $menu->id]))
            ->values();
    }

    /**
     * @param  Collection<int, int|string>  $menuIds
     * @return list<int>
     */
    private function expandMenuIdsWithAncestors(Collection $menuIds): array
    {
        $ids = $menuIds->map(fn ($id) => (int) $id)->unique()->values();
        $stack = $ids->all();
        $seen = array_fill_keys($ids->all(), true);

        while ($stack !== []) {
            $id = (int) array_pop($stack);
            $parentId = (int) Menu::query()->whereKey($id)->value('parent_id');
            if ($parentId > 0 && ! isset($seen[$parentId])) {
                $seen[$parentId] = true;
                $stack[] = $parentId;
            }
        }

        return array_map('intval', array_keys($seen));
    }
}
