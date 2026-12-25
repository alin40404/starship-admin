<?php

namespace Modules\System\App\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\System\App\Models\Admin;
use Modules\System\App\Models\AdminMenu;
use Modules\System\App\Models\Menu;

/**
 * 个人权限服务：在角色权限基础上管理单个管理员的 grant（追加）与 deny（收回）配置。
 *
 * 生效公式：(角色权限 ∪ grant) − deny
 */
class PersonalPermissionService
{
    public function __construct(
        protected AdminPermissionService $permissionService,
        protected DataScopeService $dataScopeService,
        protected ModuleMenuFilter $moduleMenuFilter,
    ) {}

    /**
     * 为分页结果中的管理员附加 grant_count / deny_count / has_personal_override。
     */
    public function attachCountsToPaginator(LengthAwarePaginator $paginator): LengthAwarePaginator
    {
        $items = $paginator->getCollection();
        $this->attachCountsToCollection($items);

        return $paginator;
    }

    /**
     * 为管理员集合附加 grant_count / deny_count / has_personal_override。
     *
     * @param  Collection<int, Admin>  $admins
     * @return Collection<int, Admin>
     */
    public function attachCountsToCollection(Collection $admins): Collection
    {
        if ($admins->isEmpty()) {
            return $admins;
        }

        $ids = $admins->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $counts = AdminMenu::countsByAdminIds($ids);

        foreach ($admins as $admin) {
            $id = (int) $admin->id;
            $grantCount = $counts[$id]['grant_count'] ?? 0;
            $denyCount = $counts[$id]['deny_count'] ?? 0;
            $admin->setAttribute('grant_count', $grantCount);
            $admin->setAttribute('deny_count', $denyCount);
            $admin->setAttribute('has_personal_override', $grantCount > 0 || $denyCount > 0);
        }

        return $admins;
    }

    /**
     * 校验目标管理员是否允许被当前操作者配置个人权限。
     */
    public function assertConfigurableTarget(Admin $operator, Admin $target, bool $isCopySource = false): void
    {
        if ((int) $target->id === (int) $operator->id) {
            throw new \DomainException(
                $isCopySource
                    ? __('system::messages.personal_perm_copy_self_forbidden')
                    : __('system::messages.personal_perm_self_forbidden'),
                422,
            );
        }

        if ((int) $target->is_super === 1) {
            throw new \DomainException(__('system::messages.personal_perm_super_forbidden'), 422);
        }

        $scoped = Admin::query()->whereKey($target->id);
        $this->dataScopeService->applyAdminScope($scoped, $operator);
        if (! $scoped->exists()) {
            throw new \DomainException(__('system::messages.personal_perm_out_of_scope'), 403);
        }
    }

    /**
     * 获取目标管理员的个人权限配置详情（角色权限、个人追加、个人收回、操作者可见菜单树）。
     *
     * @return array<string, mixed>
     */
    public function getConfigDetail(Admin $operator, Admin $target): array
    {
        $this->assertConfigurableTarget($operator, $target);

        $target->loadMissing(['department:id,name', 'roles:id,name,code']);

        $visibleMenus = $this->permissionService->accessibleMenus($operator);
        $visibleConcreteIds = $this->extractConcreteMenuIds($visibleMenus);
        $visibleConcreteSet = array_fill_keys($visibleConcreteIds, true);

        $roleMenuIds = array_values(array_filter(
            $this->permissionService->roleMenuIds($target),
            static fn (int $id): bool => isset($visibleConcreteSet[$id]),
        ));
        $roleMenuSet = array_fill_keys($roleMenuIds, true);

        $grantMenuIds = array_values(array_filter(
            AdminMenu::menuIdsByAdmin((int) $target->id, AdminMenu::MODE_GRANT),
            static fn (int $id): bool => isset($visibleConcreteSet[$id]) && ! isset($roleMenuSet[$id]),
        ));

        $denyMenuIds = array_values(array_filter(
            AdminMenu::menuIdsByAdmin((int) $target->id, AdminMenu::MODE_DENY),
            static fn (int $id): bool => isset($roleMenuSet[$id]),
        ));

        $moduleMap = $this->moduleMenuFilter->menuModuleMap($visibleMenus);
        $menuTree = $this->buildTree($visibleMenus, 0, $moduleMap);

        return [
            'admin' => [
                'id' => (int) $target->id,
                'username' => $target->username,
                'nickname' => $target->nickname,
                'real_name' => $target->real_name,
                'mobile' => $target->mobile,
                'email' => $target->email,
                'avatar' => $target->avatar,
                'department' => $target->department
                    ? ['id' => (int) $target->department->id, 'name' => $target->department->name]
                    : null,
                'roles' => $target->roles
                    ->map(static fn ($role): array => [
                        'id' => (int) $role->id,
                        'name' => $role->name,
                        'code' => $role->code,
                    ])
                    ->values()
                    ->all(),
            ],
            'role_menu_ids' => $roleMenuIds,
            'grant_menu_ids' => $grantMenuIds,
            'deny_menu_ids' => $denyMenuIds,
            'grant_count' => count($grantMenuIds),
            'deny_count' => count($denyMenuIds),
            'menu_tree' => $menuTree,
        ];
    }

