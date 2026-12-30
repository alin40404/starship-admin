<script setup lang="ts">
import type {
  PopoverContentProps,
  PopoverRootEmits,
  PopoverRootProps,
} from 'reka-ui';

import type { ClassType } from '@vben-core/typings';

import { computed } from 'vue';

import { PopoverArrow, useForwardPropsEmits } from 'reka-ui';

import {
  PopoverContent,
  Popover as PopoverRoot,
  PopoverTrigger,
} from '../../ui';

interface Props extends PopoverRootProps {
  /** 箭头 left 额外偏移（px），正数往右 */
  arrowOffsetX?: number;
  class?: ClassType;
  contentClass?: ClassType;
  contentProps?: PopoverContentProps;
  /** 是否显示指向触发器的指示箭头 */
  showArrow?: boolean;
  triggerClass?: ClassType;
}

const props = withDefaults(defineProps<Props>(), {
  arrowOffsetX: 0,
  showArrow: false,
});

const emits = defineEmits<PopoverRootEmits>();

const delegatedProps = computed(() => {
  const {
    arrowOffsetX: _arrowOffsetX,
    class: _cls,
    contentClass: _,
    contentProps: _cProps,
    showArrow: _showArrow,
    triggerClass: _tClass,
    ...delegated
  } = props;

  return delegated;
});

const forwarded = useForwardPropsEmits(delegatedProps, emits);

const TOP_LAYER_TARGET_SELECTOR =
  '.ant-drawer-root, .ant-drawer-mask, .ant-drawer, .ant-modal-root, .ant-modal-wrap, .ant-modal-mask, .ant-modal, [data-dismissable-drawer], [data-dismissable-modal]';

const TOP_LAYER_OPEN_SELECTOR =
  '.ant-drawer-open, .ant-modal-wrap, [data-dismissable-drawer], [data-dismissable-modal], [role="dialog"][data-state="open"]';

function isVisibleTopLayerElement(el: Element) {
  if (el.closest('[data-reka-popper-content-wrapper]')) {
    return false;
  }
  if (el.classList.contains('hidden')) {
    return false;
  }
  const style = window.getComputedStyle(el);
  return style.display !== 'none' && style.visibility !== 'hidden';
}

function hasActiveTopLayerOverlay(target?: EventTarget | null) {
  if (target instanceof Element) {
    if (target.closest(TOP_LAYER_TARGET_SELECTOR)) {
      return true;
    }
    const dialog = target.closest('[role="dialog"][data-state="open"]');
    if (dialog && isVisibleTopLayerElement(dialog)) {
      return true;
    }
  }
  const candidates = document.querySelectorAll(TOP_LAYER_OPEN_SELECTOR);
  for (const el of candidates) {
    if (isVisibleTopLayerElement(el)) {
      return true;
    }
  }
  return false;
}

const mergedContentProps = computed(() => {
  const base = { ...(props.contentProps ?? {}) } as PopoverContentProps &
    Record<string, unknown>;
  if (props.showArrow && base.sideOffset === undefined) {
    // 给箭头留出间距，避免贴边裁切
    base.sideOffset = 8;
  }

  const userPointerDownOutside = base.onPointerDownOutside as
    | ((event: any) => void)
    | undefined;
  const userFocusOutside = base.onFocusOutside as
    | ((event: any) => void)
    | undefined;
  const userInteractOutside = base.onInteractOutside as
    | ((event: any) => void)
    | undefined;
  const userEscapeKeyDown = base.onEscapeKeyDown as
    | ((event: any) => void)
    | undefined;

  base.onPointerDownOutside = (event: any) => {
    if (hasActiveTopLayerOverlay(event?.detail?.originalEvent?.target)) {
      event.preventDefault();
      return;
    }
    userPointerDownOutside?.(event);
  };

  base.onFocusOutside = (event: any) => {
    if (hasActiveTopLayerOverlay(event?.detail?.originalEvent?.target)) {
      event.preventDefault();
      return;
    }
    userFocusOutside?.(event);
  };

  base.onInteractOutside = (event: any) => {
    if (hasActiveTopLayerOverlay(event?.detail?.originalEvent?.target)) {
      event.preventDefault();
      return;
    }
    userInteractOutside?.(event);
  };

  base.onEscapeKeyDown = (event: any) => {
    if (hasActiveTopLayerOverlay(null)) {
      event.preventDefault();
      return;
    }
    userEscapeKeyDown?.(event);
  };

  return base;
});

const contentStyle = computed(() => {
  if (!props.showArrow || !props.arrowOffsetX) {
    return undefined;
  }
  return {
    // 作用到定位 span：自动 left + 该偏移
    '--vben-popover-arrow-offset-x': `${props.arrowOffsetX}px`,
  } as Record<string, string>;
});
</script>

<template>
  <PopoverRoot v-bind="forwarded">
    <PopoverTrigger :class="triggerClass">
      <slot name="trigger"></slot>

      <PopoverContent
        :class="[
          contentClass,
          showArrow && arrowOffsetX ? 'vben-popover--arrow-offset-x' : '',
        ]"
        class="side-content z-popup"
        :style="contentStyle"
        v-bind="mergedContentProps"
      >
        <slot></slot>
        <PopoverArrow v-if="showArrow" as-child :height="6" :width="12">
          <svg
            aria-hidden="true"
            class="vben-popover-arrow block overflow-visible"
            height="6"
            viewBox="0 0 12 6"
            width="12"
          >
            <!-- 填充层向弹层内延伸 1.5px 遮盖弹层 1px 边框，消除箭头底部横线 -->
            <path
              class="fill-popover"
              d="M 0.5 -1.5 L 11.5 -1.5 L 11.5 0 L 6 5.5 L 0.5 0 Z"
            />
            <!-- 仅描两条斜边，起点落在弹层边框中线 (y=-0.5) 无缝衔接 -->
            <path
              class="fill-none stroke-border"
              d="M 0 -0.5 L 6 5.5 L 12 -0.5"
              stroke-linecap="round"
              stroke-linejoin="round"
              stroke-width="1"
            />
          </svg>
        </PopoverArrow>
      </PopoverContent>
    </PopoverTrigger>
  </PopoverRoot>
</template>

<style>
/*
 * PopoverArrow 的定位写在外层 span 的 inline left 上，
 * class/style 只会落到内部 svg，所以用变量 + :has 给 span 加偏移。
 */
.vben-popover--arrow-offset-x > span:has(> svg.vben-popover-arrow) {
  margin-left: var(--vben-popover-arrow-offset-x, 0);
}
</style>
