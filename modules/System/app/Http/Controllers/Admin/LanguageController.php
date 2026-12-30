<?php

namespace Modules\System\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\System\App\Models\Language;
use Modules\System\App\Support\AdminRuntimeConfig;
use Modules\System\App\Support\SystemI18n;
use Starship\Core\Support\ApiResponse;

class LanguageController extends Controller
{
    /**
     * 对外公开（/api/system/languages）：仅返回 enabled=1 且 portal_enabled=1 的前台可见语言。
     */
    public function portal(): JsonResponse
    {
        $items = SystemI18n::portalLanguages()
            ->map(static fn (array $lang): array => [
                'code' => (string) ($lang['code'] ?? ''),
                'laravel_locale' => (string) ($lang['laravel_locale'] ?? ''),
                'native_name' => (string) ($lang['native_name'] ?? ''),
                'direction' => (string) ($lang['direction'] ?? 'ltr'),
                'fallback_code' => $lang['fallback_code'] ?? null,
                'is_default' => (int) ($lang['is_default'] ?? 0),
                'sort' => (int) ($lang['sort'] ?? 0),
            ])
            ->values();

        return ApiResponse::success($items);
    }

    /**
     * 免登录公开（/admin-api/system/languages/active）：返回 enabled=1 的语言列表，
     * 供登录页语言切换器、后台交集计算与 <I18nInput /> 动态录入表单使用。
     */
    public function active(): JsonResponse
    {
        return ApiResponse::success(SystemI18n::activeLanguages()->values());
    }

