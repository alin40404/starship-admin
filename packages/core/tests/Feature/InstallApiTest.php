<?php

namespace Starship\Core\Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Starship\Core\Install\InstallLock;
use Starship\Core\Tests\TestCase;

class InstallApiTest extends TestCase
{
    protected function tearDown(): void
    {
        $lock = new InstallLock;
        if (File::exists($lock->path())) {
            File::delete($lock->path());
        }

        parent::tearDown();
    }

    public function test_status_is_public_and_reports_not_installed(): void
    {
        $response = $this->getJson('/admin-api/install/status');

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.installed', false)
            ->assertJsonPath('data.web_install_allowed', \PHP_SAPI !== 'cli-server')
            ->assertJsonPath('data.runtime', \PHP_SAPI);
    }

    public function test_business_admin_api_blocked_when_not_installed(): void
    {
        $lock = new InstallLock;
        if (File::exists($lock->path())) {
            File::delete($lock->path());
        }

        $this->assertFalse($lock->isInstalled());

        Route::middleware(['api', 'admin.installed'])->get(
            '/admin-api/__install_guard_probe',
            static fn () => response()->json([
                'code' => 0,
                'message' => 'ok',
                'data' => ['ok' => true],
            ]),
        );

        $this->getJson('/admin-api/__install_guard_probe')
            ->assertStatus(503)
            ->assertJsonPath('code', 50301)
            ->assertJsonPath('data.installed', false);

        $this->getJson('/admin-api/install/status')
            ->assertOk()
            ->assertJsonPath('data.installed', false);
    }

    public function test_requirements_available_when_not_installed(): void
    {
        $response = $this->getJson('/admin-api/install/requirements');

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonStructure([
                'data' => [
                    'passed',
                    'php' => ['required', 'current', 'passed'],
                    'extensions',
                    'directories',
                ],
            ]);
    }

    public function test_mutating_endpoints_blocked_after_lock(): void
    {
        (new InstallLock)->lock();

        $this->getJson('/admin-api/install/status')
            ->assertOk()
            ->assertJsonPath('data.installed', true);

        $this->getJson('/admin-api/install/requirements')
            ->assertStatus(403);

        $this->getJson('/admin-api/install/database')
            ->assertStatus(403);

        $this->postJson('/admin-api/install/database', [
            'connection' => 'sqlite',
            'database' => ':memory:',
            'app_url' => 'http://127.0.0.1:8000',
        ])->assertStatus(403);

        $this->postJson('/admin-api/install/run', [
            'step' => 'prepare',
            'site_name' => 'Starship Admin',
            'username' => 'admin',
            'password' => 'secret123',
            'email' => 'admin@starship.org',
        ])->assertStatus(403);
    }

    public function test_database_defaults_come_from_environment(): void
    {
        $this->setInstallEnv([
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '3306',
            'DB_DATABASE' => 'starship_admin',
            'DB_USERNAME' => 'root',
            'DB_PASSWORD' => 'secret',
            'DB_PREFIX' => 'sa_',
            'APP_URL' => 'http://starship-admin.example.test',
            'CORS_ALLOWED_ORIGINS' => 'http://admin.example.test',
        ]);

        $response = $this->getJson('/admin-api/install/database');

        $response->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.connection', 'mysql')
            ->assertJsonPath('data.database', 'starship_admin')
            ->assertJsonPath('data.username', 'root')
            ->assertJsonPath('data.password_configured', true)
            ->assertJsonPath('data.prefix', 'sa_')
            ->assertJsonPath('data.app_url', 'http://starship-admin.example.test')
            ->assertJsonPath('data.cors_allowed_origins', 'http://admin.example.test')
            ->assertJsonMissingPath('data.password');
    }

    /**
     * @param  array<string, string>  $values
     */
    private function setInstallEnv(array $values): void
    {
        foreach ($values as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    public function test_database_requires_core_fields(): void
    {
        $this->postJson('/admin-api/install/database', [
            'connection' => 'mysql',
        ])->assertStatus(422);
    }

    public function test_run_requires_admin_fields(): void
    {
        $this->postJson('/admin-api/install/run', [
            'password' => 'secret123',
        ])->assertStatus(422);
    }

    public function test_run_requires_step(): void
    {
        $this->postJson('/admin-api/install/run', [
            'site_name' => 'Starship Admin',
            'username' => 'admin',
            'password' => 'secret123',
            'email' => 'admin@starship.org',
        ])->assertStatus(422);
    }
}
