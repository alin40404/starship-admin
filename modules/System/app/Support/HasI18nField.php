<?php

namespace Modules\System\App\Support;

/**
 * 供业务模型复用的多语言 JSON 字段解析 Trait（默认读取 `i18n` 属性）。
 */
trait HasI18nField
{
    public function translateField(string $attribute = 'i18n', ?string $preferred = null): string
    {
        $map = $this->getAttribute($attribute);

        return SystemI18n::resolve(is_array($map) ? $map : null, $preferred);
    }
}
