<?php

namespace Modules\System\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\System\App\Support\HasI18nField;

class DictType extends Model
{
    use HasI18nField;
    use SoftDeletes;

    protected $table = 'dict_types';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'i18n' => 'array',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(DictItem::class, 'dict_type_id');
    }
}
