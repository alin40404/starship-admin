import type { InboxCategoryStats, InboxMessageRow } from '#/features/system/api/inbox';

import { ref } from 'vue';

import { defineStore } from 'pinia';

import {
  fetchInboxCategoryStats,
  fetchInboxMessagePage,
  fetchInboxSettings,
  fetchInboxUnreadCount,
} from '#/features/system/api/inbox';
import type { InboxCategory } from '#/features/system/constants/inbox-permissions';
import { INBOX_ALL_CATEGORY_KEY } from '#/features/system/constants/inbox-permissions';
import { normalizeInboxCategoryFilter } from '#/features/system/constants/inbox-permissions';

const NOTIFICATION_PAGE_SIZE = 10;

function createEmptyCategoryStats(): InboxCategoryStats {
  return {
    alert: 0,
    all: 0,
    approval: 0,
    crm: 0,
    notice: 0,
    task: 0,
  };
}

interface CategoryCacheEntry {
  hasMore: boolean;
  items: InboxMessageRow[];
  page: number;
}

export const useInboxStore = defineStore('inbox', () => {
  const unreadCount = ref(0);
  const categoryStats = ref<InboxCategoryStats>(createEmptyCategoryStats());
  const recentMessages = ref<InboxMessageRow[]>([]);
  const loading = ref(false);
  const loadingMore = ref(false);
  const hasMore = ref(true);
  const page = ref(1);
  const activeCategory = ref(INBOX_ALL_CATEGORY_KEY);
  const visibleCategories = ref<InboxCategory[]>([]);
  const listVersion = ref(0);
  const categoryCache = new Map<string, CategoryCacheEntry>();
  let fetchSeq = 0;

  function notifyListChanged() {
    listVersion.value += 1;
  }

  function resolveCategoryParam(category = activeCategory.value) {
    return category === INBOX_ALL_CATEGORY_KEY ? undefined : category;
  }

  function writeCache(category: string, entry: CategoryCacheEntry) {
    categoryCache.set(category, {
      hasMore: entry.hasMore,
      items: entry.items,
      page: entry.page,
    });
  }

  function reset() {
    fetchSeq += 1;
    categoryCache.clear();
    unreadCount.value = 0;
    categoryStats.value = createEmptyCategoryStats();
    recentMessages.value = [];
    loading.value = false;
    loadingMore.value = false;
    hasMore.value = true;
    page.value = 1;
    activeCategory.value = INBOX_ALL_CATEGORY_KEY;
    visibleCategories.value = [];
  }

  function $reset() {
    reset();
  }

  async function refresh() {
    const seq = ++fetchSeq;
    const targetCategory = activeCategory.value;
    loading.value = recentMessages.value.length === 0;
    try {
      const [countResult, stats, settings, pageResult] = await Promise.all([
        fetchInboxUnreadCount(),
        fetchInboxCategoryStats(),
        fetchInboxSettings(),
        fetchInboxMessagePage({
          page: 1,
          per_page: NOTIFICATION_PAGE_SIZE,
          category: resolveCategoryParam(targetCategory),
        }),
      ]);
      if (seq !== fetchSeq) {
        return;
      }
      categoryCache.clear();
      unreadCount.value = countResult.count;
      categoryStats.value = stats;
      visibleCategories.value = settings.visible_categories;
      const normalizedCategory = normalizeInboxCategoryFilter(
        targetCategory,
        visibleCategories.value,
      );
      activeCategory.value = normalizedCategory;
      recentMessages.value = pageResult.data;
      hasMore.value = pageResult.current_page < pageResult.last_page;
      page.value = 1;
      writeCache(normalizedCategory, {
        hasMore: hasMore.value,
        items: pageResult.data,
        page: 1,
      });
    } catch {
      if (seq === fetchSeq) {
        reset();
      }
    } finally {
      if (seq === fetchSeq) {
        loading.value = false;
      }
    }
  }

  async function loadMore() {
    if (loadingMore.value || !hasMore.value) {
      return;
    }

    const targetCategory = activeCategory.value;
    const seq = fetchSeq;
    loadingMore.value = true;
    try {
      const nextPage = page.value + 1;
      const pageResult = await fetchInboxMessagePage({
        page: nextPage,
        per_page: NOTIFICATION_PAGE_SIZE,
        category: resolveCategoryParam(targetCategory),
      });
      if (seq !== fetchSeq || activeCategory.value !== targetCategory) {
        return;
      }
      recentMessages.value = [...recentMessages.value, ...pageResult.data];
      hasMore.value = pageResult.current_page < pageResult.last_page;
      page.value = nextPage;
      writeCache(targetCategory, {
        hasMore: hasMore.value,
        items: recentMessages.value,
        page: nextPage,
      });
    } catch {
      // ignore
    } finally {
      loadingMore.value = false;
    }
  }

  async function setActiveCategory(category: string) {
    const nextCategory = normalizeInboxCategoryFilter(
      category,
      visibleCategories.value,
    );
    if (activeCategory.value === nextCategory) {
      return;
    }
    activeCategory.value = nextCategory;
    const seq = ++fetchSeq;
    const cached = categoryCache.get(nextCategory);

    if (cached) {
      // 命中缓存：0ms 立即切换，后台静默刷新第 1 页
      recentMessages.value = cached.items;
      hasMore.value = cached.hasMore;
      page.value = cached.page;
      loading.value = false;
    } else {
      // 首次切入该分类：清空旧分类内容并展示轻量 loading，仅请求 1 个列表接口
      recentMessages.value = [];
      hasMore.value = false;
      page.value = 1;
      loading.value = true;
    }

    try {
      const pageResult = await fetchInboxMessagePage({
        page: 1,
        per_page: NOTIFICATION_PAGE_SIZE,
        category: resolveCategoryParam(nextCategory),
      });
      if (seq !== fetchSeq || activeCategory.value !== nextCategory) {
        return;
      }
      // 若命中缓存且用户此前已翻到第 2 页以上，仅在停留在第 1 页时覆盖列表，避免打断滚动
      if (!cached || page.value === 1) {
        recentMessages.value = pageResult.data;
        hasMore.value = pageResult.current_page < pageResult.last_page;
        page.value = 1;
        writeCache(nextCategory, {
          hasMore: hasMore.value,
          items: pageResult.data,
          page: 1,
        });
      }
    } catch {
      // ignore
    } finally {
      if (seq === fetchSeq) {
        loading.value = false;
      }
    }
  }

  async function refreshCounts() {
    try {
      const [countResult, stats] = await Promise.all([
        fetchInboxUnreadCount(),
        fetchInboxCategoryStats(),
      ]);
      unreadCount.value = countResult.count;
      categoryStats.value = stats;
    } catch {
      // ignore
    }
  }

  async function removeMessage(id: number) {
    recentMessages.value = recentMessages.value.filter((item) => item.id !== id);
    for (const [key, entry] of categoryCache.entries()) {
      categoryCache.set(key, {
        ...entry,
        items: entry.items.filter((item) => item.id !== id),
      });
    }
    notifyListChanged();
    await refreshCounts();
  }

  async function markMessageRead(id: number) {
    const target = recentMessages.value.find((item) => item.id === id);
    if (target) {
      target.is_read = 1;
    }
    for (const entry of categoryCache.values()) {
      const cachedItem = entry.items.find((item) => item.id === id);
      if (cachedItem) {
        cachedItem.is_read = 1;
      }
    }
    notifyListChanged();
    await refreshCounts();
  }

  return {
    $reset,
    activeCategory,
    categoryStats,
    hasMore,
    listVersion,
    loading,
    loadingMore,
    loadMore,
    markMessageRead,
    notifyListChanged,
    recentMessages,
    refresh,
    refreshCounts,
    removeMessage,
    reset,
    setActiveCategory,
    unreadCount,
    visibleCategories,
  };
});
