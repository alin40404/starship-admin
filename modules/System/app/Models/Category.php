<?php

namespace Modules\System\App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\System\App\Support\HasI18nField;
use Modules\System\App\Support\SystemI18n;

class Category extends Model
{
    use HasI18nField;

    protected $table = 'categories';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'i18n' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (Category $category) {
            if ((int) $category->sort === 0) {
                $category->updateQuietly(['sort' => $category->id]);
            }
        });
    }

    /**
     * 规范化多语言结构为 {name, keywords, description}，缺失默认语种时自动回填原列值。
     *
     * @return array{name: array<string, string>, keywords: array<string, string>, description: array<string, string>}
     */
    public function normalizedI18n(): array
    {
        $raw = is_array($this->i18n) ? $this->i18n : [];
        $defaultCode = SystemI18n::defaultCode(false);
        $result = [];

        foreach (['name', 'keywords', 'description'] as $key) {
            $map = [];
            if (isset($raw[$key]) && is_array($raw[$key])) {
                foreach ($raw[$key] as $locale => $val) {
                    if (is_scalar($val)) {
                        $trimmed = trim((string) $val);
                        if ($trimmed !== '') {
                            $map[(string) $locale] = $trimmed;
                        }
                    }
                }
            }

            $columnValue = trim((string) ($this->getAttribute($key) ?? ''));
            if ($columnValue !== '' && ! isset($map[$defaultCode])) {
                $map[$defaultCode] = $columnValue;
            }

            $result[$key] = $map;
        }

        return $result;
    }

    public function translateSubField(string $subKey, ?string $preferred = null): string
    {
        $map = $this->normalizedI18n()[$subKey] ?? [];
        $resolved = SystemI18n::resolve($map, $preferred);

        return $resolved !== '' ? $resolved : (string) ($this->getAttribute($subKey) ?? '');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
