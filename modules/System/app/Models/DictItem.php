<?php

namespace Modules\System\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\System\App\Support\HasI18nField;

class DictItem extends Model
{
    use HasI18nField;
    use SoftDeletes;

    protected $table = 'dict_items';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'i18n' => 'array',
        ];
    }

    public function dictType(): BelongsTo
    {
        return $this->belongsTo(DictType::class, 'dict_type_id');
    }
}
