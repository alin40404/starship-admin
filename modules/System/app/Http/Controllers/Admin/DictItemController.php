<?php

namespace Modules\System\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\System\App\Models\DictItem;
use Modules\System\App\Models\DictType;
use Modules\System\App\Support\AdminRuntimeConfig;
use Modules\System\App\Support\DictStore;
use Modules\System\App\Support\SystemI18n;
use Starship\Core\Support\ApiResponse;

class DictItemController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'dict_type_id' => ['required', 'integer', Rule::exists(DictType::class, 'id')],
        ]);

        $query = DictItem::query()
            ->where('dict_type_id', (int) $request->get('dict_type_id'))
            ->orderBy('sort')
            ->orderBy('id');

        return ApiResponse::success($query->paginate(AdminRuntimeConfig::perPage($request->get('per_page'))));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'dict_type_id' => ['required', 'integer', Rule::exists(DictType::class, 'id')],
            'label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'i18n' => ['sometimes', 'nullable', 'array'],
            'value' => ['required', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:50'],
            'sort' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        if (array_key_exists('icon', $data)) {
            $icon = trim((string) ($data['icon'] ?? ''));
            $data['icon'] = $icon !== '' ? $icon : null;
        }
        if (array_key_exists('color', $data)) {
            $color = trim((string) ($data['color'] ?? ''));
            $data['color'] = $color !== '' ? $color : null;
        }

        $data = $this->normalizeLabelAndI18n($data, false);

        $item = DictItem::query()->create($data);

        DictStore::forgetByTypeId((int) $data['dict_type_id']);

        return ApiResponse::success($item->fresh(), __('system::messages.created'));
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = DictItem::query()->findOrFail($id);
        $data = $request->validate([
            'dict_type_id' => ['sometimes', 'integer', Rule::exists(DictType::class, 'id')],
            'label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'i18n' => ['sometimes', 'nullable', 'array'],
            'value' => ['sometimes', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'max:50'],
            'sort' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'integer', 'in:0,1'],
            'remark' => ['nullable', 'string', 'max:255'],
        ]);

        if (array_key_exists('icon', $data)) {
            $icon = trim((string) ($data['icon'] ?? ''));
            $data['icon'] = $icon !== '' ? $icon : null;
        }
        if (array_key_exists('color', $data)) {
            $color = trim((string) ($data['color'] ?? ''));
            $data['color'] = $color !== '' ? $color : null;
        }

        $data = $this->normalizeLabelAndI18n($data, true, $item);

        $previousTypeId = (int) $item->dict_type_id;
        $item->update($data);
        DictStore::forgetByTypeId($previousTypeId);
        DictStore::forgetByTypeId((int) $item->fresh()->dict_type_id);

        return ApiResponse::success($item->fresh(), __('system::messages.updated'));
    }

    public function destroy(int $id): JsonResponse
    {
        $item = DictItem::query()->whereKey($id)->firstOrFail();
        DictStore::forgetByTypeId((int) $item->dict_type_id);
        $item->delete();

        return ApiResponse::success(null, __('system::messages.deleted'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeLabelAndI18n(array $data, bool $partial, ?DictItem $existing = null): array
    {
        $defaultCode = SystemI18n::defaultCode(false);
        $hasI18n = array_key_exists('i18n', $data);
        $hasLabel = array_key_exists('label', $data);

        if ($hasI18n) {
            $clean = SystemI18n::normalizeAndValidate(
                is_array($data['i18n']) ? $data['i18n'] : [],
                'i18n',
                100,
                true,
            );
            $flatLabel = $hasLabel ? trim((string) ($data['label'] ?? '')) : '';
            if ($clean === [] && $flatLabel !== '') {
                $clean[$defaultCode] = $flatLabel;
            }
            if ($clean === []) {
                throw ValidationException::withMessages([
                    'i18n' => [__('system::messages.i18n_at_least_one')],
                ]);
            }
            $data['i18n'] = $clean;
            $data['label'] = SystemI18n::resolve($clean, $defaultCode);
        } elseif ($hasLabel) {
            $flatLabel = trim((string) ($data['label'] ?? ''));
            if ($flatLabel === '') {
                throw ValidationException::withMessages([
                    'label' => [__('system::messages.i18n_at_least_one')],
                ]);
            }
            $data['label'] = $flatLabel;
            $existingMap = is_array($existing?->i18n) ? $existing->i18n : [];
            $existingMap[$defaultCode] = $flatLabel;
            $data['i18n'] = $existingMap;
        } elseif (! $partial) {
            throw ValidationException::withMessages([
                'i18n' => [__('system::messages.i18n_at_least_one')],
            ]);
        }

        return $data;
    }
}