    /**
     * 需登录无按钮权限（/admin-api/system/language-options）：供表单下拉选择器使用。
     * 支持 ?include_disabled=1 返回全量已配置语言（如回退语言选择）。
     */
    public function options(Request $request): JsonResponse
    {
        $includeDisabled = $request->boolean('include_disabled');

        $source = $includeDisabled
            ? Language::query()
                ->orderByDesc('is_default')
                ->orderBy('sort')
                ->orderBy('id')
                ->get()
                ->map(static fn (Language $lang): array => [
                    'code' => (string) $lang->code,
                    'name' => (string) $lang->name,
                    'native_name' => (string) $lang->native_name,
                    'direction' => (string) $lang->direction,
                    'is_default' => (int) $lang->is_default,
                    'is_required' => (int) $lang->is_required,
                    'enabled' => (int) $lang->enabled,
                    'portal_enabled' => (int) $lang->portal_enabled,
                ])
            : SystemI18n::activeLanguages();

        $options = $source
            ->map(static fn (array $lang): array => [
                'value' => (string) ($lang['code'] ?? ''),
                'label' => (string) (($lang['native_name'] ?? '') ?: ($lang['name'] ?? $lang['code'] ?? '')),
                'name' => (string) ($lang['name'] ?? ''),
                'native_name' => (string) ($lang['native_name'] ?? ''),
                'direction' => (string) ($lang['direction'] ?? 'ltr'),
                'is_default' => (int) ($lang['is_default'] ?? 0),
                'is_required' => (int) ($lang['is_required'] ?? 0),
                'enabled' => (int) ($lang['enabled'] ?? 1),
                'portal_enabled' => (int) ($lang['portal_enabled'] ?? 0),
            ])
            ->values();

        return ApiResponse::success($options);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Language::query();

        if ($request->filled('keyword')) {
            $keyword = trim((string) $request->get('keyword'));
            $query->where(function ($q) use ($keyword): void {
                $q->where('code', 'like', '%'.$keyword.'%')
                    ->orWhere('laravel_locale', 'like', '%'.$keyword.'%')
                    ->orWhere('name', 'like', '%'.$keyword.'%')
                    ->orWhere('native_name', 'like', '%'.$keyword.'%');
            });
        }
        if ($request->filled('enabled')) {
            $query->where('enabled', (int) $request->get('enabled'));
        }
        if ($request->filled('portal_enabled')) {
            $query->where('portal_enabled', (int) $request->get('portal_enabled'));
        }
        if ($request->filled('direction')) {
            $query->where('direction', (string) $request->get('direction'));
        }

        $sortField = $request->get('sort_field');
        $sortOrder = strtolower((string) $request->get('sort_order', 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSorts = [
            'id' => 'id',
            'code' => 'code',
            'sort' => 'sort',
            'is_default' => 'is_default',
            'is_required' => 'is_required',
            'enabled' => 'enabled',
            'portal_enabled' => 'portal_enabled',
            'created_at' => 'created_at',
        ];

        if (is_string($sortField) && isset($allowedSorts[$sortField])) {
            $query->orderBy($allowedSorts[$sortField], $sortOrder)->orderBy('id');
        } else {
            $query->orderByDesc('is_default')->orderBy('sort')->orderBy('id');
        }

        return ApiResponse::success($query->paginate(AdminRuntimeConfig::perPage($request->get('per_page'))));
    }

    public function show(int $id): JsonResponse
    {
        return ApiResponse::success(Language::query()->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:16', 'regex:/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})*$/', Rule::unique(Language::class, 'code')],
            'laravel_locale' => ['nullable', 'string', 'max:16', 'regex:/^[a-zA-Z]{2,3}(_[a-zA-Z0-9]{2,8})*$/'],
            'name' => ['required', 'string', 'max:64'],
            'native_name' => ['required', 'string', 'max:64'],
            'direction' => ['sometimes', 'string', Rule::in(['ltr', 'rtl'])],
            'fallback_code' => ['nullable', 'string', 'max:16'],
            'is_default' => ['sometimes', 'integer', 'in:0,1'],
            'is_required' => ['sometimes', 'integer', 'in:0,1'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'enabled' => ['sometimes', 'integer', 'in:0,1'],
            'portal_enabled' => ['sometimes', 'integer', 'in:0,1'],
        ]);

        $code = trim($data['code']);
        $laravelLocale = trim((string) ($data['laravel_locale'] ?? ''));
        if ($laravelLocale === '') {
            $laravelLocale = SystemI18n::deriveLaravelLocale($code);
        }

        $isDefault = (int) ($data['is_default'] ?? 0);
        $enabled = $isDefault === 1 ? 1 : (int) ($data['enabled'] ?? 1);
        $portalEnabled = $isDefault === 1 ? 1 : (int) ($data['portal_enabled'] ?? 0);

        if ($portalEnabled === 1 && $enabled === 0) {
            return ApiResponse::error(__('system::messages.language_portal_requires_enabled'), 422);
        }

        $fallbackCode = isset($data['fallback_code']) && trim((string) $data['fallback_code']) !== ''
            ? trim((string) $data['fallback_code'])
            : null;
        if ($fallbackCode === $code) {
            $fallbackCode = null;
        }

        $actor = $request->user();

        $row = DB::transaction(static function () use (
            $data,
            $code,
            $laravelLocale,
            $fallbackCode,
            $actor,
            $isDefault,
            $enabled,
            $portalEnabled
        ): Language {
            if ($isDefault === 1) {
                Language::query()->where('is_default', 1)->update(['is_default' => 0]);
            }

            return Language::query()->create([
                'code' => $code,
                'laravel_locale' => $laravelLocale,
                'name' => trim($data['name']),
                'native_name' => trim($data['native_name']),
                'direction' => $data['direction'] ?? 'ltr',
                'fallback_code' => $fallbackCode,
                'is_default' => $isDefault,
                'is_required' => $isDefault === 1 ? 1 : (int) ($data['is_required'] ?? 0),
                'sort' => (int) ($data['sort'] ?? 0),
                'enabled' => $enabled,
                'portal_enabled' => $portalEnabled,
                'created_by' => (string) ($actor?->username ?? $actor?->id ?? 'admin'),
                'lock_version' => 0,
            ]);
        });

        SystemI18n::clearCache();

        return ApiResponse::success($row, __('system::messages.created'));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $row = Language::query()->findOrFail($id);
        $data = $request->validate([
            'code' => ['sometimes', 'string', 'max:16', 'regex:/^[a-zA-Z]{2,3}(-[a-zA-Z0-9]{2,8})*$/', Rule::unique(Language::class, 'code')->ignore($row->id)],
            'laravel_locale' => ['nullable', 'string', 'max:16', 'regex:/^[a-zA-Z]{2,3}(_[a-zA-Z0-9]{2,8})*$/'],
            'name' => ['sometimes', 'string', 'max:64'],
            'native_name' => ['sometimes', 'string', 'max:64'],
            'direction' => ['sometimes', 'string', Rule::in(['ltr', 'rtl'])],
            'fallback_code' => ['nullable', 'string', 'max:16'],
            'is_default' => ['sometimes', 'integer', 'in:0,1'],
            'is_required' => ['sometimes', 'integer', 'in:0,1'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'enabled' => ['sometimes', 'integer', 'in:0,1'],
            'portal_enabled' => ['sometimes', 'integer', 'in:0,1'],
            'lock_version' => ['required', 'integer', 'min:0'],
        ]);

        if ((int) $data['lock_version'] !== (int) $row->lock_version) {
            return ApiResponse::error(__('system::messages.language_version_conflict'), 409);
        }

        $targetDefault = array_key_exists('is_default', $data) ? (int) $data['is_default'] : (int) $row->is_default;
        $targetEnabled = array_key_exists('enabled', $data) ? (int) $data['enabled'] : (int) $row->enabled;
        $targetPortalEnabled = array_key_exists('portal_enabled', $data) ? (int) $data['portal_enabled'] : (int) $row->portal_enabled;

        // 禁止直接取消唯一默认语言
        if ((int) $row->is_default === 1 && $targetDefault === 0) {
            return ApiResponse::error(__('system::messages.language_default_cannot_unset'), 422);
        }

        if ($targetDefault === 1 && $targetEnabled === 0) {
            return ApiResponse::error(__('system::messages.language_default_cannot_disable'), 422);
        }

        if ($targetDefault === 1 && $targetPortalEnabled === 0) {
            return ApiResponse::error(__('system::messages.language_default_cannot_hide_portal'), 422);
        }

        // 若全局停用则自动同步关闭前台可见；显式开启前台可见但全局停用则拦截
        if (array_key_exists('portal_enabled', $data) && $targetPortalEnabled === 1 && $targetEnabled === 0) {
            return ApiResponse::error(__('system::messages.language_portal_requires_enabled'), 422);
        }
        if ($targetEnabled === 0) {
            $targetPortalEnabled = 0;
        }

        $nextCode = array_key_exists('code', $data) ? trim((string) $data['code']) : (string) $row->code;

        $update = [
            'lock_version' => (int) $row->lock_version + 1,
            'enabled' => $targetEnabled,
            'portal_enabled' => $targetPortalEnabled,
        ];

        if (array_key_exists('code', $data)) {
            $update['code'] = $nextCode;
        }
        if (array_key_exists('laravel_locale', $data)) {
            $val = trim((string) ($data['laravel_locale'] ?? ''));
            $update['laravel_locale'] = $val !== '' ? $val : SystemI18n::deriveLaravelLocale($nextCode);
        }
        foreach (['name', 'native_name', 'direction'] as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = trim((string) $data[$field]);
            }
        }
        if (array_key_exists('fallback_code', $data)) {
            $fb = trim((string) ($data['fallback_code'] ?? ''));
            $update['fallback_code'] = ($fb !== '' && $fb !== $nextCode) ? $fb : null;
        }
        if (array_key_exists('sort', $data)) {
            $update['sort'] = (int) $data['sort'];
        }
        if (array_key_exists('is_default', $data)) {
            $update['is_default'] = $targetDefault;
        }
        if ($targetDefault === 1) {
            $update['is_required'] = 1;
            $update['enabled'] = 1;
            $update['portal_enabled'] = 1;
        } elseif (array_key_exists('is_required', $data)) {
            $update['is_required'] = (int) $data['is_required'];
        }

        $updated = DB::transaction(static function () use ($row, $update, $targetDefault): Language {
            if ($targetDefault === 1 && (int) $row->is_default !== 1) {
                Language::query()->where('id', '!=', $row->id)->where('is_default', 1)->update(['is_default' => 0]);
            }

            $row->update($update);

            return $row->fresh();
        });

        SystemI18n::clearCache();

        return ApiResponse::success($updated, __('system::messages.updated'));
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $row = Language::query()->findOrFail($id);
        $data = $request->validate([
            'enabled' => ['required', 'integer', 'in:0,1'],
        ]);

        $enabled = (int) $data['enabled'];
        if ((int) $row->is_default === 1 && $enabled === 0) {
            return ApiResponse::error(__('system::messages.language_default_cannot_disable'), 422);
        }

        $update = [
            'enabled' => $enabled,
            'lock_version' => (int) $row->lock_version + 1,
        ];
        // 全局停用时同步关闭前台可见
        if ($enabled === 0) {
            $update['portal_enabled'] = 0;
        }

        $row->update($update);
        SystemI18n::clearCache();

        return ApiResponse::success($row->fresh(), __('system::messages.status_updated'));
    }

