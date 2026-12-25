<script lang="ts" setup>
import { computed } from 'vue';

import { AuthPageLayout } from '@vben/layouts';
import { preferences, usePreferences } from '@vben/preferences';

import { $t } from '#/locales';
import { siteSubtitle } from '#/utils/site-branding';

const { isDark } = usePreferences();

const appName = computed(() => preferences.app.name);
const appSubtitle = computed(() => siteSubtitle.value);
const logo = computed(() => preferences.logo.source);
const logoDark = computed(() => preferences.logo.sourceDark);
const logoSrc = computed(() =>
  isDark.value && logoDark.value ? logoDark.value : logo.value,
);
</script>

<template>
  <AuthPageLayout
    :app-name="appName"
    :logo="logo"
    :logo-dark="logoDark"
    :page-description="$t('authentication.pageDesc')"
    :page-title="$t('authentication.pageTitle')"
  >
    <template #logo>
      <div
        v-if="logoSrc || appName"
        class="absolute top-0 left-0 z-10 flex flex-1"
      >
        <div
          class="mt-4 ml-4 flex flex-1 items-center gap-2.5 text-foreground sm:top-6 sm:left-6 lg:text-foreground"
        >
          <img
            v-if="logoSrc"
            :key="logoSrc"
            :alt="appName"
            :src="logoSrc"
            class="h-9 w-auto shrink-0"
          />
          <div v-if="appName || appSubtitle" class="flex flex-col">
            <p
              v-if="appName"
              class="m-0 text-foreground"
              :class="
                appSubtitle
                  ? 'text-sm leading-tight font-semibold sm:text-base'
                  : 'text-xl font-medium'
              "
            >
              {{ appName }}
            </p>
            <p
              v-if="appSubtitle"
              class="m-0 mt-0.5 text-[11px] leading-tight text-muted-foreground"
            >
              {{ appSubtitle }}
            </p>
          </div>
        </div>
      </div>
    </template>
    <!-- 自定义工具栏 -->
    <!-- <template #toolbar></template> -->
  </AuthPageLayout>
</template>
