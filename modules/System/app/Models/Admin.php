<?php

namespace Modules\System\App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Admin extends Authenticatable
{
    use HasApiTokens;
    use SoftDeletes;

    protected $table = 'admins';

    protected $fillable = [
        'username',
        'nickname',
        'real_name',
        'password',
        'avatar',
        'email',
        'mobile',
        'dept_id',
        'status',
        'is_super',
        'remark',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_login_at' => 'datetime',
        ];
    }

    public static function findByLoginIdentifier(string $identifier): ?self
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return null;
        }

        return static::query()
            ->where('username', $identifier)
            ->orWhere('email', $identifier)
            ->first();
    }

    public static function findByMobile(string $mobile): ?self
    {
        $mobile = trim($mobile);
        if ($mobile === '') {
            return null;
        }

        return static::query()->where('mobile', $mobile)->first();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'dept_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'admin_role', 'admin_id', 'role_id');
    }

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'admin_post', 'admin_id', 'post_id');
    }

    public function userGroups(): BelongsToMany
    {
        return $this->belongsToMany(
            UserGroup::class,
            'admin_user_group',
            'admin_id',
            'user_group_id',
        );
    }

    public function personalMenus(): HasMany
    {
        return $this->hasMany(AdminMenu::class, 'admin_id');
    }
}
