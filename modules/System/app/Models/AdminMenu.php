<?php

namespace Modules\System\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * 管理员个人权限补充（grant=个人追加，deny=个人收回）。
 */
class AdminMenu extends Model
{
    public const MODE_GRANT = 'grant';

    public const MODE_DENY = 'deny';

    protected $table = 'admin_menu';

    protected $fillable = [
        'admin_id',
        'menu_id',
        'mode',
        'operator_id',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class, 'menu_id');
    }

    /**
     * @return list<int>
     */
    public static function menuIdsByAdmin(int $adminId, string $mode): array
    {
        if ($adminId <= 0 || ! in_array($mode, [self::MODE_GRANT, self::MODE_DENY], true)) {
            return [];
        }

        return self::query()
            ->where('admin_id', $adminId)
            ->where('mode', $mode)
            ->pluck('menu_id')
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * 批量统计管理员个人追加/收回权限数量。
     *
     * @param  list<int>  $adminIds
     * @return array<int, array{grant_count: int, deny_count: int}>
     */
    public static function countsByAdminIds(array $adminIds): array
    {
        $adminIds = array_values(array_unique(array_filter(array_map('intval', $adminIds), static fn (int $id): bool => $id > 0)));
        $result = [];
        foreach ($adminIds as $adminId) {
            $result[$adminId] = [
                'grant_count' => 0,
                'deny_count' => 0,
            ];
        }

        if ($adminIds === []) {
            return $result;
        }

        $rows = self::query()
            ->select(['admin_id', 'mode', DB::raw('COUNT(*) as cnt')])
            ->whereIn('admin_id', $adminIds)
            ->whereIn('mode', [self::MODE_GRANT, self::MODE_DENY])
            ->groupBy('admin_id', 'mode')
            ->get();

        foreach ($rows as $row) {
            $adminId = (int) $row->admin_id;
            $count = (int) $row->cnt;
            if (! isset($result[$adminId])) {
                continue;
            }
            if ($row->mode === self::MODE_GRANT) {
                $result[$adminId]['grant_count'] = $count;
            } elseif ($row->mode === self::MODE_DENY) {
                $result[$adminId]['deny_count'] = $count;
            }
        }

        return $result;
    }
}
