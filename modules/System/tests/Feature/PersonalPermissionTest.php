<?php

namespace Modules\System\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\System\App\Models\Admin;
use Modules\System\App\Models\AdminMenu;
use Modules\System\App\Models\Department;
use Modules\System\App\Models\Menu;
use Modules\System\App\Models\Role;
use Modules\System\App\Services\AdminPermissionService;
use Modules\System\App\Support\DataScope;
use Modules\System\App\Support\PersonalPermissionPermissions;
use Modules\System\Database\Seeders\MenuSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PersonalPermissionTest extends TestCase
{
    use RefreshDatabase;

    private Department $rootDept;

    private Department $subDept;

    private Department $otherDept;

    private Menu $catalogA;

    private Menu $menuA1;

    private Menu $btnA1Query;

    private Menu $btnA1Delete;

    private Menu $menuA2;

    private Menu $btnA2Query;

    private Menu $catalogB;

    private Menu $menuB1;

    private Menu $btnB1Query;

    private Menu $personalPermMenu;

    private Menu $btnPpQuery;

    private Menu $btnPpConfig;

    private Menu $btnPpCopy;

    private Admin $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(['admin.installed', 'admin.forbidden_ip', 'admin.maintenance']);

        $this->rootDept = Department::query()->create(['parent_id' => 0, 'name' => '总公司', 'status' => 1]);
        $this->subDept = Department::query()->create(['parent_id' => $this->rootDept->id, 'name' => '研发部', 'status' => 1]);
        $this->otherDept = Department::query()->create(['parent_id' => $this->rootDept->id, 'name' => '财务部', 'status' => 1]);

        $this->catalogA = Menu::query()->create(['parent_id' => 0, 'type' => 1, 'name' => 'CatA', 'title' => '目录A', 'path' => '/cat-a', 'status' => 1, 'sort' => 1]);
        $this->menuA1 = Menu::query()->create(['parent_id' => $this->catalogA->id, 'type' => 2, 'name' => 'MenuA1', 'title' => '菜单A1', 'path' => '/cat-a/m1', 'permission' => 'test.a1', 'status' => 1, 'sort' => 1]);
        $this->btnA1Query = Menu::query()->create(['parent_id' => $this->menuA1->id, 'type' => 3, 'name' => 'A1Query', 'title' => '查询A1', 'permission' => 'test.a1.query', 'status' => 1, 'sort' => 1]);
        $this->btnA1Delete = Menu::query()->create(['parent_id' => $this->menuA1->id, 'type' => 3, 'name' => 'A1Delete', 'title' => '删除A1', 'permission' => 'test.a1.delete', 'status' => 1, 'sort' => 2]);

        $this->menuA2 = Menu::query()->create(['parent_id' => $this->catalogA->id, 'type' => 2, 'name' => 'MenuA2', 'title' => '菜单A2', 'path' => '/cat-a/m2', 'permission' => 'test.a2', 'status' => 1, 'sort' => 2]);
        $this->btnA2Query = Menu::query()->create(['parent_id' => $this->menuA2->id, 'type' => 3, 'name' => 'A2Query', 'title' => '查询A2', 'permission' => 'test.a2.query', 'status' => 1, 'sort' => 1]);

        $this->catalogB = Menu::query()->create(['parent_id' => 0, 'type' => 1, 'name' => 'CatB', 'title' => '目录B', 'path' => '/cat-b', 'status' => 1, 'sort' => 2]);
        $this->menuB1 = Menu::query()->create(['parent_id' => $this->catalogB->id, 'type' => 2, 'name' => 'MenuB1', 'title' => '菜单B1', 'path' => '/cat-b/m1', 'permission' => 'test.b1', 'status' => 1, 'sort' => 1]);
        $this->btnB1Query = Menu::query()->create(['parent_id' => $this->menuB1->id, 'type' => 3, 'name' => 'B1Query', 'title' => '查询B1', 'permission' => 'test.b1.query', 'status' => 1, 'sort' => 1]);

        $this->personalPermMenu = Menu::query()->create(['parent_id' => $this->catalogA->id, 'type' => 2, 'name' => 'PersonalPermMgmt', 'title' => '个人权限', 'path' => '/permission/personal-permissions', 'permission' => PersonalPermissionPermissions::MANAGE, 'status' => 1, 'sort' => 3]);
        $this->btnPpQuery = Menu::query()->create(['parent_id' => $this->personalPermMenu->id, 'type' => 3, 'name' => 'Query', 'title' => '查询', 'permission' => PersonalPermissionPermissions::QUERY, 'status' => 1, 'sort' => 1]);
        $this->btnPpConfig = Menu::query()->create(['parent_id' => $this->personalPermMenu->id, 'type' => 3, 'name' => 'Config', 'title' => '配置', 'permission' => PersonalPermissionPermissions::CONFIG, 'status' => 1, 'sort' => 2]);
        $this->btnPpCopy = Menu::query()->create(['parent_id' => $this->personalPermMenu->id, 'type' => 3, 'name' => 'Copy', 'title' => '复制', 'permission' => PersonalPermissionPermissions::COPY, 'status' => 1, 'sort' => 3]);

        $this->superAdmin = $this->createAdmin('superadmin', $this->rootDept->id, 1);
    }

    #[Test]
    public function effective_permissions_merge_role_grant_and_deny_correctly(): void
    {
        $role = Role::query()->create(['name' => '普通角色', 'code' => 'normal', 'data_scope' => DataScope::DEPT, 'status' => 1]);
        $role->menus()->sync([$this->catalogA->id, $this->menuA1->id, $this->btnA1Query->id, $this->btnA1Delete->id]);

        $staff = $this->createAdmin('staff1', $this->subDept->id);
        $staff->roles()->sync([$role->id]);

        // 追加 MenuA2 + B1Query，收回 A1Delete
        AdminMenu::query()->insert([
            ['admin_id' => $staff->id, 'menu_id' => $this->menuA2->id, 'mode' => AdminMenu::MODE_GRANT, 'operator_id' => $this->superAdmin->id],
            ['admin_id' => $staff->id, 'menu_id' => $this->btnB1Query->id, 'mode' => AdminMenu::MODE_GRANT, 'operator_id' => $this->superAdmin->id],
            ['admin_id' => $staff->id, 'menu_id' => $this->btnA1Delete->id, 'mode' => AdminMenu::MODE_DENY, 'operator_id' => $this->superAdmin->id],
        ]);

        $service = app(AdminPermissionService::class);
        $codes = $service->permissionCodes($staff);

        $this->assertContains('test.a1', $codes);
        $this->assertContains('test.a1.query', $codes);
        $this->assertNotContains('test.a1.delete', $codes);
        $this->assertContains('test.a2', $codes);
        // 仅追加 B1Query 时自动补全父级 MenuB1 与 CatalogB
        $this->assertContains('test.b1.query', $codes);
        $this->assertContains('test.b1', $codes);

        $accessibleIds = $service->accessibleMenus($staff)->pluck('id')->all();
        $this->assertContains($this->catalogB->id, $accessibleIds);
    }

    #[Test]
    public function denying_entire_menu_cascades_buttons_and_keeps_catalog_for_granted_sibling(): void
    {
        $role = Role::query()->create(['name' => '仅A1角色', 'code' => 'role_a1', 'data_scope' => DataScope::DEPT, 'status' => 1]);
        $role->menus()->sync([$this->catalogA->id, $this->menuA1->id, $this->btnA1Query->id, $this->btnA1Delete->id]);

        $staff = $this->createAdmin('staff2', $this->subDept->id);
        $staff->roles()->sync([$role->id]);

        // 收回整个 MenuA1（未显式传按钮 ID），同时在同目录下追加 MenuA2 + A2Query
        AdminMenu::query()->insert([
            ['admin_id' => $staff->id, 'menu_id' => $this->menuA1->id, 'mode' => AdminMenu::MODE_DENY, 'operator_id' => $this->superAdmin->id],
            ['admin_id' => $staff->id, 'menu_id' => $this->menuA2->id, 'mode' => AdminMenu::MODE_GRANT, 'operator_id' => $this->superAdmin->id],
            ['admin_id' => $staff->id, 'menu_id' => $this->btnA2Query->id, 'mode' => AdminMenu::MODE_GRANT, 'operator_id' => $this->superAdmin->id],
        ]);

        $service = app(AdminPermissionService::class);
        $codes = $service->permissionCodes($staff);

        $this->assertNotContains('test.a1', $codes);
        $this->assertNotContains('test.a1.query', $codes);
        $this->assertNotContains('test.a1.delete', $codes);
        $this->assertContains('test.a2', $codes);
        $this->assertContains('test.a2.query', $codes);

        $accessibleIds = $service->accessibleMenus($staff)->pluck('id')->all();
        $this->assertContains($this->catalogA->id, $accessibleIds);

        // 若再清空 grant，目录A 下无任何有效子菜单，空目录应自动裁剪
        AdminMenu::query()->where('admin_id', $staff->id)->where('mode', AdminMenu::MODE_GRANT)->delete();
        $this->assertSame([], $service->accessibleMenus($staff)->pluck('id')->all());
    }

    #[Test]
    public function save_personal_permissions_normalizes_and_revokes_target_tokens(): void
    {
        $role = Role::query()->create(['name' => '普通角色', 'code' => 'role_norm', 'data_scope' => DataScope::DEPT, 'status' => 1]);
        $role->menus()->sync([$this->catalogA->id, $this->menuA1->id, $this->btnA1Query->id, $this->btnA1Delete->id]);

        $staff = $this->createAdmin('staff3', $this->subDept->id);
        $staff->roles()->sync([$role->id]);
        $staff->createToken('admin');
        $this->assertSame(1, $staff->tokens()->count());

        $this->asAdmin($this->superAdmin);

        // 传入冗余 grant（btnA1Query 已在角色中）+ 无效 deny（btnB1Query 不在角色中）+ 有效 grant & deny
        $response = $this->postJson("/admin-api/system/personal-permissions/{$staff->id}", [
            'grant_menu_ids' => [$this->catalogB->id, $this->btnA1Query->id, $this->menuB1->id, $this->btnB1Query->id],
            'deny_menu_ids' => [$this->btnB1Query->id, $this->btnA1Delete->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('data.grant_count', 2)
            ->assertJsonPath('data.deny_count', 1)
            ->assertJsonPath('data.changed', true);

        $grantIds = AdminMenu::menuIdsByAdmin($staff->id, AdminMenu::MODE_GRANT);
        $denyIds = AdminMenu::menuIdsByAdmin($staff->id, AdminMenu::MODE_DENY);
        sort($grantIds);

        $expectedGrants = [$this->menuB1->id, $this->btnB1Query->id];
        sort($expectedGrants);
        $this->assertSame($expectedGrants, $grantIds);
        $this->assertSame([$this->btnA1Delete->id], $denyIds);

        // 变更后目标账号 token 已被清空
        $this->assertSame(0, $staff->tokens()->count());
    }

    #[Test]
    public function prevents_privilege_escalation_self_config_super_config_and_out_of_scope(): void
    {
        $managerRole = Role::query()->create(['name' => '研发主管', 'code' => 'rd_mgr', 'data_scope' => DataScope::DEPT, 'status' => 1]);
        $managerRole->menus()->sync([
            $this->catalogA->id,
            $this->menuA1->id,
            $this->btnA1Query->id,
            $this->personalPermMenu->id,
            $this->btnPpQuery->id,
            $this->btnPpConfig->id,
        ]);

        $staffRole = Role::query()->create(['name' => '研发专员', 'code' => 'rd_staff', 'data_scope' => DataScope::SELF, 'status' => 1]);
        $staffRole->menus()->sync([$this->catalogA->id, $this->menuA1->id, $this->btnA1Query->id]);

        $manager = $this->createAdmin('rd_manager', $this->subDept->id);
        $manager->roles()->sync([$managerRole->id]);

        $subStaff = $this->createAdmin('rd_staff', $this->subDept->id);
        $subStaff->roles()->sync([$staffRole->id]);

        $otherStaff = $this->createAdmin('fin_staff', $this->otherDept->id);
        $otherStaff->roles()->sync([$staffRole->id]);

        // 超管预先给 subStaff 追加了 manager 自己没有的 menuB1
        AdminMenu::query()->create([
            'admin_id' => $subStaff->id,
            'menu_id' => $this->menuB1->id,
            'mode' => AdminMenu::MODE_GRANT,
            'operator_id' => $this->superAdmin->id,
        ]);

        $this->asAdmin($manager);

        // 不能配置自己
        $this->getJson("/admin-api/system/personal-permissions/{$manager->id}")->assertStatus(422);
        // 不能配置超级管理员
        $this->getJson("/admin-api/system/personal-permissions/{$this->superAdmin->id}")->assertStatus(422);
        // 不能配置跨部门管理员
        $this->getJson("/admin-api/system/personal-permissions/{$otherStaff->id}")->assertStatus(403);

        // 尝试越权分配 menuA2（manager 没有）与 btnB1Query（manager 没有），同时收回 btnA1Query（manager 有）
        $this->postJson("/admin-api/system/personal-permissions/{$subStaff->id}", [
            'grant_menu_ids' => [$this->menuA2->id, $this->btnB1Query->id],
            'deny_menu_ids' => [$this->btnA1Query->id],
        ])->assertOk();

        // 越权项不会落库，且超管此前配置的超出 manager 视野的 menuB1 被安全保留
        $this->assertSame([$this->menuB1->id], AdminMenu::menuIdsByAdmin($subStaff->id, AdminMenu::MODE_GRANT));
        $this->assertSame([$this->btnA1Query->id], AdminMenu::menuIdsByAdmin($subStaff->id, AdminMenu::MODE_DENY));
    }

    #[Test]
    public function copy_personal_permissions_overwrites_targets_normalized_by_target_roles(): void
    {
        $roleA = Role::query()->create(['name' => '角色A', 'code' => 'role_copy_a', 'data_scope' => DataScope::DEPT, 'status' => 1]);
        $roleA->menus()->sync([$this->catalogA->id, $this->menuA1->id, $this->btnA1Query->id, $this->btnA1Delete->id]);

        $roleB = Role::query()->create(['name' => '角色B', 'code' => 'role_copy_b', 'data_scope' => DataScope::DEPT, 'status' => 1]);
        $roleB->menus()->sync([$this->catalogA->id, $this->menuA1->id, $this->btnA1Query->id, $this->menuB1->id]);

        $source = $this->createAdmin('src_admin', $this->subDept->id);
        $source->roles()->sync([$roleA->id]);

        $target1 = $this->createAdmin('tgt_admin_1', $this->subDept->id);
        $target1->roles()->sync([$roleA->id]);

        $target2 = $this->createAdmin('tgt_admin_2', $this->subDept->id);
        $target2->roles()->sync([$roleB->id]);

        // 来源账号：追加 menuB1 + btnB1Query，收回 btnA1Delete
        AdminMenu::query()->insert([
            ['admin_id' => $source->id, 'menu_id' => $this->menuB1->id, 'mode' => AdminMenu::MODE_GRANT, 'operator_id' => $this->superAdmin->id],
            ['admin_id' => $source->id, 'menu_id' => $this->btnB1Query->id, 'mode' => AdminMenu::MODE_GRANT, 'operator_id' => $this->superAdmin->id],
            ['admin_id' => $source->id, 'menu_id' => $this->btnA1Delete->id, 'mode' => AdminMenu::MODE_DENY, 'operator_id' => $this->superAdmin->id],
        ]);

        // target1 原有个人权限会被覆盖
        AdminMenu::query()->create([
            'admin_id' => $target1->id,
            'menu_id' => $this->menuA2->id,
            'mode' => AdminMenu::MODE_GRANT,
            'operator_id' => $this->superAdmin->id,
        ]);

        $this->asAdmin($this->superAdmin);

        $this->postJson('/admin-api/system/personal-permissions/copy', [
            'source_admin_id' => $source->id,
            'target_admin_ids' => [$target1->id, $target2->id],
        ])->assertOk()->assertJsonPath('data.copied_count', 2);

        // target1 角色同 source：获得完整 grant & deny，旧 menuA2 被覆盖清除
        $t1Grants = AdminMenu::menuIdsByAdmin($target1->id, AdminMenu::MODE_GRANT);
        sort($t1Grants);
        $expectedT1Grants = [$this->menuB1->id, $this->btnB1Query->id];
        sort($expectedT1Grants);
        $this->assertSame($expectedT1Grants, $t1Grants);
        $this->assertSame([$this->btnA1Delete->id], AdminMenu::menuIdsByAdmin($target1->id, AdminMenu::MODE_DENY));

        // target2 角色已有 menuB1 且没有 btnA1Delete：自动去除冗余 grant 与无效 deny
        $this->assertSame([$this->btnB1Query->id], AdminMenu::menuIdsByAdmin($target2->id, AdminMenu::MODE_GRANT));
        $this->assertSame([], AdminMenu::menuIdsByAdmin($target2->id, AdminMenu::MODE_DENY));

        // 不能从自己复制
        $this->postJson('/admin-api/system/personal-permissions/copy', [
            'source_admin_id' => $this->superAdmin->id,
            'target_admin_ids' => [$target1->id],
        ])->assertStatus(422);
    }

    #[Test]
    public function index_and_options_attach_counts_and_filter_override_and_exclude_self_and_super(): void
    {
        $role = Role::query()->create(['name' => '普通角色', 'code' => 'role_idx', 'data_scope' => DataScope::DEPT, 'status' => 1]);
        $role->menus()->sync([$this->catalogA->id, $this->menuA1->id]);

        $withPerm = $this->createAdmin('with_perm', $this->subDept->id);
        $withPerm->roles()->sync([$role->id]);
        AdminMenu::query()->create([
            'admin_id' => $withPerm->id,
            'menu_id' => $this->menuB1->id,
            'mode' => AdminMenu::MODE_GRANT,
            'operator_id' => $this->superAdmin->id,
        ]);

        $withoutPerm = $this->createAdmin('without_perm', $this->subDept->id);
        $withoutPerm->roles()->sync([$role->id]);

        $this->asAdmin($this->superAdmin);

        $all = $this->getJson('/admin-api/system/personal-permissions')
            ->assertOk()
            ->json('data.data');
        $ids = array_column($all, 'id');
        $this->assertNotContains($this->superAdmin->id, $ids);
        $this->assertContains($withPerm->id, $ids);
        $this->assertContains($withoutPerm->id, $ids);

        $onlyOverride = $this->getJson('/admin-api/system/personal-permissions?has_override=1')
            ->assertOk()
            ->json('data.data');
        $this->assertSame([$withPerm->id], array_column($onlyOverride, 'id'));
        $this->assertSame(1, $onlyOverride[0]['grant_count']);
        $this->assertSame(0, $onlyOverride[0]['deny_count']);
        $this->assertTrue($onlyOverride[0]['has_personal_override']);

        $options = $this->getJson('/admin-api/system/personal-permissions/options?keyword=with_perm')
            ->assertOk()
            ->json('data');
        $this->assertSame([$withPerm->id], array_column($options, 'id'));
        $this->assertSame(1, $options[0]['grant_count']);
    }

    #[Test]
    public function menu_seeder_idempotently_ensures_personal_permission_menu(): void
    {
        // 清空并运行完整 MenuSeeder，再重复运行一次验证幂等
        Menu::query()->forceDelete();
        Role::query()->create(['name' => '超级管理员', 'code' => 'super_admin', 'data_scope' => DataScope::ALL, 'status' => 1]);

        (new MenuSeeder())->run();
        $firstMenu = Menu::query()->where('path', '/permission/personal-permissions')->first();
        $this->assertNotNull($firstMenu);
        $this->assertSame('/permission/personal-permission/index', $firstMenu->component);
        $this->assertSame(3, Menu::query()->where('parent_id', $firstMenu->id)->count());

        // 二次运行进入 ensurePersonalPermissionMenu 分支，不重复建菜单
        (new MenuSeeder())->run();
        $this->assertSame(1, Menu::query()->where('path', '/permission/personal-permissions')->count());
        $this->assertSame(3, Menu::query()->where('parent_id', $firstMenu->id)->count());
    }

    private function asAdmin(Admin $admin): void
    {
        $token = $admin->createToken('admin', ['*'], now()->addHour())->plainTextToken;
        $this->withToken($token);
    }

    private function createAdmin(string $username, int $deptId, int $isSuper = 0): Admin
    {
        return Admin::query()->create([
            'username' => $username,
            'nickname' => $username,
            'password' => 'password123',
            'email' => $username.'@example.com',
            'mobile' => '138'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT),
            'dept_id' => $deptId,
            'status' => 1,
            'is_super' => $isSuper,
        ]);
    }
}
