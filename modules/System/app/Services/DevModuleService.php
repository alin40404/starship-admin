<?php

namespace Modules\System\App\Services;

use Starship\Core\Module\Module;
use Starship\Core\Module\ModuleManifest;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use Modules\System\App\Support\SystemI18n;
use RuntimeException;

class DevModuleService
{
    public function modulesPath(): string
    {
        return base_path('../modules');
    }

    /**
     * @return list<array{
     *   name: string,
     *   title: string,
     *   version: string|null,
     *   enabled: bool,
     *   directory: string,
     *   providers: list<string>,
     *   seeders: list<string>,
     *   providers_count: int,
     *   seeders_count: int,
     *   dev_only: bool,
     * }>
     */
    public function list(): array
    {
        $items = [];

        foreach (File::directories($this->modulesPath()) as $directory) {
            $manifestPath = $directory.DIRECTORY_SEPARATOR.'module.json';
            $data = ModuleManifest::load($manifestPath);
            if (! $data) {
                continue;
            }

            $items[] = $this->formatModule(new Module($data), $data, $directory);
        }

        usort($items, static fn (array $left, array $right): int => strcmp($left['name'], $right['name']));

        return $items;
    }

    /**
     * @return array{
     *   name: string,
     *   title: string,
     *   version: string|null,
     *   enabled: bool,
     *   directory: string,
     *   providers: list<string>,
     *   seeders: list<string>,
     *   providers_count: int,
     *   seeders_count: int,
     *   manifest: array<string, mixed>,
     *   manifest_path: string,
     * }
     */
    public function show(string $name): array
    {
        $found = $this->findModuleDirectory($name);
        $data = ModuleManifest::load($found['manifest_path']);
        if (! $data) {
            throw new InvalidArgumentException(__('system::messages.module_invalid_manifest', ['name' => $name]));
        }

        return array_merge(
            $this->formatModule(new Module($data), $data, $found['directory']),
            [
                'manifest' => $data,
                'manifest_path' => $this->relativeManifestPath($found['manifest_path']),
            ],
        );
    }

    /**
     * @return array{
     *   name: string,
     *   title: string,
     *   version: string|null,
     *   enabled: bool,
     *   directory: string,
     *   providers: list<string>,
     *   seeders: list<string>,
     *   providers_count: int,
     *   seeders_count: int,
     * }
     */
    public function updateEnabled(string $name, bool $enabled): array
    {
        if (strtolower($name) === 'system' && ! $enabled) {
            throw new InvalidArgumentException(__('system::messages.module_system_disable_forbidden'));
        }

        $found = $this->findModuleDirectory($name);
        $data = ModuleManifest::load($found['manifest_path']);
        if (! $data) {
            throw new InvalidArgumentException(__('system::messages.module_invalid_manifest', ['name' => $name]));
        }

        $data['enabled'] = $enabled;
        $json = json_encode(
            $data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );

        if ($json === false || file_put_contents($found['manifest_path'], $json.PHP_EOL) === false) {
            throw new RuntimeException(__('system::messages.module_manifest_write_failed'));
        }

        return $this->formatModule(new Module($data), $data, $found['directory']);
    }

    /**
     * @return array{directory: string, manifest_path: string}
     */
    private function findModuleDirectory(string $name): array
    {
        $slug = strtolower($name);

        foreach (File::directories($this->modulesPath()) as $directory) {
            $manifestPath = $directory.DIRECTORY_SEPARATOR.'module.json';
            $data = ModuleManifest::load($manifestPath);
            if (! $data) {
                continue;
            }

            if (strtolower((string) ($data['name'] ?? '')) === $slug) {
                return [
                    'directory' => $directory,
                    'manifest_path' => $manifestPath,
                ];
            }
        }

        throw new InvalidArgumentException(__('system::messages.module_not_found', ['name' => $name]));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *   name: string,
     *   title: string,
     *   version: string|null,
     *   enabled: bool,
     *   directory: string,
     *   providers: list<string>,
     *   seeders: list<string>,
     *   providers_count: int,
     *   seeders_count: int,
     *   dev_only: bool,
     * }
     */
    private function formatModule(Module $module, array $data, string $directory): array
    {
        $preferred = SystemI18n::preferredLocale(request()) ?? app()->getLocale();
        $titleFallback = $module->title();
        $titleMap = SystemI18n::extractManifestFieldMap($data, 'title', $titleFallback);
        $title = SystemI18n::resolveManifestField($data, 'title', $titleFallback, $preferred);
        $icon = isset($data['icon']) && is_scalar($data['icon']) ? trim((string) $data['icon']) : '';
        $iconColor = isset($data['icon_color']) && is_scalar($data['icon_color']) ? trim((string) $data['icon_color']) : '';

        return [
            'name' => $module->name(),
            'title' => $title,
            'i18n' => [
                'title' => $titleMap,
            ],
            'version' => $module->version(),
            'icon' => $icon !== '' ? $icon : null,
            'icon_color' => $iconColor !== '' ? $iconColor : null,
            'enabled' => $module->enabled(),
            'directory' => basename(str_replace('\\', '/', $directory)),
            'providers' => $module->providers(),
            'seeders' => $module->seeders(),
            'providers_count' => count($module->providers()),
            'seeders_count' => count($module->seeders()),
            'dev_only' => $module->devOnly(),
        ];
    }

    private function relativeManifestPath(string $manifestPath): string
    {
        $resolvedRoot = realpath(dirname(base_path())) ?: dirname(base_path());
        $resolvedPath = realpath($manifestPath) ?: $manifestPath;
        $root = rtrim(str_replace('\\', '/', $resolvedRoot), '/').'/';
        $normalized = str_replace('\\', '/', $resolvedPath);

        if (stripos($normalized, $root) === 0) {
            return substr($normalized, strlen($root));
        }

        return $normalized;
    }
}
