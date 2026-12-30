<script lang="ts" setup>
import { computed, onMounted, ref, watch } from 'vue';

import { Input, Textarea } from 'ant-design-vue';

import { useActiveLanguages } from '#/composables/use-active-languages';
import { $t } from '#/locales';

const props = withDefaults(
  defineProps<{
    disabled?: boolean;
    maxlength?: number;
    modelValue?: Record<string, string>;
    placeholder?: string;
    rows?: number;
    showRequired?: boolean;
    type?: 'input' | 'textarea';
  }>(),
  {
    disabled: false,
    maxlength: 100,
    modelValue: () => ({}),
    placeholder: '',
    rows: 3,
    showRequired: true,
    type: 'input',
  },
);

const emits = defineEmits<{
  'update:modelValue': [value: Record<string, string>];
}>();

const { activeLanguages, ensureActiveLanguages } = useActiveLanguages();
const currentCode = ref<string>('');
const tabListRef = ref<HTMLDivElement>();

const currentLang = computed(() =>
  activeLanguages.value.find((item) => item.code === currentCode.value),
);

watch(
  activeLanguages,
  (langs) => {
    if (langs.length === 0) return;
    if (!langs.some((item) => item.code === currentCode.value)) {
      const def = langs.find((item) => item.is_default === 1) || langs[0];
      currentCode.value = def ? def.code : '';
    }
  },
  { immediate: true },
);

onMounted(() => {
  void ensureActiveLanguages();
});

const currentText = computed(() => {
  if (!currentCode.value) return '';
  return props.modelValue?.[currentCode.value] ?? '';
});

function hasValue(code: string): boolean {
  const val = props.modelValue?.[code];
  return typeof val === 'string' && val.trim() !== '';
}

function selectLanguage(code: string, event: MouseEvent) {
  currentCode.value = code;
  const target = event.currentTarget as HTMLElement | null;
  target?.scrollIntoView({
    behavior: 'smooth',
    block: 'nearest',
    inline: 'nearest',
  });
}

function onTabWheel(event: WheelEvent) {
  const el = tabListRef.value;
  if (!el || el.scrollWidth <= el.clientWidth) return;
  if (Math.abs(event.deltaY) > Math.abs(event.deltaX)) {
    event.preventDefault();
    el.scrollLeft += event.deltaY;
  }
}

function onUpdateValue(val: string) {
  if (!currentCode.value) return;
  emits('update:modelValue', {
    ...props.modelValue,
    [currentCode.value]: val,
  });
}

const resolvedPlaceholder = computed(() => {
  if (props.placeholder) return props.placeholder;
  const label =
    currentLang.value?.native_name ||
    currentLang.value?.name ||
    currentCode.value;
  return $t('system.language.i18nPlaceholder', [label]);
});
</script>

<template>
  <div class="w-full min-w-0 rounded border border-border bg-background p-2">
    <div
      v-if="activeLanguages.length > 0"
      ref="tabListRef"
      class="i18n-tab-strip mb-2 flex flex-nowrap items-center gap-1.5 overflow-x-auto pb-1"
      role="tablist"
      @wheel="onTabWheel"
    >
      <button
        v-for="lang in activeLanguages"
        :key="lang.code"
        type="button"
        role="tab"
        :aria-selected="currentCode === lang.code"
        class="inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded border px-2 py-0.5 text-xs transition-colors"
        :class="
          currentCode === lang.code
            ? 'border-primary bg-primary/10 font-medium text-primary'
            : 'border-border bg-muted/40 text-muted-foreground hover:text-foreground'
        "
        @click="selectLanguage(lang.code, $event)"
      >
        <span
          class="size-1.5 rounded-full"
          :class="
            hasValue(lang.code) ? 'bg-success' : 'bg-muted-foreground/40'
          "
        ></span>
        <span>{{ lang.native_name || lang.name || lang.code }}</span>
        <span v-if="props.showRequired && lang.is_required === 1" class="text-destructive">*</span>
      </button>
    </div>
    <div v-else class="py-2 text-xs text-muted-foreground">
      {{ $t('system.language.i18nEmptyLanguages') }}
    </div>

    <Textarea
      v-if="props.type === 'textarea'"
      :value="currentText"
      :dir="currentLang?.direction === 'rtl' ? 'rtl' : 'ltr'"
      :disabled="props.disabled || !currentCode"
      :maxlength="props.maxlength"
      :placeholder="resolvedPlaceholder"
      :rows="props.rows"
      @update:value="onUpdateValue"
    />
    <Input
      v-else
      :value="currentText"
      :dir="currentLang?.direction === 'rtl' ? 'rtl' : 'ltr'"
      :disabled="props.disabled || !currentCode"
      :maxlength="props.maxlength"
      :placeholder="resolvedPlaceholder"
      @update:value="onUpdateValue"
    />
  </div>
</template>

<style scoped>
.i18n-tab-strip {
  scrollbar-width: thin;
  scrollbar-color: hsl(var(--border)) transparent;
}

.i18n-tab-strip::-webkit-scrollbar {
  height: 4px;
}

.i18n-tab-strip::-webkit-scrollbar-track {
  background: transparent;
}

.i18n-tab-strip::-webkit-scrollbar-thumb {
  background-color: hsl(var(--border));
  border-radius: 9999px;
}
</style>
