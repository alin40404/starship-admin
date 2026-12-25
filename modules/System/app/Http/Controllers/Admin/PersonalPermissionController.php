<?php

namespace Modules\System\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\System\App\Models\Admin;
use Modules\System\App\Services\DataScopeService;
use Modules\System\App\Services\PersonalPermissionService;
use Modules\System\App\Support\AdminRuntimeConfig;
use Starship\Core\Support\ApiResponse;

class PersonalPermissionController extends Controller
{
    public function __construct(
        protected PersonalPermissionService $personalPermissionService,
        protected DataScopeService $dataScopeService,
    ) {}

    /**
     * 可配置个人权限的管理员列表（不含当前登录账号与内置超级管理员）。
     */
    public function index(Request $request): JsonResponse
    {
        $operator = $request->user();
        if (! $operator instanceof Admin) {
            return ApiResponse::error(__('core::api.unauthorized'), 401);
        }

        $query = Admin::query()
            ->with(['department:id,name', 'roles:id,name,code'])
            ->where('id', '!=', $operator->id)
            ->where('is_super', 0);

        $this->dataScopeService->applyAdminScope($query, $operator);

        if ($request->filled('keyword')) {
            $keyword = trim((string) $request->get('keyword'));
            $query->where(function ($q) use ($keyword): void {
                $q->where('username', 'like', '%'.$keyword.'%')
                    ->orWhere('nickname', 'like', '%'.$keyword.'%')
                    ->orWhere('real_name', 'like', '%'.$keyword.'%')
                    ->orWhere('mobile', 'like', '%'.$keyword.'%');
                if (ctype_digit($keyword)) {
                    $q->orWhere('id', (int) $keyword);
                }
            });
        }
        if ($request->filled('username')) {
            $query->where('username', 'like', '%'.trim((string) $request->get('username')).'%');
        }
        if ($request->filled('name')) {
            $keyword = trim((string) $request->get('name'));
            $query->where(function ($q) use ($keyword): void {
                $q->where('real_name', 'like', '%'.$keyword.'%')
                    ->orWhere('nickname', 'like', '%'.$keyword.'%');
            });
        }
        if ($request->filled('mobile')) {
            $query->where('mobile', 'like', '%'.trim((string) $request->get('mobile')).'%');
        }
        if ($request->filled('dept_id')) {
            $query->where('dept_id', (int) $request->get('dept_id'));
        }
        if ($request->filled('has_override')) {
            $hasOverride = (string) $request->get('has_override');
            if ($hasOverride === '1') {
                $query->whereHas('personalMenus');
            } elseif ($hasOverride === '0') {
                $query->whereDoesntHave('personalMenus');
            }
        }

        $sortField = $request->get('sort_field');
        $sortOrder = strtolower((string) $request->get('sort_order', 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSorts = [
            'id' => 'id',
            'username' => 'username',
            'nickname' => 'nickname',
            'dept_id' => 'dept_id',
            'status' => 'status',
            'updated_at' => 'updated_at',
        ];

        if (is_string($sortField) && isset($allowedSorts[$sortField])) {
            $query->orderBy($allowedSorts[$sortField], $sortOrder)->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }

        $paginator = $query->paginate(AdminRuntimeConfig::perPage($request->get('per_page')));
        $this->personalPermissionService->attachCountsToPaginator($paginator);

        return ApiResponse::success($paginator);
    }

    /**
     * 复制个人权限弹窗远程搜索账号（不受列表分页限制，不含当前登录账号与超级管理员）。
     */
    public function options(Request $request): JsonResponse
    {
        $operator = $request->user();
        if (! $operator instanceof Admin) {
            return ApiResponse::error(__('core::api.unauthorized'), 401);
        }

        $query = Admin::query()
            ->select(['id', 'username', 'nickname', 'real_name', 'mobile', 'dept_id', 'status'])
            ->with(['department:id,name', 'roles:id,name'])
            ->where('id', '!=', $operator->id)
            ->where('is_super', 0);

        $this->dataScopeService->applyAdminScope($query, $operator);

        if ($request->filled('keyword')) {
            $keyword = trim((string) $request->get('keyword'));
            $query->where(function ($q) use ($keyword): void {
                $q->where('username', 'like', '%'.$keyword.'%')
                    ->orWhere('nickname', 'like', '%'.$keyword.'%')
                    ->orWhere('real_name', 'like', '%'.$keyword.'%')
                    ->orWhere('mobile', 'like', '%'.$keyword.'%');
                if (ctype_digit($keyword)) {
                    $q->orWhere('id', (int) $keyword);
                }
            });
        }

        $ids = $request->get('ids');
        if (is_array($ids) && $ids !== []) {
            $intIds = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
            if ($intIds !== []) {
                $query->whereIn('id', $intIds);
            }
        }

        $limit = min(max((int) $request->get('limit', 30), 1), 100);
        $rows = $query->orderByDesc('id')->limit($limit)->get();
        $this->personalPermissionService->attachCountsToCollection($rows);

        return ApiResponse::success($rows->values());
    }

    /**
     * 获取指定管理员的个人权限配置详情。
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $operator = $request->user();
        if (! $operator instanceof Admin) {
            return ApiResponse::error(__('core::api.unauthorized'), 401);
        }

        $target = Admin::query()->findOrFail($id);

        try {
            $detail = $this->personalPermissionService->getConfigDetail($operator, $target);
        } catch (\DomainException $exception) {
            $status = $exception->getCode() === 403 ? 403 : 422;

            return ApiResponse::error($exception->getMessage(), $status);
        }

        return ApiResponse::success($detail);
    }

    /**
     * 保存指定管理员的个人权限（grant 追加 + deny 收回）。
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $operator = $request->user();
        if (! $operator instanceof Admin) {
            return ApiResponse::error(__('core::api.unauthorized'), 401);
        }

        $validated = $request->validate([
            'grant_menu_ids' => ['present', 'array'],
            'grant_menu_ids.*' => ['integer', 'min:1'],
            'deny_menu_ids' => ['present', 'array'],
            'deny_menu_ids.*' => ['integer', 'min:1'],
        ]);

        $target = Admin::query()->findOrFail($id);

        try {
            $result = $this->personalPermissionService->savePersonalPermissions(
                $operator,
                $target,
                $validated['grant_menu_ids'],
                $validated['deny_menu_ids'],
            );
        } catch (\DomainException $exception) {
            $status = $exception->getCode() === 403 ? 403 : 422;

            return ApiResponse::error($exception->getMessage(), $status);
        }

        return ApiResponse::success($result, __('system::messages.personal_permissions_saved'));
    }

    /**
     * 批量复制个人权限（覆盖目标账号原有个人配置）。
     */
    public function copy(Request $request): JsonResponse
    {
        $operator = $request->user();
        if (! $operator instanceof Admin) {
            return ApiResponse::error(__('core::api.unauthorized'), 401);
        }

        $validated = $request->validate([
            'source_admin_id' => ['required', 'integer', 'min:1'],
            'target_admin_ids' => ['required', 'array', 'min:1'],
            'target_admin_ids.*' => ['integer', 'min:1'],
        ]);

        $source = Admin::query()->findOrFail((int) $validated['source_admin_id']);

        try {
            $result = $this->personalPermissionService->copyPersonalPermissions(
                $operator,
                $source,
                $validated['target_admin_ids'],
            );
        } catch (\DomainException $exception) {
            $status = $exception->getCode() === 403 ? 403 : 422;

            return ApiResponse::error($exception->getMessage(), $status);
        }

        return ApiResponse::success($result, __('system::messages.personal_permissions_copied'));
    }
}
