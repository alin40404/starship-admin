<script lang="ts" setup>
import type { ActiveLanguageItem } from '#/composables/use-active-languages';

import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';

import { preferences } from '@vben/preferences';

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
let stripResizeObserver: null | ResizeObserver = null;
let lastStripWidth = 0;

function scrollActiveTabIntoView(behavior: ScrollBehavior = 'auto') {
  const container = tabListRef.value;
  if (!container || container.clientWidth <= 0) return;
  const activeBtn = container.querySelector<HTMLElement>(
    '[aria-selected="true"]',
  );
  if (!activeBtn) return;

  const containerRect = container.getBoundingClientRect();
  const btnRect = activeBtn.getBoundingClientRect();
  const btnLeftInContent =
    btnRect.left - containerRect.left + container.scrollLeft;
  const btnRightInContent = btnLeftInContent + btnRect.width;
  const viewLeft = container.scrollLeft;
  const viewRight = viewLeft + container.clientWidth;

  if (
    behavior === 'smooth' &&
    btnLeftInContent >= viewLeft &&
    btnRightInContent <= viewRight
  ) {
    return;
  }

  const maxScroll = Math.max(0, container.scrollWidth - container.clientWidth);
  const targetLeft = btnLeftInContent - (container.clientWidth - btnRect.width) / 2;
  const clamped = Math.min(maxScroll, Math.max(0, targetLeft));
  container.scrollTo({ behavior, left: clamped });
}

function scheduleScrollActiveTab(behavior: ScrollBehavior = 'auto') {
  void nextTick(() => {
    requestAnimationFrame(() => {
      scrollActiveTabIntoView(behavior);
    });
  });
}

const currentLang = computed(() =>
  activeLanguages.value.find((item) => item.code === currentCode.value),
);

function findMatchingLanguageCode(
  langs: ActiveLanguageItem[],
  locale?: string,
): string {
  const normalized = locale?.trim().toLowerCase();
  if (!normalized) return '';
  const exact = langs.find((item) => item.code === locale?.trim());
  if (exact) return exact.code;
  const ci = langs.find((item) => item.code.toLowerCase() === normalized);
  return ci ? ci.code : '';
}

function resolvePreferredCode(langs: ActiveLanguageItem[]): string {
  if (langs.length === 0) return '';
  const matched = findMatchingLanguageCode(langs, preferences.app.locale);
  if (matched) return matched;
  const def = langs.find((item) => item.is_default === 1) || langs[0];
  return def ? def.code : '';
}

watch(
  activeLanguages,
  (langs) => {
    if (langs.length === 0) return;
    if (!langs.some((item) => item.code === currentCode.value)) {
      currentCode.value = resolvePreferredCode(langs);
    }
  },
  { immediate: true },
);

watch(
  () => preferences.app.locale,
  (locale) => {
    const matched = findMatchingLanguageCode(activeLanguages.value, locale);
    if (matched) {
      currentCode.value = matched;
    }
  },
);

watch(
  [currentCode, () => activeLanguages.value.length],
  ([code, len], [, prevLen]) => {
    if (!code || len === 0) return;
    scheduleScrollActiveTab(prevLen && prevLen > 0 ? 'smooth' : 'auto');
  },
);

watch(
  tabListRef,
  (el) => {
    stripResizeObserver?.disconnect();
    stripResizeObserver = null;
    lastStripWidth = 0;
    if (!el || typeof ResizeObserver === 'undefined') return;
    stripResizeObserver = new ResizeObserver((entries) => {
      const width = entries[0]?.contentRect.width ?? el.clientWidth;
      if (lastStripWidth === 0 && width > 0) {
        scheduleScrollActiveTab('auto');
      }
      lastStripWidth = width;
    });
    stripResizeObserver.observe(el);
  },
  { flush: 'post' },
);

onMounted(() => {
  void ensureActiveLanguages();
  scheduleScrollActiveTab('auto');
});

onBeforeUnmount(() => {
  stripResizeObserver?.disconnect();
  stripResizeObserver = null;
});

const currentText = computed(() => {
  if (!currentCode.value) return '';
  return props.modelValue?.[currentCode.value] ?? '';
});

function hasValue(code: string): boolean {
  const val = props.modelValue?.[code];
  return typeof val === 'string' && val.trim() !== '';
}

function selectLanguage(code: string) {
  currentCode.value = code;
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
        @click="selectLanguage(lang.code)"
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
