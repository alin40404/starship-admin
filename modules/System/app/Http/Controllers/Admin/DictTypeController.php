<?php

namespace Modules\System\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\System\App\Models\DictType;
use Modules\System\App\Support\AdminRuntimeConfig;
use Modules\System\App\Support\DictStore;
use Modules\System\App\Support\SystemI18n;
use Starship\Core\Support\ApiResponse;

class DictTypeController extends Controller
{
    /**
     * 按字典类型 code 返回启用中的下拉选项（value / label / i18n / sort）。
     * 新增字典类型时无需再单独加接口，前端调用 fetchDictOptions(code) 即可。
     */
    public function options(string $code, Request $request): JsonResponse
    {
        $preferred = SystemI18n::preferredLocale($request) ?? app()->getLocale();

        return ApiResponse::success(DictStore::options($code, $preferred));
    }

    public function index(Request $request): JsonResponse
    {
        $query = DictType::query()->withCount('items');

        if ($request->filled('keyword')) {
            $keyword = (string) $request->get('keyword');
            $query->where(function ($q) use ($keyword): void {
                $q->where('name', 'like', '%'.$keyword.'%')
                    ->orWhere('code', 'like', '%'.$keyword.'%')
                    ->orWhere('i18n', 'like', '%'.$keyword.'%');
            });
        }
        if ($request->filled('name')) {
            $name = (string) $request->get('name');
            $query->where(function ($q) use ($name): void {
                $q->where('name', 'like', '%'.$name.'%')
                    ->orWhere('i18n', 'like', '%'.$name.'%');
            });
        }
        if ($request->filled('code')) {
            $query->where('code', 'like', '%'.$request->get('code').'%');
        }
        if ($request->filled('status')) {
            $query->where('status', (int) $request->get('status'));
        }

        $sortField = $request->get('sort_field');
        $sortOrder = strtolower((string) $request->get('sort_order', 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSorts = [
            'id' => 'id',
            'name' => 'name',
            'code' => 'code',
            'status' => 'status',
            'updated_at' => 'updated_at',
        ];

        if (is_string($sortField) && isset($allowedSorts[$sortField])) {
            $query->orderBy($allowedSorts[$sortField], $sortOrder)->orderBy('id');
        } else {
            $query->orderByDesc('id');
        }

        return ApiResponse::success($query->paginate(AdminRuntimeConfig::perPage($request->get('per_page'))));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'i18n' => ['sometimes', 'nullable', 'array'],
            'code' => ['required', 'string', 'max:100', Rule::unique(DictType::class, 'code')],
            'status' => ['sometimes', 'integer', 'in:0,1'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        $data = $this->normalizeNameAndI18n($data, false);

        $type = DictType::query()->create($data);

        DictStore::forget($type->code);

        return ApiResponse::success($type->fresh(), __('system::messages.created'));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $type = DictType::query()->findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'i18n' => ['sometimes', 'nullable', 'array'],
            'code' => ['sometimes', 'string', 'max:100', Rule::unique(DictType::class, 'code')->ignore($type->id)],
            'status' => ['sometimes', 'integer', 'in:0,1'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        $data = $this->normalizeNameAndI18n($data, true, $type);

        $previousCode = $type->code;
        $type->update($data);
        DictStore::forget($previousCode);
        DictStore::forget($type->fresh()->code);

        return ApiResponse::success($type->fresh(), __('system::messages.updated'));
    }

    public function destroy(int $id): JsonResponse
    {
        $type = DictType::query()->whereKey($id)->firstOrFail();
        DictStore::forget($type->code);
        $type->delete();

        return ApiResponse::success(null, __('system::messages.deleted'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeNameAndI18n(array $data, bool $partial, ?DictType $existing = null): array
    {
        $defaultCode = SystemI18n::defaultCode(false);
        $hasI18n = array_key_exists('i18n', $data);
        $hasName = array_key_exists('name', $data);

        if ($hasI18n) {
            $clean = SystemI18n::normalizeAndValidate(
                is_array($data['i18n']) ? $data['i18n'] : [],
                'i18n',
                100,
                false,
            );
            $flatName = $hasName ? trim((string) ($data['name'] ?? '')) : '';
            if ($clean === [] && $flatName !== '') {
                $clean[$defaultCode] = $flatName;
            }
            if ($clean === []) {
                throw ValidationException::withMessages([
                    'i18n' => [__('system::messages.i18n_at_least_one')],
                ]);
            }
            $data['i18n'] = $clean;
            $data['name'] = SystemI18n::resolve($clean, $defaultCode);
        } elseif ($hasName) {
            $flatName = trim((string) ($data['name'] ?? ''));
            if ($flatName === '') {
                throw ValidationException::withMessages([
                    'name' => [__('system::messages.i18n_at_least_one')],
                ]);
            }
            $data['name'] = $flatName;
            $existingMap = is_array($existing?->i18n) ? $existing->i18n : [];
            $existingMap[$defaultCode] = $flatName;
            $data['i18n'] = $existingMap;
        } elseif (! $partial) {
            throw ValidationException::withMessages([
                'i18n' => [__('system::messages.i18n_at_least_one')],
            ]);
        }

        return $data;
    }
}
