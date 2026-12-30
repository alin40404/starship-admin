<?php

namespace Modules\System\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Starship\Core\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\System\App\Models\Category;
use Modules\System\App\Support\CategoryType;
use Modules\System\App\Support\SystemI18n;

class CategoryController extends Controller
{
    /**
     * 分类类型选择器：需登录，无按钮权限。
     */
    public function optionsTypes(): JsonResponse
    {
        return ApiResponse::success(CategoryType::options());
    }

    /**
     * 分类选择器树：需登录，无按钮权限；仅返回启用（normal）节点。
     */
    public function optionsTree(Request $request): JsonResponse
    {
        $query = Category::query()
            ->where('status', 'normal')
            ->orderByDesc('sort')
            ->orderByDesc('id');

        $type = $request->get('type');
        if (is_string($type) && $type !== '' && $type !== 'all') {
            $query->where('type', $type);
        }

        $rows = $query->get(['id', 'parent_id', 'type', 'name', 'slug', 'status', 'i18n']);
        $preferred = SystemI18n::preferredLocale($request) ?? app()->getLocale();

        return ApiResponse::success($this->buildOptionsTree($rows, 0, $preferred));
    }

    public function tree(Request $request): JsonResponse
    {
        $query = Category::query()->orderByDesc('sort')->orderByDesc('id');

        $type = $request->get('type');
        if (is_string($type) && $type !== '' && $type !== 'all') {
            $query->where('type', $type);
        }

        if ($request->filled('search')) {
            $search = (string) $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('slug', 'like', '%'.$search.'%')
                    ->orWhere('i18n', 'like', '%'.$search.'%');
            });
        }

        $rows = $query->get();
        $preferred = SystemI18n::preferredLocale($request) ?? app()->getLocale();

        return ApiResponse::success($this->buildTree($rows, 0, $preferred));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $preferred = SystemI18n::preferredLocale($request) ?? app()->getLocale();

        return ApiResponse::success($this->formatCategory(Category::query()->findOrFail($id), $preferred));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validatePayload($request);
        $category = Category::query()->create($data);
        $preferred = SystemI18n::preferredLocale($request) ?? app()->getLocale();

        return ApiResponse::success($this->formatCategory($category->fresh(), $preferred), __('system::messages.created'));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $category = Category::query()->findOrFail($id);
        $data = $this->validatePayload($request, true, $category);

        if (isset($data['parent_id']) && (int) $data['parent_id'] !== (int) $category->parent_id) {
            $parentId = (int) $data['parent_id'];
            if ($parentId === (int) $category->id) {
                return ApiResponse::error(__('system::messages.category_parent_self'), 422);
            }
            if ($parentId > 0 && in_array($parentId, $this->descendantIds($category->id), true)) {
                return ApiResponse::error(__('system::messages.category_parent_invalid'), 422);
            }
        }

        $category->update($data);
        $preferred = SystemI18n::preferredLocale($request) ?? app()->getLocale();

        return ApiResponse::success($this->formatCategory($category->fresh(), $preferred), __('system::messages.updated'));
    }

    public function updateStatus(Request $request, int $id): JsonResponse
    {
        $category = Category::query()->findOrFail($id);
        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(['normal', 'hidden'])],
        ]);

        $category->update($data);

        return ApiResponse::success($this->formatCategory($category->fresh()), __('system::messages.status_updated'));
    }

    public function updateSort(Request $request, int $id): JsonResponse
    {
        $category = Category::query()->findOrFail($id);
        $data = $request->validate([
            'sort' => ['required', 'integer', 'min:0'],
        ]);

        $category->update($data);

        return ApiResponse::success($this->formatCategory($category->fresh()), __('system::messages.sort_updated'));
    }

    public function destroy(int $id): JsonResponse
    {
        $category = Category::query()->whereKey($id)->firstOrFail();

        if (Category::query()->where('parent_id', $category->id)->exists()) {
            return ApiResponse::error(__('system::messages.category_has_children'), 422);
        }

        $category->delete();

        return ApiResponse::success(null, __('system::messages.deleted'));
    }

    public function batchDestroy(Request $request): JsonResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ])['ids'];

        $deletableIds = [];
        foreach ($ids as $id) {
            if (Category::query()->where('parent_id', $id)->exists()) {
                continue;
            }
            $deletableIds[] = (int) $id;
        }

        if ($deletableIds === []) {
            return ApiResponse::error(__('system::messages.category_batch_has_children'), 422);
        }

        $deleted = Category::query()->whereIn('id', $deletableIds)->delete();
        $skipped = count($ids) - count($deletableIds);

        return ApiResponse::success(
            ['deleted' => $deleted, 'skipped' => $skipped],
            $skipped > 0 ? __('system::messages.batch_deleted_partial_children', ['deleted' => $deleted, 'skipped' => $skipped]) : __('system::messages.batch_deleted'),
        );
    }

    public function batchUpdateStatus(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
            'status' => ['required', 'string', Rule::in(['normal', 'hidden'])],
        ]);

        $updated = Category::query()
            ->whereIn('id', $data['ids'])
            ->update(['status' => $data['status']]);

        return ApiResponse::success(['updated' => $updated], __('system::messages.category_batch_status_updated'));
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Category>  $rows
     * @return array<int, mixed>
     */
    private function buildOptionsTree($rows, int $parentId = 0, ?string $preferred = null): array
    {
        $branch = [];

        foreach ($rows as $item) {
            if ((int) $item->parent_id !== $parentId) {
                continue;
            }

            $i18n = $item->normalizedI18n();
            $displayName = $item->translateSubField('name', $preferred);

            $node = [
                'id' => $item->id,
                'parent_id' => (int) $item->parent_id,
                'type' => (string) $item->type,
                'name' => $displayName !== '' ? $displayName : (string) $item->name,
                'display_name' => $displayName,
                'i18n' => $i18n,
                'slug' => (string) $item->slug,
                'status' => (string) $item->status,
            ];
            $children = $this->buildOptionsTree($rows, (int) $item->id, $preferred);
            if ($children !== []) {
                $node['children'] = $children;
            }

            $branch[] = $node;
        }

        return $branch;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Category>  $rows
     * @return array<int, mixed>
     */
    private function buildTree($rows, int $parentId = 0, ?string $preferred = null): array
    {
        $branch = [];

        foreach ($rows as $item) {
            if ((int) $item->parent_id !== $parentId) {
                continue;
            }

            $formatted = $this->formatCategory($item, $preferred);
            $children = $this->buildTree($rows, (int) $item->id, $preferred);
            if ($children !== []) {
                $formatted['children'] = $children;
            }

            $branch[] = $formatted;
        }

        return $branch;
    }

    /**
     * @return array<int, int>
     */
    private function descendantIds(int $id): array
    {
        $ids = [];
        $stack = [$id];

        while ($stack !== []) {
            $current = array_pop($stack);
            $children = Category::query()->where('parent_id', $current)->pluck('id')->all();
            foreach ($children as $childId) {
                $ids[] = (int) $childId;
                $stack[] = (int) $childId;
            }
        }

        return $ids;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCategory(Category $category, ?string $preferred = null): array
    {
        $preferred = $preferred ?? SystemI18n::preferredLocale(request()) ?? app()->getLocale();
        $typeLabels = CategoryType::labelMap($preferred);
        $i18n = $category->normalizedI18n();

        return [
            'id' => $category->id,
            'parent_id' => (int) $category->parent_id,
            'type' => (string) $category->type,
            'type_label' => $typeLabels[$category->type] ?? $category->type,
            'name' => (string) $category->name,
            'display_name' => $category->translateSubField('name', $preferred),
            'slug' => (string) $category->slug,
            'image' => $category->image,
            'keywords' => $category->keywords,
            'display_keywords' => $category->translateSubField('keywords', $preferred),
            'description' => $category->description,
            'display_description' => $category->translateSubField('description', $preferred),
            'i18n' => $i18n,
            'sort' => (int) $category->sort,
            'status' => (string) $category->status,
            'created_at' => $category->created_at,
            'updated_at' => $category->updated_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, bool $partial = false, ?Category $existing = null): array
    {
        $rules = [
            'parent_id' => ['sometimes', 'integer', 'min:0'],
            'type' => ['sometimes', 'string', 'max:30'],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'slug' => ['sometimes', 'string', 'max:50'],
            'image' => ['nullable', 'string', 'max:255'],
            'keywords' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'i18n' => ['sometimes', 'nullable', 'array'],
            'i18n.name' => ['sometimes', 'nullable', 'array'],
            'i18n.keywords' => ['sometimes', 'nullable', 'array'],
            'i18n.description' => ['sometimes', 'nullable', 'array'],
            'sort' => ['sometimes', 'integer', 'min:0'],
            'status' => ['sometimes', 'string', Rule::in(['normal', 'hidden'])],
        ];

        if (! $partial) {
            $rules['type'] = ['required', 'string', 'max:30'];
            $rules['slug'] = ['required', 'string', 'max:50'];
        }

        $data = $request->validate($rules);

        if (array_key_exists('type', $data) && ! CategoryType::isValid($data['type'])) {
            abort(422, '无效的栏目类型，请先在字典管理维护 category_type');
        }

        $defaultCode = SystemI18n::defaultCode(false);
        $hasInputI18n = array_key_exists('i18n', $data) && is_array($data['i18n']);
        $inputI18n = $hasInputI18n ? $data['i18n'] : [];

        $mergedI18n = $existing !== null
            ? $existing->normalizedI18n()
            : ['name' => [], 'keywords' => [], 'description' => []];
        $i18nDirty = false;

        // name: 优先校验 i18n.name（启用语言必填），兼容仅传平铺 name 的旧请求
        if ($hasInputI18n && array_key_exists('name', $inputI18n)) {
            $cleanName = SystemI18n::normalizeAndValidate(
                is_array($inputI18n['name']) ? $inputI18n['name'] : [],
                'i18n.name',
                100,
                true,
            );
            $mergedI18n['name'] = $cleanName;
            $data['name'] = SystemI18n::resolve($cleanName, $defaultCode);
            $i18nDirty = true;
        } elseif (array_key_exists('name', $data)) {
            $flatName = trim((string) ($data['name'] ?? ''));
            if ($flatName === '') {
                throw ValidationException::withMessages([
                    'name' => [__('system::messages.i18n_at_least_one')],
                ]);
            }
            $data['name'] = $flatName;
            $mergedI18n['name'][$defaultCode] = $flatName;
            $i18nDirty = true;
        } elseif (! $partial) {
            throw ValidationException::withMessages([
                'i18n.name' => [__('system::messages.i18n_at_least_one')],
            ]);
        }

        // keywords / description: 选填多语言字段
        foreach (['keywords', 'description'] as $subKey) {
            if ($hasInputI18n && array_key_exists($subKey, $inputI18n)) {
                $clean = SystemI18n::normalizeAndValidate(
                    is_array($inputI18n[$subKey]) ? $inputI18n[$subKey] : [],
                    "i18n.{$subKey}",
                    255,
                    false,
                );
                $mergedI18n[$subKey] = $clean;
                $data[$subKey] = SystemI18n::resolve($clean, $defaultCode);
                $i18nDirty = true;
            } elseif (array_key_exists($subKey, $data)) {
                $flat = trim((string) ($data[$subKey] ?? ''));
                $data[$subKey] = $flat;
                if ($flat !== '') {
                    $mergedI18n[$subKey][$defaultCode] = $flat;
                } else {
                    unset($mergedI18n[$subKey][$defaultCode]);
                }
                $i18nDirty = true;
            }
        }

        if ($i18nDirty) {
            $data['i18n'] = $mergedI18n;
        } else {
            unset($data['i18n']);
        }

        if (! $partial && ! array_key_exists('parent_id', $data)) {
            $data['parent_id'] = 0;
        }

        return $data;
    }
}
