<?php

namespace Starship\Core\Tests\Unit;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Starship\Core\Plugin\PluginLifecycle;
use Starship\Core\Plugin\PluginManager;
use Starship\Core\Tests\TestCase;

class PluginLifecycleDeleteTest extends TestCase
{
    private string $slug;

    private string $pluginPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->slug = 'tmp-delete-'.substr(uniqid('', true), -6);
        $this->pluginPath = rtrim((string) config('starship.plugins_path'), '/\\')
            .DIRECTORY_SEPARATOR.$this->slug;

        File::ensureDirectoryExists($this->pluginPath);
        File::put(
            $this->pluginPath.DIRECTORY_SEPARATOR.'plugin.json',
            json_encode([
                'name' => 'TmpDelete',
                'slug' => $this->slug,
                'title' => 'Tmp Delete',
                'version' => '1.0.0',
                'type' => 'feature',
                'require' => ['modules' => []],
            ], JSON_UNESCAPED_UNICODE),
        );
    }

    protected function tearDown(): void
    {
        if (isset($this->pluginPath) && File::isDirectory($this->pluginPath)) {
            File::deleteDirectory($this->pluginPath);
        }

        parent::tearDown();
    }

    #[Test]
    public function delete_removes_directory(): void
    {
        $this->assertNotNull($this->app->make(PluginManager::class)->findBySlug($this->slug));

        $this->app->make(PluginLifecycle::class)->delete($this->slug);

        $this->assertDirectoryDoesNotExist($this->pluginPath);
        $this->assertNull($this->app->make(PluginManager::class)->findBySlug($this->slug));
    }

    #[Test]
    public function default_plugins_are_not_protected_by_default(): void
    {
        $this->assertSame([], config('starship.protected_plugins'));
    }

    #[Test]
    public function delete_refuses_protected_plugin(): void
    {
        config()->set('starship.protected_plugins', [$this->slug]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('受保护插件不可删除');

        $this->app->make(PluginLifecycle::class)->delete($this->slug);
    }
}