    /**
     * 保存目标管理员的个人追加/收回权限（仅修改操作者权限范围内的菜单节点）。
     *
     * @param  list<int|string>  $grantMenuIds
     * @param  list<int|string>  $denyMenuIds
     * @return array{grant_menu_ids: list<int>, deny_menu_ids: list<int>, grant_count: int, deny_count: int, changed: bool}
     */
    public function savePersonalPermissions(
        Admin $operator,
        Admin $target,
        array $grantMenuIds,
        array $denyMenuIds,
    ): array {
        $this->assertConfigurableTarget($operator, $target);

        $allActive = Menu::query()->where('status', 1)->get(['id', 'parent_id', 'type']);
        $concreteActiveIds = $this->extractConcreteMenuIds($allActive);

        $operatorAssignableIds = $this->permissionService->assignableMenuIds($operator);
        $operatorConcreteIds = array_values(array_intersect($operatorAssignableIds, $concreteActiveIds));

        $targetRoleConcreteIds = array_values(array_intersect(
            $this->permissionService->roleMenuIds($target),
            $concreteActiveIds,
        ));

        $normalizedGrants = $this->normalizeIds($grantMenuIds);
        $normalizedDenies = $this->normalizeIds($denyMenuIds);

        // 严格防越权：仅允许操作操作者自身拥有且为具体菜单/按钮的节点
        $scopedGrants = array_values(array_intersect($normalizedGrants, $operatorConcreteIds));
        $scopedDenies = array_values(array_intersect($normalizedDenies, $operatorConcreteIds));

        // 仅允许收回角色本身已有的权限
        $scopedDenies = array_values(array_intersect($scopedDenies, $targetRoleConcreteIds));
        // 追加去重：去除角色已有权限及与 deny 重叠的项
        $scopedGrants = array_values(array_diff($scopedGrants, $targetRoleConcreteIds, $scopedDenies));

        $oldGrants = AdminMenu::menuIdsByAdmin((int) $target->id, AdminMenu::MODE_GRANT);
        $oldDenies = AdminMenu::menuIdsByAdmin((int) $target->id, AdminMenu::MODE_DENY);

        // 保留超出当前操作者视野范围的历史个人配置，避免低权限管理员误清高权限管理员配置的权限
        $preservedGrants = array_values(array_diff(
            array_intersect($oldGrants, $concreteActiveIds),
            $operatorConcreteIds,
            $targetRoleConcreteIds,
        ));
        $preservedDenies = array_values(array_diff(
            array_intersect($oldDenies, $targetRoleConcreteIds),
            $operatorConcreteIds,
        ));

        $finalGrants = array_values(array_unique(array_merge($preservedGrants, $scopedGrants)));
        $finalDenies = array_values(array_unique(array_merge($preservedDenies, $scopedDenies)));
        $finalGrants = array_values(array_diff($finalGrants, $finalDenies));

        $sortedOldGrants = $oldGrants;
        $sortedNewGrants = $finalGrants;
        $sortedOldDenies = $oldDenies;
        $sortedNewDenies = $finalDenies;
        sort($sortedOldGrants);
        sort($sortedNewGrants);
        sort($sortedOldDenies);
        sort($sortedNewDenies);

        $changed = $sortedOldGrants !== $sortedNewGrants || $sortedOldDenies !== $sortedNewDenies;

        DB::transaction(static function () use ($operator, $target, $finalGrants, $finalDenies, $changed): void {
            AdminMenu::query()->where('admin_id', $target->id)->delete();

            $now = now();
            $rows = [];
            foreach ($finalGrants as $menuId) {
                $rows[] = [
                    'admin_id' => $target->id,
                    'menu_id' => $menuId,
                    'mode' => AdminMenu::MODE_GRANT,
                    'operator_id' => $operator->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach ($finalDenies as $menuId) {
                $rows[] = [
                    'admin_id' => $target->id,
                    'menu_id' => $menuId,
                    'mode' => AdminMenu::MODE_DENY,
                    'operator_id' => $operator->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                AdminMenu::query()->insert($rows);
            }

            if ($changed) {
                $target->tokens()->delete();
            }
        });

        return [
            'grant_menu_ids' => $finalGrants,
            'deny_menu_ids' => $finalDenies,
            'grant_count' => count($finalGrants),
            'deny_count' => count($finalDenies),
            'changed' => $changed,
        ];
    }

    /**
     * 将来源账号的个人权限覆盖复制到多个目标账号。
     *
     * @param  list<int|string>  $targetAdminIds
     * @return array{copied_count: int}
     */
    public function copyPersonalPermissions(Admin $operator, Admin $source, array $targetAdminIds): array
    {
        $this->assertConfigurableTarget($operator, $source, true);

        $filteredTargetIds = array_values(array_diff(
            $this->normalizeIds($targetAdminIds),
            [(int) $source->id, (int) $operator->id],
        ));

        if ($filteredTargetIds === []) {
            throw new \DomainException(__('system::messages.personal_perm_copy_target_required'), 422);
        }

        $targets = Admin::query()
            ->whereIn('id', $filteredTargetIds)
            ->get()
            ->keyBy('id');

        if ($targets->count() !== count($filteredTargetIds)) {
            throw new \DomainException(__('system::messages.personal_perm_target_not_found'), 422);
        }

        foreach ($filteredTargetIds as $targetId) {
            /** @var Admin $target */
            $target = $targets->get($targetId);
            $this->assertConfigurableTarget($operator, $target);
        }

        $sourceGrants = AdminMenu::menuIdsByAdmin((int) $source->id, AdminMenu::MODE_GRANT);
        $sourceDenies = AdminMenu::menuIdsByAdmin((int) $source->id, AdminMenu::MODE_DENY);

        DB::transaction(function () use ($operator, $filteredTargetIds, $targets, $sourceGrants, $sourceDenies): void {
            foreach ($filteredTargetIds as $targetId) {
                /** @var Admin $target */
                $target = $targets->get($targetId);
                $this->savePersonalPermissions($operator, $target, $sourceGrants, $sourceDenies);
            }
        });

        return [
            'copied_count' => count($filteredTargetIds),
        ];
    }

    /**
     * 提取具体可分配菜单 ID（排除含子节点的目录型容器 type=1）。
     *
     * @param  Collection<int, Menu>  $menus
     * @return list<int>
     */
    private function extractConcreteMenuIds(Collection $menus): array
    {
        $hasChildren = [];
        foreach ($menus as $menu) {
            $parentId = (int) $menu->parent_id;
            if ($parentId > 0) {
                $hasChildren[$parentId] = true;
            }
        }

        $ids = [];
        foreach ($menus as $menu) {
            $id = (int) $menu->id;
            if ((int) $menu->type === 1 && isset($hasChildren[$id])) {
                continue;
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    private function normalizeIds(array $ids): array
    {
        $normalized = [];
        foreach ($ids as $id) {
            $intId = (int) $id;
            if ($intId > 0) {
                $normalized[] = $intId;
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @param  Collection<int, Menu>  $rows
     * @param  array<int, array{name: string, title: string, enabled: bool, dev_only: bool}>  $moduleMap
     * @return array<int, mixed>
     */
    private function buildTree(Collection $rows, int $parentId, array $moduleMap): array
    {
        $branch = [];

        foreach ($rows->where('parent_id', $parentId) as $item) {
            $branch[] = [
                'id' => (int) $item->id,
                'parent_id' => (int) $item->parent_id,
                'type' => (int) $item->type,
                'name' => $item->name,
                'title' => $item->title,
                'permission' => $item->permission,
                'icon' => $item->icon,
                'sort' => (int) $item->sort,
                'status' => (int) $item->status,
                'module' => $moduleMap[(int) $item->id] ?? null,
                'children' => $this->buildTree($rows, (int) $item->id, $moduleMap),
            ];
        }

        return $branch;
    }
}
