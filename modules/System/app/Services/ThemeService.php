<?php

namespace Modules\System\App\Services;

use Modules\System\App\Support\SystemI18n;
use Starship\Core\Theme\Theme;
use Starship\Core\Theme\ThemeLifecycle;
use Starship\Core\Theme\ThemeManager;

class ThemeService
{
    public function __construct(
        protected ThemeManager $themeManager,
        protected ThemeLifecycle $themeLifecycle,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        return $this->themeManager->allFromFilesystem()
            ->map(fn (Theme $theme) => $this->formatTheme($theme))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function show(string $slug): array
    {
        $theme = $this->requireTheme($slug);

        return array_merge($this->formatTheme($theme), [
            'manifest' => $theme->manifest(),
            'manifest_path' => $this->relativeManifestPath($theme->manifestPath()),
            'entry' => $theme->entry(),
            'layout' => $theme->layoutEntry(),
        ]);
    }

    /**
     * @return array{discovered: int, created: int, updated: int}
     */
    public function discover(): array
    {
        return $this->themeLifecycle->discover();
    }

    /**
     * @return array<string, mixed>
     */
    public function install(string $slug): array
    {
        return $this->formatTheme($this->themeLifecycle->install($slug));
    }

    /**
     * @return array<string, mixed>
     */
    public function enable(string $slug): array
    {
        return $this->formatTheme($this->themeLifecycle->enable($slug));
    }

    /**
     * @return array<string, mixed>
     */
    public function disable(string $slug): array
    {
        return $this->formatTheme($this->themeLifecycle->disable($slug));
    }

    /**
     * @return array<string, mixed>
     */
    public function uninstall(string $slug): array
    {
        return $this->formatTheme($this->themeLifecycle->uninstall($slug));
    }

    public function delete(string $slug): void
    {
        $this->themeLifecycle->delete($slug);
    }

    /**
     * @return array<string, mixed>
     */
    public function switch(string $slug, ?string $type = null): array
    {
        return $this->formatTheme($this->themeLifecycle->switch($slug, $type));
    }

    protected function requireTheme(string $slug): Theme
    {
        $theme = $this->themeManager->findBySlug($slug);
        if ($theme === null) {
            throw new \InvalidArgumentException("主题不存在：{$slug}");
        }

        return $theme;
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatTheme(Theme $theme): array
    {
        $slug = $theme->slug();
        $manifest = $theme->manifest();
        $preferred = SystemI18n::preferredLocale(request()) ?? app()->getLocale();
        $type = $theme->type();
        $typeKey = 'system::messages.theme_types.'.$type;
        $translatedType = __($typeKey);
        $typeLabel = $translatedType !== $typeKey ? (string) $translatedType : $type;

        $status = $theme->status();
        $statusKey = 'system::messages.theme_status.'.$status;
        $translatedStatus = __($statusKey);
        $statusLabel = $translatedStatus !== $statusKey ? (string) $translatedStatus : $theme->statusLabel();
        if ($theme->isActive() && $translatedStatus !== $statusKey) {
            $statusLabel .= (string) __('system::messages.theme_status.active_suffix');
        }

        $titleMap = SystemI18n::extractManifestFieldMap($manifest, 'title', $theme->title());
        $descriptionFallback = $theme->description() ?? '';
        $descriptionMap = SystemI18n::extractManifestFieldMap($manifest, 'description', $descriptionFallback);
        $description = SystemI18n::resolveManifestField($manifest, 'description', $descriptionFallback, $preferred);

        $protected = array_map(
            static fn ($s) => strtolower((string) $s),
            is_array(config('starship.protected_themes'))
                ? config('starship.protected_themes')
                : [],
        );

        return [
            'name' => $theme->name(),
            'slug' => $slug,
            'title' => SystemI18n::resolveManifestField($manifest, 'title', $theme->title(), $preferred),
            'type' => $type,
            'type_label' => $typeLabel,
            'version' => $theme->version(),
            'description' => $description !== '' ? $description : null,
            'i18n' => [
                'title' => $titleMap,
                'description' => $descriptionMap,
            ],
            'author' => $theme->author(),
            'directory' => $theme->directoryName(),
            'status' => $status,
            'status_label' => $statusLabel,
            'enabled' => $theme->isEnabled(),
            'installed' => $theme->isInstalled(),
            'is_active' => $theme->isActive(),
            'deletable' => $theme->status() === Theme::STATUS_DISCOVERED
                && ! $theme->isActive()
                && ! in_array(strtolower($slug), $protected, true),
            'layout' => $theme->layoutEntry(),
            'cover' => $theme->coverRelativePath(),
            'cover_url' => $theme->coverAbsolutePath() !== null
                ? '/dev/themes/'.$theme->slug().'/cover'
                : null,
            'installed_at' => $theme->record()['installed_at'] ?? null,
            'enabled_at' => $theme->record()['enabled_at'] ?? null,
        ];
    }

    public function coverAbsolutePath(string $slug): string
    {
        $theme = $this->requireTheme($slug);
        $path = $theme->coverAbsolutePath();
        if ($path === null) {
            throw new \InvalidArgumentException("主题封面不存在：{$slug}");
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
}
