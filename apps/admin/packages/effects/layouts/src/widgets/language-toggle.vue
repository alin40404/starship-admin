<script setup lang="ts">
import type { AdminLanguageOption, SupportedLanguagesType } from '@vben/locales';

import { computed } from 'vue';

import { SUPPORT_LANGUAGES } from '@vben/constants';
import { Languages } from '@vben/icons';
import { availableAdminLanguages, loadLocaleMessages } from '@vben/locales';
import { preferences, updatePreferences } from '@vben/preferences';

import { VbenDropdownRadioMenu, VbenIconButton } from '@vben-core/shadcn-ui';

const props = defineProps<{
  options?: AdminLanguageOption[];
}>();

defineOptions({
  name: 'LanguageToggle',
});

const menus = computed(() => {
  if (props.options && props.options.length > 0) {
    return props.options;
  }
  if (availableAdminLanguages.value.length > 0) {
    return availableAdminLanguages.value;
  }
  return SUPPORT_LANGUAGES;
});

async function handleUpdate(value: string | undefined) {
  if (!value) return;
  const locale = value as SupportedLanguagesType;
  updatePreferences({
    app: {
      locale,
    },
  });
  await loadLocaleMessages(locale);
}
</script>

<template>
  <div>
    <VbenDropdownRadioMenu
      :menus="menus"
      :model-value="preferences.app.locale"
      @update:model-value="handleUpdate"
    >
      <VbenIconButton class="hover:animate-[shrink_0.3s_ease-in-out]">
        <Languages class="size-4 text-foreground" />
      </VbenIconButton>
    </VbenDropdownRadioMenu>
  </div>
</template>
