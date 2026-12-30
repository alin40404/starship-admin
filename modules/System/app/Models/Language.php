<?php

namespace Modules\System\App\Models;

use Illuminate\Database\Eloquent\Model;

class Language extends Model
{
    protected $table = 'languages';

    protected $fillable = [
        'code',
        'laravel_locale',
        'name',
        'native_name',
        'direction',
        'fallback_code',
        'is_default',
        'is_required',
        'enabled',
        'portal_enabled',
        'sort',
        'created_by',
        'lock_version',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'integer',
            'is_required' => 'integer',
            'enabled' => 'integer',
            'portal_enabled' => 'integer',
            'sort' => 'integer',
            'lock_version' => 'integer',
        ];
    }
}
