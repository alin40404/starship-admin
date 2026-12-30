<?php

namespace Modules\System\App\Services;

use Illuminate\Support\Facades\File;
use Modules\System\App\Support\SystemI18n;
use Starship\Core\Event\EventDispatcherInterface;
use Starship\Core\Events\PluginDescriptionResolving;
use Starship\Core\Models\Plugin as PluginModel;
use Starship\Core\Models\PluginConfig;
use Starship\Core\Plugin\Plugin;
use Starship\Core\Plugin\PluginConfigRepository;
use Starship\Core\Plugin\PluginLifecycle;
use Starship\Core\Plugin\PluginManager;
use Starship\Core\Plugin\PluginTypeCatalog;

class PluginService
{
    public function __construct(
        protected PluginManager $pluginManager,
        protected PluginLifecycle $pluginLifecycle,
        protected PluginConfigRepository $pluginConfigRepository,
        protected EventDispatcherInterface $events,
    ) {}

    /**
     * @return array{items: list<array<string, mixed>>, types: list<array{value: string, label: string}>}
     */
    public function list(): array
    {
        $items = $this->pluginManager->allFromFilesystem()
            ->map(fn (Plugin $plugin) => $this->formatPlugin($plugin))
            ->values()
            ->all();

        return [
            'items' => $items,
            'types' => $this->resolveTypeOptions($items),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(string $slug): array
    {
        $plugin = $this->requirePlugin($slug);

        return array_merge($this->formatPlugin($plugin), [
            'manifest' => $plugin->manifest(),
            'manifest_path' => $this->relativeManifestPath($plugin->manifestPath()),
            'config' => $this->pluginConfigRepository->all($slug, masked: true),
            'config_schema' => $this->pluginConfigRepository->schema($slug),
            'frontend' => $plugin->frontend(),
        ]);
    }

    /**
     * @return array{discovered: int, created: int, updated: int}
     */
    public function discover(): array
    {
        return $this->pluginLifecycle->discover();
    }

    /**
     * @return array<string, mixed>
     */
    public function install(string $slug): array
    {
        $plugin = $this->pluginLifecycle->install($slug);

        return $this->formatPlugin($plugin);
    }

    /**
     * @return array<string, mixed>
     */
    public function enable(string $slug): array
    {
        $plugin = $this->pluginLifecycle->enable($slug);

        return $this->formatPlugin($plugin);
    }

    /**
     * @return array<string, mixed>
     */
    public function disable(string $slug): array
    {
        $plugin = $this->pluginLifecycle->disable($slug);

        return $this->formatPlugin($plugin);
    }

    /**
     * @return array<string, mixed>
     */
    public function uninstall(string $slug): array
    {
        $plugin = $this->pluginLifecycle->uninstall($slug);

        return $this->formatPlugin($plugin);
    }

    public function delete(string $slug): void
    {
        if (method_exists($this->pluginLifecycle, 'delete')) {
            $this->pluginLifecycle->delete($slug);

            return;
        }

        // 兼容尚未升级 starship-admin/core 的应用（如 vanzbon-prm）
        $plugin = $this->requirePlugin($slug);
        $slug = $plugin->slug();

        $protected = array_map(
            static fn ($s) => strtolower((string) $s),
            is_array(config('starship.protected_plugins'))
                ? config('starship.protected_plugins')
                : [],
        );
        if (in_array(strtolower($slug), $protected, true)) {
            throw new \InvalidArgumentException("受保护插件不可删除：{$slug}");
        }

        $record = PluginModel::query()->where('slug', $slug)->first();
        if ($record !== null && (int) $record->status !== Plugin::STATUS_DISCOVERED) {
            throw new \InvalidArgumentException("请先卸载插件后再删除：{$slug}");
        }

        $publicRoot = public_path('plugins'.DIRECTORY_SEPARATOR.$slug);
        if (file_exists($publicRoot) || is_link($publicRoot)) {
            $assets = $publicRoot.DIRECTORY_SEPARATOR.'assets';
            if (is_link($assets)) {
                File::delete($assets);
            } elseif (PHP_OS_FAMILY === 'Windows' && is_dir($assets)) {
                exec(sprintf('cmd /c rmdir %s', escapeshellarg($assets)));
            } elseif (File::isDirectory($assets)) {
                File::deleteDirectory($assets);
            }

            if (is_link($publicRoot)) {
                File::delete($publicRoot);
            } elseif (File::isDirectory($publicRoot)) {
                File::deleteDirectory($publicRoot);
            }
        }

        $directory = $plugin->directory();
        if (File::isDirectory($directory)) {
            File::deleteDirectory($directory);
        }

        PluginConfig::query()->where('plugin_slug', $slug)->delete();

        if ($record !== null) {
            $record->delete();
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfig(string $slug): array
    {
        $this->requirePlugin($slug);

        return $this->pluginConfigRepository->all($slug, masked: true);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function updateConfig(string $slug, array $values): array
    {
        $this->requirePlugin($slug);

        return $this->pluginConfigRepository->save($slug, $values);
    }

    protected function resolveDescription(Plugin $plugin, ?string $preferred = null): ?string
    {
        $localizedBase = SystemI18n::resolveManifestField(
            $plugin->manifest(),
            'description',
            $plugin->description() ?? '',
            $preferred,
        );

        /** @var PluginDescriptionResolving $event */
        $event = $this->events->dispatch(new PluginDescriptionResolving(
            $plugin,
            $localizedBase !== '' ? $localizedBase : null,
        ));

        return $event->description;
    }

    /**
     * 结合 manifest.pages[].i18n 本地化插件配置页签标题。
     *
     * @return list<array<string, mixed>>
     */
    protected function localizedPages(Plugin $plugin, string $preferred): array
    {
        $rawPages = $plugin->manifest()['pages'] ?? [];
        $i18nByKey = [];
        if (is_array($rawPages)) {
            foreach ($rawPages as $rawPage) {
                if (is_array($rawPage) && isset($rawPage['key']) && is_string($rawPage['key']) && isset($rawPage['i18n']) && is_array($rawPage['i18n'])) {
                    $i18nByKey[$rawPage['key']] = $rawPage['i18n'];
                }
            }
        }

        return array_map(static function (array $page) use ($i18nByKey, $preferred): array {
            $key = (string) ($page['key'] ?? '');
            if ($key !== '' && isset($i18nByKey[$key])) {
                $resolved = SystemI18n::resolve($i18nByKey[$key], $preferred);
                if ($resolved !== '') {
                    $page['title'] = $resolved;
                }
            }

            return $page;
        }, $plugin->pages());
    }

    protected function requirePlugin(string $slug): Plugin
    {
        $plugin = $this->pluginManager->findBySlug($slug);
        if ($plugin === null) {
            throw new \InvalidArgumentException("插件不存在：{$slug}");
        }

        return $plugin;
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatPlugin(Plugin $plugin): array
    {
        $manifest = $plugin->manifest();
        $preferred = SystemI18n::preferredLocale(request()) ?? app()->getLocale();
        $status = $plugin->status();
        $statusKey = 'system::messages.plugin_status.'.$status;
        $translatedStatus = __($statusKey);
        $statusLabel = $translatedStatus !== $statusKey ? (string) $translatedStatus : $plugin->statusLabel();

        $protected = array_map(
            static fn ($s) => strtolower((string) $s),
            is_array(config('starship.protected_plugins'))
                ? config('starship.protected_plugins')
                : [],
        );

        $titleMap = SystemI18n::extractManifestFieldMap($manifest, 'title', $plugin->title());
        $descriptionMap = SystemI18n::extractManifestFieldMap($manifest, 'description', $plugin->description() ?? '');

        return [
            'name' => $plugin->name(),
            'slug' => $plugin->slug(),
            'title' => SystemI18n::resolveManifestField($manifest, 'title', $plugin->title(), $preferred),
            'type' => $plugin->type(),
            'type_label' => $plugin->typeLabel(),
            'version' => $plugin->version(),
            'description' => $this->resolveDescription($plugin, $preferred),
            'i18n' => [
                'title' => $titleMap,
                'description' => $descriptionMap,
            ],
            'author' => $plugin->author(),
            'directory' => $plugin->directoryName(),
            'namespace' => $plugin->namespace(),
            'status' => $status,
            'status_label' => $statusLabel,
            'enabled' => $plugin->isEnabled(),
            'installed' => $plugin->isInstalled(),
            'deletable' => $status === Plugin::STATUS_DISCOVERED
                && ! in_array(strtolower($plugin->slug()), $protected, true),
            'has_config' => $plugin->configPath() !== null,
            'providers' => $plugin->providers(),
            'providers_count' => count($plugin->providers()),
            'pages' => $this->localizedPages($plugin, $preferred),
            'frontend' => $plugin->frontend(),
            'cover' => $plugin->coverRelativePath(),
            'cover_url' => $plugin->coverAbsolutePath() !== null
                ? '/dev/plugins/'.$plugin->slug().'/cover'
                : null,
            'installed_at' => $plugin->record()['installed_at'] ?? null,
            'enabled_at' => $plugin->record()['enabled_at'] ?? null,
        ];
    }

    public function coverAbsolutePath(string $slug): string
    {
        $plugin = $this->requirePlugin($slug);
        $path = $plugin->coverAbsolutePath();
        if ($path === null) {
            throw new \InvalidArgumentException("插件封面不存在：{$slug}");
        }

        return $path;
    }

    protected function relativeManifestPath(string $manifestPath): string
    {
        $root = rtrim(str_replace('\\', '/', dirname(base_path())), '/').'/';
        $normalized = str_replace('\\', '/', $manifestPath);

        if (stripos($normalized, $root) === 0) {
            return substr($normalized, strlen($root));
        }

        return $normalized;
    }

    /**
     * 侧栏类型：完整目录（文案由后端语言包提供）+ 扫描到的未知 type。
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array{value: string, label: string}>
     */
    protected function resolveTypeOptions(array $items): array
    {
        $result = PluginTypeCatalog::options();
        $known = array_fill_keys(PluginTypeCatalog::keys(), true);

        foreach ($items as $item) {
            $type = is_string($item['type'] ?? null) ? trim((string) $item['type']) : '';
            if ($type === '' || isset($known[strtolower($type)])) {
                continue;
            }

            $known[strtolower($type)] = true;
            $result[] = [
                'value' => $type,
                'label' => PluginTypeCatalog::label($type),
            ];
        }

        return $result;
    }
}
