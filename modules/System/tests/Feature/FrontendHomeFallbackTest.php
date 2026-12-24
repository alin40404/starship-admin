<?php

namespace Modules\System\Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FrontendHomeFallbackTest extends TestCase
{
    #[Test]
    public function home_uses_system_view_when_theme_home_is_missing(): void
    {
        view()->replaceNamespace('theme', sys_get_temp_dir().DIRECTORY_SEPARATOR.'starship-missing-theme-views');

        $this->get('/')
            ->assertOk()
            ->assertSee(__('system::frontend.home_title'), false)
            ->assertSee(__('system::frontend.home_lede'), false)
            ->assertDontSee('data-theme-slug', false);
    }

    #[Test]
    public function home_keeps_theme_view_when_theme_home_exists(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-theme-slug', false);
    }
}
