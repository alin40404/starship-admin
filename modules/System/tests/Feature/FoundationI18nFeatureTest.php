<?php

namespace Modules\System\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\System\App\Models\Admin;
use Modules\System\App\Models\Category;
use Modules\System\App\Models\DictItem;
use Modules\System\App\Models\DictType;
use Modules\System\App\Models\Language;
use Modules\System\App\Models\Role;
use Modules\System\App\Models\Setting;
use Modules\System\App\Support\DictStore;
use Modules\System\App\Support\SettingStore;
use Modules\System\App\Support\SystemI18n;
use Tests\TestCase;

class FoundationI18nFeatureTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        SystemI18n::clearCache();
        DictStore::clearRequestCache();
        SettingStore::forget();

        // 事务内确保 zh-CN 与 en-US 为启用且必填，避免受本地手动切换影响
        Language::query()->where('code', 'zh-CN')->update(['enabled' => 1, 'is_required' => 1, 'is_default' => 1, 'portal_enabled' => 1]);
        Language::query()->where('code', 'en-US')->update(['enabled' => 1, 'is_required' => 1, 'portal_enabled' => 1]);
        SystemI18n::clearCache();
    }

    private function asSuperAdmin(): array
    {
        $role = Role::query()->where('code', 'super_admin')->firstOrFail();
        $suffix = bin2hex(random_bytes(4));
        $admin = Admin::query()->create([
            'username' => 'fi18n_test_'.$suffix,
            'password' => bcrypt('password123'),
            'real_name' => 'Foundation I18n Tester',
            'email' => "fi18n_{$suffix}@example.com",
            'mobile' => '138'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
            'status' => 1,
        ]);
        $admin->roles()->sync([$role->id]);
        $token = $admin->createToken('fi18n-test')->plainTextToken;

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_category_i18n_crud_options_and_search(): void
    {
        $headers = $this->asSuperAdmin();

        // 缺少必填语言 en-US 时应报 422
        $this->withHeaders($headers)
            ->postJson('/admin-api/system/categories', [
                'type' => 'page',
                'slug' => 'i18n-fail-'.bin2hex(random_bytes(2)),
                'i18n' => [
                    'name' => ['zh-CN' => '出海服务'],
                ],
            ])
            ->assertStatus(422);

        // 正常创建带 i18n 的分类
        $slug = 'global-service-'.bin2hex(random_bytes(3));
        $createRes = $this->withHeaders($headers)
            ->postJson('/admin-api/system/categories', [
                'type' => 'page',
                'slug' => $slug,
                'i18n' => [
                    'name' => [
                        'zh-CN' => '出海服务',
                        'en-US' => 'Global Services',
                    ],
                    'keywords' => [
                        'zh-CN' => '出海',
                        'en-US' => 'global',
                    ],
                    'description' => [
                        'zh-CN' => '一站式出海服务',
                        'en-US' => 'One-stop global services',
                    ],
                ],
                'status' => 'normal',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', '出海服务')
            ->assertJsonPath('data.i18n.name.en-US', 'Global Services');

        $categoryId = (int) $createRes->json('data.id');

        // optionsTree 按 Accept-Language 返回对应语言名称
        $enTree = $this->withHeaders(array_merge($headers, ['Accept-Language' => 'en-US']))
            ->getJson('/admin-api/system/category-options/tree?type=page')
            ->assertOk();
        $enNode = collect($enTree->json('data'))->firstWhere('id', $categoryId);
        $this->assertNotNull($enNode);
        $this->assertSame('Global Services', $enNode['name']);

        // 搜索能够命中 i18n JSON 中的英文译文
        $searchTree = $this->withHeaders($headers)
            ->getJson('/admin-api/system/categories/tree?search=Global%20Services')
            ->assertOk();
        $searchNode = collect($searchTree->json('data'))->firstWhere('id', $categoryId);
        $this->assertNotNull($searchNode);

        // 旧版平铺 name 兼容
        $legacySlug = 'legacy-cat-'.bin2hex(random_bytes(3));
        $legacyRes = $this->withHeaders($headers)
            ->postJson('/admin-api/system/categories', [
                'type' => 'page',
                'slug' => $legacySlug,
                'name' => '旧版分类',
                'status' => 'normal',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', '旧版分类')
            ->assertJsonPath('data.i18n.name.zh-CN', '旧版分类');

        $this->assertSame('旧版分类', Category::query()->findOrFail($legacyRes->json('data.id'))->name);
    }

    public function test_dict_i18n_crud_and_store_resolution(): void
    {
        $headers = $this->asSuperAdmin();
        $typeCode = 'i18n_test_'.bin2hex(random_bytes(3));

        // 字典类型留空或缺少必填语言 en-US 时均报 422
        $this->withHeaders($headers)
            ->postJson('/admin-api/system/dict-types', [
                'code' => $typeCode,
                'i18n' => [],
            ])
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->postJson('/admin-api/system/dict-types', [
                'code' => $typeCode,
                'i18n' => [
                    'zh-CN' => '测试字典',
                ],
            ])
            ->assertStatus(422);

        $typeRes = $this->withHeaders($headers)
            ->postJson('/admin-api/system/dict-types', [
                'code' => $typeCode,
                'i18n' => [
                    'zh-CN' => '测试字典',
                    'en-US' => 'Test Dictionary',
                ],
                'status' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', '测试字典')
            ->assertJsonPath('data.i18n.en-US', 'Test Dictionary');

        $typeId = (int) $typeRes->json('data.id');

        // 新增字典项缺少必填语言 en-US 时应报 422
        $this->withHeaders($headers)
            ->postJson('/admin-api/system/dict-items', [
                'dict_type_id' => $typeId,
                'value' => 'alpha_missing_en',
                'i18n' => [
                    'zh-CN' => '甲项',
                ],
                'sort' => 10,
                'status' => 1,
            ])
            ->assertStatus(422);

        // 新增带 i18n、icon 与 color 的字典项
        $itemRes = $this->withHeaders($headers)
            ->postJson('/admin-api/system/dict-items', [
                'dict_type_id' => $typeId,
                'value' => 'alpha',
                'icon' => 'lucide:star',
                'color' => 'green',
                'i18n' => [
                    'zh-CN' => '甲项',
                    'en-US' => 'Alpha Item',
                ],
                'sort' => 10,
                'status' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('data.label', '甲项')
            ->assertJsonPath('data.icon', 'lucide:star')
            ->assertJsonPath('data.color', 'green');

        $itemId = (int) $itemRes->json('data.id');

        // DictStore 按语言解析并透传 icon / color
        $enOptions = DictStore::options($typeCode, 'en-US');
        $this->assertSame('Alpha Item', $enOptions[0]['label']);
        $this->assertSame('lucide:star', $enOptions[0]['icon']);
        $this->assertSame('green', $enOptions[0]['color']);

        $zhOptions = DictStore::options($typeCode, 'zh-CN');
        $this->assertSame('甲项', $zhOptions[0]['label']);

        // 接口 options 响应 Accept-Language 并返回 icon / color
        $this->withHeaders(array_merge($headers, ['Accept-Language' => 'en-US']))
            ->getJson("/admin-api/system/dict-options/{$typeCode}")
            ->assertOk()
            ->assertJsonPath('data.0.label', 'Alpha Item')
            ->assertJsonPath('data.0.icon', 'lucide:star')
            ->assertJsonPath('data.0.color', 'green');

        // 更新译文与 icon/color 后缓存应立即失效
        $this->withHeaders($headers)
            ->postJson("/admin-api/system/dict-items/{$itemId}", [
                'icon' => 'lucide:zap',
                'color' => 'purple',
                'i18n' => [
                    'zh-CN' => '甲项新',
                    'en-US' => 'Alpha Updated',
                ],
            ])
            ->assertOk();

        $updatedOptions = DictStore::options($typeCode, 'en-US');
        $this->assertSame('Alpha Updated', $updatedOptions[0]['label']);
        $this->assertSame('lucide:zap', $updatedOptions[0]['icon']);
        $this->assertSame('purple', $updatedOptions[0]['color']);

        // 旧记录（i18n 为 null）回退原 label
        DictItem::query()->create([
            'dict_type_id' => $typeId,
            'value' => 'beta',
            'label' => '旧版标签',
            'i18n' => null,
            'sort' => 20,
            'status' => 1,
        ]);
        DictStore::forget($typeCode);
        $this->assertSame('旧版标签', DictStore::labelMap($typeCode, 'en-US')['beta']);
        $this->assertNotNull(DictType::query()->find($typeId));
    }

    public function test_site_config_i18n_and_legacy_plain_string_compatibility(): void
    {
        $headers = $this->asSuperAdmin();

        // 1. JSON 字符串格式保存 site.name，数组格式保存 site.subtitle
        $this->withHeaders($headers)
            ->postJson('/admin-api/system/configs', [
                'items' => [
                    [
                        'key' => 'site.name',
                        'type' => 'i18n',
                        'group_name' => 'basic',
                        'value' => json_encode(['zh-CN' => '星舰后台', 'en-US' => 'Starship Console'], JSON_UNESCAPED_UNICODE),
                    ],
                    [
                        'key' => 'site.subtitle',
                        'type' => 'i18n',
                        'group_name' => 'basic',
                        'value' => ['zh-CN' => '企业级底座', 'en-US' => 'Enterprise Foundation'],
                    ],
                ],
            ])
            ->assertOk();

        $this->withHeaders(['Accept-Language' => 'en-US'])
            ->getJson('/admin-api/system/site')
            ->assertOk()
            ->assertJsonPath('data.name', 'Starship Console')
            ->assertJsonPath('data.subtitle', 'Enterprise Foundation')
            ->assertJsonPath('data.name_i18n.zh-CN', '星舰后台');

        $this->withHeaders(['Accept-Language' => 'zh-CN'])
            ->getJson('/admin-api/system/site')
            ->assertOk()
            ->assertJsonPath('data.name', '星舰后台')
            ->assertJsonPath('data.subtitle', '企业级底座');

        // 2. 前台页面渲染读取 siteBranding['name']
        $homeEn = $this->withCookie('locale', 'en-US')->get('/');
        $homeEn->assertOk();
        $this->assertStringContainsString('Starship Console', $homeEn->getContent());

        // 3. 兼容旧纯字符串值
        Setting::query()->where('key', 'site.name')->update(['value' => 'Legacy Site']);
        SettingStore::forget();
        $this->withHeaders(['Accept-Language' => 'en-US'])
            ->getJson('/admin-api/system/site')
            ->assertOk()
            ->assertJsonPath('data.name', 'Legacy Site')
            ->assertJsonPath('data.name_i18n.zh-CN', 'Legacy Site');
    }

    public function test_plugins_and_themes_manifest_i18n(): void
    {
        $headers = $this->asSuperAdmin();

        // 插件列表：中英文标题、描述、类型与页签标题应随 Accept-Language 切换
        $zhPlugins = $this->withHeaders(array_merge($headers, ['Accept-Language' => 'zh-CN']))
            ->getJson('/admin-api/dev/plugins')
            ->assertOk();
        $zhMail = collect($zhPlugins->json('data.items'))->firstWhere('slug', 'mail-smtp');
        $this->assertNotNull($zhMail);
        $this->assertSame('SMTP 邮件', $zhMail['title']);
        $this->assertSame('邮件', $zhMail['type_label']);
        $this->assertSame('配置', collect($zhMail['pages'])->firstWhere('key', 'config')['title'] ?? null);
        $this->assertSame('支付方式', collect($zhPlugins->json('data.types'))->firstWhere('value', 'payment')['label'] ?? null);

        $enPlugins = $this->withHeaders(array_merge($headers, ['Accept-Language' => 'en-US']))
            ->getJson('/admin-api/dev/plugins')
            ->assertOk();
        $enMail = collect($enPlugins->json('data.items'))->firstWhere('slug', 'mail-smtp');
        $this->assertNotNull($enMail);
        $this->assertSame('SMTP Mail', $enMail['title']);
        $this->assertSame('Email', $enMail['type_label']);
        $this->assertSame('Configuration', collect($enMail['pages'])->firstWhere('key', 'config')['title'] ?? null);
        $this->assertSame('Payment', collect($enPlugins->json('data.types'))->firstWhere('value', 'payment')['label'] ?? null);
        $this->assertStringContainsString('SMTP email delivery adapter plugin', (string) $enMail['description']);

        // 主题列表：仅在仓库包含 default/corporate 主题时校验（如 starship-admin）
        if (is_file(dirname(base_path()).'/themes/default/theme.json')) {
            $zhThemes = $this->withHeaders(array_merge($headers, ['Accept-Language' => 'zh-CN']))
                ->getJson('/admin-api/dev/themes')
                ->assertOk();
            $zhDefault = collect($zhThemes->json('data'))->firstWhere('slug', 'default');
            $this->assertNotNull($zhDefault);
            $this->assertSame('默认主题', $zhDefault['title']);
            $this->assertSame('前台', $zhDefault['type_label']);

            $enThemes = $this->withHeaders(array_merge($headers, ['Accept-Language' => 'en-US']))
                ->getJson('/admin-api/dev/themes')
                ->assertOk();
            $enDefault = collect($enThemes->json('data'))->firstWhere('slug', 'default');
            $this->assertNotNull($enDefault);
            $this->assertSame('Default Theme', $enDefault['title']);
            $this->assertSame('Frontend', $enDefault['type_label']);
            $this->assertStringContainsString('Starship default theme', (string) $enDefault['description']);
        }
    }

    public function test_dev_modules_manifest_i18n(): void
    {
        $headers = $this->asSuperAdmin();

        $zhRes = $this->withHeaders(array_merge($headers, ['Accept-Language' => 'zh-CN']))
            ->getJson('/admin-api/dev/modules')
            ->assertOk();
        $zhItems = collect($zhRes->json('data'));
        $this->assertSame('系统管理', $zhItems->firstWhere('name', 'system')['title'] ?? null);
        $this->assertSame('System Management', $zhItems->firstWhere('name', 'system')['i18n']['title']['en-US'] ?? null);
        $this->assertSame('会员中心', $zhItems->firstWhere('name', 'member')['title'] ?? null);
        $this->assertSame('代码生成', $zhItems->firstWhere('name', 'generator')['title'] ?? null);
        $this->assertSame('lucide:settings', $zhItems->firstWhere('name', 'system')['icon'] ?? null);
        $this->assertSame('#2563eb', $zhItems->firstWhere('name', 'system')['icon_color'] ?? null);

        $this->withHeaders(array_merge($headers, ['Accept-Language' => 'zh-CN']))
            ->getJson('/admin-api/dev/modules/system')
            ->assertOk()
            ->assertJsonPath('data.manifest_path', 'modules/System/module.json');

        $enRes = $this->withHeaders(array_merge($headers, ['Accept-Language' => 'en-US']))
            ->getJson('/admin-api/dev/modules')
            ->assertOk();
        $enItems = collect($enRes->json('data'));
        $this->assertSame('System Management', $enItems->firstWhere('name', 'system')['title'] ?? null);
        $this->assertSame('Member Center', $enItems->firstWhere('name', 'member')['title'] ?? null);
        $this->assertSame('Code Generator', $enItems->firstWhere('name', 'generator')['title'] ?? null);

        if ($enItems->firstWhere('name', 'partner') !== null) {
            $this->assertSame('Partner Platform', $enItems->firstWhere('name', 'partner')['title'] ?? null);
            $this->assertSame('lucide:handshake', $enItems->firstWhere('name', 'partner')['icon'] ?? null);
            $this->assertSame('#0891b2', $enItems->firstWhere('name', 'partner')['icon_color'] ?? null);
        }

        $this->withHeaders(array_merge($headers, ['Accept-Language' => 'en-US']))
            ->postJson('/admin-api/dev/modules/system/status', ['enabled' => false])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Cannot disable the System module');

        $this->withHeaders(array_merge($headers, ['Accept-Language' => 'zh-CN']))
            ->postJson('/admin-api/dev/modules/system/status', ['enabled' => false])
            ->assertStatus(422)
            ->assertJsonPath('message', '不能禁用 System 模块');
    }
}
