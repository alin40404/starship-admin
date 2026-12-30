<?php

namespace Modules\System\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\System\App\Models\Admin;
use Modules\System\App\Models\Language;
use Modules\System\App\Models\Role;
use Modules\System\App\Support\SystemI18n;
use Tests\TestCase;

class LanguageFeatureTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        SystemI18n::clearCache();
    }

    private function asSuperAdmin(): array
    {
        $role = Role::query()->where('code', 'super_admin')->firstOrFail();
        $suffix = bin2hex(random_bytes(4));
        $admin = Admin::query()->create([
            'username' => 'lang_test_'.$suffix,
            'password' => bcrypt('password123'),
            'real_name' => 'Language Tester',
            'email' => "lang_{$suffix}@example.com",
            'mobile' => '139'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
            'status' => 1,
        ]);
        $admin->roles()->sync([$role->id]);
        $token = $admin->createToken('lang-test')->plainTextToken;

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_public_endpoints_respect_portal_enabled_isolation(): void
    {
        // 在事务内明确构造测试前置态，避免受运营手动调整本地库开关影响
        Language::query()->where('code', 'zh-TW')->update(['enabled' => 1, 'portal_enabled' => 0]);
        Language::query()->where('code', 'ar-AE')->update(['enabled' => 0, 'portal_enabled' => 0]);
        SystemI18n::clearCache();

        // zh-TW enabled=1, portal_enabled=0：应出现在 active，不应出现在 portal
        $activeRes = $this->getJson('/admin-api/system/languages/active')
            ->assertOk()
            ->assertJsonPath('code', 0);
        $activeCodes = collect($activeRes->json('data'))->pluck('code')->all();
        $this->assertContains('zh-CN', $activeCodes);
        $this->assertContains('en-US', $activeCodes);
        $this->assertContains('zh-TW', $activeCodes);
        $this->assertNotContains('ar-AE', $activeCodes);

        $portalRes = $this->getJson('/api/system/languages')
            ->assertOk()
            ->assertJsonPath('code', 0);
        $portalCodes = collect($portalRes->json('data'))->pluck('code')->all();
        $this->assertContains('zh-CN', $portalCodes);
        $this->assertContains('en-US', $portalCodes);
        $this->assertNotContains('zh-TW', $portalCodes);
        $this->assertNotContains('ar-AE', $portalCodes);
    }

    public function test_crud_default_protection_and_portal_gate(): void
    {
        $headers = $this->asSuperAdmin();

        $zhCn = Language::query()->where('code', 'zh-CN')->firstOrFail();

        // 默认语言不可停用、不可隐藏前台可见
        $this->withHeaders($headers)
            ->postJson("/admin-api/system/languages/{$zhCn->id}/status", ['enabled' => 0])
            ->assertStatus(422);

        $this->withHeaders($headers)
            ->postJson("/admin-api/system/languages/{$zhCn->id}/portal-status", ['portal_enabled' => 0])
            ->assertStatus(422);

        // 停用状态下（如 ar-AE）不可直接开启前台可见
        $arAe = Language::query()->where('code', 'ar-AE')->firstOrFail();
        $this->withHeaders($headers)
            ->postJson("/admin-api/system/languages/{$arAe->id}/portal-status", ['portal_enabled' => 1])
            ->assertStatus(422);

        // 启用 ar-AE 后再开启前台可见，应立即出现在 /api/system/languages
        $this->withHeaders($headers)
            ->postJson("/admin-api/system/languages/{$arAe->id}/status", ['enabled' => 1])
            ->assertOk()
            ->assertJsonPath('data.enabled', 1);

        $this->withHeaders($headers)
            ->postJson("/admin-api/system/languages/{$arAe->id}/portal-status", ['portal_enabled' => 1])
            ->assertOk()
            ->assertJsonPath('data.portal_enabled', 1);

        $portalCodes = collect($this->getJson('/api/system/languages')->json('data'))->pluck('code')->all();
        $this->assertContains('ar-AE', $portalCodes);

        // 新增自定义语言并验证自动派生 laravel_locale 与动态必填校验
        $createRes = $this->withHeaders($headers)
            ->postJson('/admin-api/system/languages', [
                'code' => 'ms-MY',
                'name' => '马来语',
                'native_name' => 'Bahasa Melayu',
                'direction' => 'ltr',
                'fallback_code' => 'en-US',
                'is_required' => 0,
                'enabled' => 1,
                'portal_enabled' => 0,
                'sort' => 150,
            ])
            ->assertOk()
            ->assertJsonPath('data.laravel_locale', 'ms_MY');

        $createdId = (int) $createRes->json('data.id');
        $this->withHeaders($headers)
            ->getJson("/admin-api/system/languages/{$createdId}")
            ->assertOk()
            ->assertJsonPath('data.code', 'ms-MY');

        // 乐观锁冲突返回 409
        $this->withHeaders($headers)
            ->postJson("/admin-api/system/languages/{$createdId}", [
                'name' => '马来语（改）',
                'lock_version' => 999,
            ])
            ->assertStatus(409);

        // 正常更新并递增版本号
        $this->withHeaders($headers)
            ->postJson("/admin-api/system/languages/{$createdId}", [
                'name' => '马来语（新）',
                'lock_version' => 0,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', '马来语（新）')
            ->assertJsonPath('data.lock_version', 1);
    }

    public function test_frontend_locale_route_and_rtl_direction_sharing(): void
    {
        // 旧格式 /locale/zh_CN、/locale/en 兼容放行
        $this->get('/locale/zh_CN')->assertRedirect()->assertCookie('locale', 'zh-CN');
        $this->get('/locale/en')->assertRedirect()->assertCookie('locale', 'en-US');

        // 新格式未开放前台的语言应返回 404
        $this->get('/locale/zh-TW')->assertNotFound();
        $this->get('/locale/ar-AE')->assertNotFound();

        // 开启 ar-AE（RTL）前台可见后放行，并验证首页渲染出 lang="ar-AE" 与 dir="rtl"
        $arAe = Language::query()->where('code', 'ar-AE')->firstOrFail();
        $arAe->update(['enabled' => 1, 'portal_enabled' => 1]);
        SystemI18n::clearCache();

        $this->get('/locale/ar-AE')->assertRedirect()->assertCookie('locale', 'ar-AE');

        $homeRes = $this->withCookie('locale', 'ar-AE')->get('/');
        $homeRes->assertOk();
        $content = $homeRes->getContent();
        $this->assertStringContainsString('lang="ar-AE"', $content);
        $this->assertStringContainsString('dir="rtl"', $content);
    }

    public function test_system_i18n_resolve_fallback_chain(): void
    {
        $map = [
            'zh-CN' => '新加坡',
            'en-US' => 'Singapore',
        ];

        $this->assertSame('新加坡', SystemI18n::resolve($map, 'zh-CN'));
        $this->assertSame('Singapore', SystemI18n::resolve($map, 'en'));
        // zh-TW 的 fallback_code 是 zh-CN
        $this->assertSame('新加坡', SystemI18n::resolve($map, 'zh-TW'));
        // 未配置的法语回退默认语言 zh-CN
        $this->assertSame('新加坡', SystemI18n::resolve($map, 'fr-FR'));
    }
}