    public function updatePortalStatus(Request $request, int $id): JsonResponse
    {
        $row = Language::query()->findOrFail($id);
        $data = $request->validate([
            'portal_enabled' => ['required', 'integer', 'in:0,1'],
        ]);

        $portalEnabled = (int) $data['portal_enabled'];
        if ((int) $row->is_default === 1 && $portalEnabled === 0) {
            return ApiResponse::error(__('system::messages.language_default_cannot_hide_portal'), 422);
        }

        if ($portalEnabled === 1 && (int) $row->enabled === 0) {
            return ApiResponse::error(__('system::messages.language_portal_requires_enabled'), 422);
        }

        $row->update([
            'portal_enabled' => $portalEnabled,
            'lock_version' => (int) $row->lock_version + 1,
        ]);
        SystemI18n::clearCache();

        return ApiResponse::success($row->fresh(), __('system::messages.status_updated'));
    }

    public function batchUpdateStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'enabled' => ['required', 'integer', 'in:0,1'],
        ]);

        $enabled = (int) $data['enabled'];
        $ids = array_values(array_unique(array_map('intval', $data['ids'])));

        if ($enabled === 0) {
            $hasDefault = Language::query()->whereIn('id', $ids)->where('is_default', 1)->exists();
            if ($hasDefault) {
                return ApiResponse::error(__('system::messages.language_default_cannot_disable'), 422);
            }
        }

        $update = [
            'enabled' => $enabled,
            'lock_version' => DB::raw('lock_version + 1'),
        ];
        if ($enabled === 0) {
            $update['portal_enabled'] = 0;
        }

        Language::query()->whereIn('id', $ids)->update($update);
        SystemI18n::clearCache();

        return ApiResponse::success(null, __('system::messages.batch_status_updated'));
    }

    public function updateSort(Request $request, int $id): JsonResponse
    {
        $row = Language::query()->findOrFail($id);
        $data = $request->validate([
            'sort' => ['required', 'integer', 'min:0'],
        ]);

        $row->update([
            'sort' => (int) $data['sort'],
            'lock_version' => (int) $row->lock_version + 1,
        ]);
        SystemI18n::clearCache();

        return ApiResponse::success($row->fresh(), __('system::messages.sort_updated'));
    }

    public function destroy(int $id): JsonResponse
    {
        $row = Language::query()->findOrFail($id);
        if ((int) $row->is_default === 1) {
            return ApiResponse::error(__('system::messages.language_default_cannot_delete'), 422);
        }

        DB::transaction(static function () use ($row): void {
            Language::query()
                ->where('fallback_code', $row->code)
                ->update(['fallback_code' => null]);
            $row->delete();
        });

        SystemI18n::clearCache();

        return ApiResponse::success(null, __('system::messages.deleted'));
    }

    public function batchDestroy(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $rows = Language::query()->whereIn('id', $ids)->get();

        if ($rows->contains(static fn (Language $row): bool => (int) $row->is_default === 1)) {
            return ApiResponse::error(__('system::messages.language_default_cannot_delete'), 422);
        }

        $codes = $rows->pluck('code')->filter()->values()->all();

        DB::transaction(static function () use ($ids, $codes): void {
            if ($codes !== []) {
                Language::query()
                    ->whereIn('fallback_code', $codes)
                    ->update(['fallback_code' => null]);
            }
            Language::query()->whereIn('id', $ids)->delete();
        });

        SystemI18n::clearCache();

        return ApiResponse::success(null, __('system::messages.batch_deleted'));
    }

    public function batchUpdateFallback(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'fallback_code' => ['nullable', 'string', 'max:16'],
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $rawFallback = isset($data['fallback_code']) ? trim((string) $data['fallback_code']) : '';
        $fallbackCode = $rawFallback !== '' ? $rawFallback : null;

        if ($fallbackCode !== null) {
            if (! Language::query()->where('code', $fallbackCode)->exists()) {
                return ApiResponse::error(__('system::messages.language_fallback_not_found'), 422);
            }

            $targetQuery = Language::query()
                ->whereIn('id', $ids)
                ->where('code', '!=', $fallbackCode);

            if (! (clone $targetQuery)->exists() && Language::query()->whereIn('id', $ids)->exists()) {
                return ApiResponse::error(__('system::messages.language_fallback_cannot_self'), 422);
            }

            $updated = $targetQuery->update([
                'fallback_code' => $fallbackCode,
                'lock_version' => DB::raw('lock_version + 1'),
            ]);
        } else {
            $updated = Language::query()
                ->whereIn('id', $ids)
                ->update([
                    'fallback_code' => null,
                    'lock_version' => DB::raw('lock_version + 1'),
                ]);
        }

        SystemI18n::clearCache();

        return ApiResponse::success(['updated' => $updated], __('system::messages.batch_fallback_updated'));
    }
}
