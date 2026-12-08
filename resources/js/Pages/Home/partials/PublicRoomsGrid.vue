<script setup>
import { computed, provide, ref, watch } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { useCatalogLoadMore } from '@/composables/useCatalogLoadMore'
import Room from './Room.vue'
import MinigameCard from './MinigameCard.vue'
import Icon from '@/Components/Icon.vue'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'
import RoomCardSkeleton from './RoomCardSkeleton.vue'
import HomeCategoryFilter from './HomeCategoryFilter.vue'

const props = defineProps({
  catalog: {
    type: String,
    default: 'official',
  },
  catalogItems: {
    type: Object,
    required: true,
  },
  catalogCategoryId: {
    type: [Number, String, null],
    default: null,
  },
  catalogCategoryIds: {
    type: Array,
    default: () => [],
  },
  categories: {
    type: Array,
    default: () => [],
  },
  communityCategories: {
    type: Array,
    default: () => [],
  },
  catalogTabPlayerCounts: {
    type: Object,
    default: () => ({ official: 0, community: 0 }),
  },
  hiddenCategoryIds: {
    type: Array,
    default: () => [],
  },
})

const page = usePage()
const pendingTab = ref(null)
const pendingFilter = ref(false)

const normalizeCategoryIds = (ids = [], fallbackId = null) => {
  if (ids?.length) {
    return ids.map(String)
  }

  return fallbackId ? [String(fallbackId)] : []
}

const categoryIdsEqual = (left, right) => {
  if (left.length !== right.length) {
    return false
  }

  return left.every((id, index) => id === right[index])
}

const selectedCategoryIds = ref(normalizeCategoryIds(props.catalogCategoryIds, props.catalogCategoryId))

const liveTabPlayerCounts = ref({
  official: props.catalogTabPlayerCounts?.official ?? 0,
  community: props.catalogTabPlayerCounts?.community ?? 0,
})

watch(
  () => props.catalogTabPlayerCounts,
  (counts) => {
    if (!counts) {
      return
    }

    liveTabPlayerCounts.value = {
      official: counts.official ?? 0,
      community: counts.community ?? 0,
    }
  },
  { deep: true },
)

provide('reportTabPlayerDelta', ({ tab, delta }) => {
  if (!tab || delta === 0) {
    return
  }

  liveTabPlayerCounts.value[tab] = Math.max(0, (liveTabPlayerCounts.value[tab] ?? 0) + delta)
})

const user = computed(() => page.props.auth?.user ?? null)

const canManageOwnRooms = computed(() => Boolean(user.value) && !user.value?.is_guest)

const authEntryLoginHref = computed(() => (user.value?.is_guest ? route('guest.to-login') : route('login')))

const authEntryRegisterHref = computed(() => (user.value?.is_guest ? route('guest.to-register') : route('register')))

const displayCatalog = computed(() => pendingTab.value ?? props.catalog)

const showTabSkeleton = computed(() => pendingTab.value !== null)

const showFilterOverlay = computed(() => pendingFilter.value && pendingTab.value === null)

const showCatalogSkeleton = computed(() => showTabSkeleton.value || showFilterOverlay.value)

const skeletonVariant = computed(() => (displayCatalog.value === 'minigames' ? 'minigame' : 'catalog'))

const t = (key, replace = {}) => {
  let translation = page.props.language?.[key] ?? key

  Object.entries(replace).forEach(([placeholder, value]) => {
    translation = translation.replace(`:${placeholder}`, String(value))
  })

  return translation
}

const tabs = computed(() => {
  const items = [
    {
      id: 'official',
      label: t('Official rooms'),
      playerCount: liveTabPlayerCounts.value?.official ?? null,
    },
    {
      id: 'community',
      label: t('Private rooms'),
      playerCount: liveTabPlayerCounts.value?.community ?? null,
    },
  ]

  if (canManageOwnRooms.value) {
    items.push({ id: 'mine', label: t('My rooms') })
  }

  items.push({ id: 'minigames', label: t('Mini-games') })

  if (canManageOwnRooms.value) {
    items.push({
      id: 'favorites',
      label: t('Bookmarks'),
      iconOnly: true,
      icon: 'heart',
    })
  }

  return items
})

const showCategoryFilter = computed(() => displayCatalog.value === 'official' || displayCatalog.value === 'community')

const isMinigamesCatalog = computed(() => displayCatalog.value === 'minigames')

const catalogHeading = computed(() => {
  const tab = tabs.value.find((item) => item.id === displayCatalog.value)

  return tab?.label ?? t('Home catalog')
})

const catalogSeoIntro = computed(() => {
  if (isMinigamesCatalog.value) {
    return t('Mini-games SEO intro')
  }

  if (displayCatalog.value === 'community') {
    return t('Community rooms SEO intro')
  }

  if (displayCatalog.value === 'mine') {
    return t('My rooms SEO intro')
  }

  if (displayCatalog.value === 'favorites') {
    return t('Bookmarks SEO intro')
  }

  if (selectedCategoryIds.value.length === 1) {
    const category = activeCategories.value.find((item) => String(item.id) === selectedCategoryIds.value[0])

    if (category) {
      return t('Official rooms SEO intro category', { category: t(category.name) })
    }
  }

  return t('Official rooms SEO intro')
})

const activeCategories = computed(() => (displayCatalog.value === 'official' ? props.categories : props.communityCategories))

const selectedCategory = computed(() => {
  if (selectedCategoryIds.value.length !== 1 || displayCatalog.value !== 'official') {
    return null
  }

  return activeCategories.value.find((item) => String(item.id) === selectedCategoryIds.value[0]) ?? null
})

const catalogItemsList = computed(() => {
  if (pendingTab.value !== null) {
    return []
  }

  return props.catalogItems?.data ?? []
})

const catalogQuery = () => ({
  tab: props.catalog,
  ...(props.catalogCategoryIds?.length ? { category_ids: props.catalogCategoryIds } : props.catalogCategoryId ? { category_id: props.catalogCategoryId } : {}),
})

const { loading: loadingMore, hasMore, showLoadMoreButton, loadMore, loadMoreTrigger, syncAutoLoad } = useCatalogLoadMore(() => props.catalogItems, catalogQuery)

const partialReloadOptions = {
  only: ['catalog', 'catalog_items', 'catalog_category_ids', 'catalog_category_id'],
  reset: ['catalog_items'],
  preserveState: true,
  preserveScroll: true,
  showProgress: false,
  replace: true,
}

const finishPartialReload = () => {
  pendingTab.value = null
  pendingFilter.value = false
}

const reloadCatalog = (query) => {
  router.cancelAll()

  router.get(
    route('home'),
    {
      catalog: 1,
      ...query,
    },
    {
      ...partialReloadOptions,
      onSuccess: () => {
        finishPartialReload()
        syncAutoLoad()
      },
      onError: finishPartialReload,
    },
  )
}

const switchTab = (tab) => {
  if (displayCatalog.value === tab) {
    return
  }

  pendingTab.value = tab

  if (selectedCategoryIds.value.length > 0) {
    selectedCategoryIds.value = []
  }

  reloadCatalog({ tab })
}

watch(selectedCategoryIds, (value, previous) => {
  if (previous === undefined) {
    return
  }

  if (pendingTab.value !== null) {
    return
  }

  if (categoryIdsEqual(value, previous)) {
    return
  }

  if (!showCategoryFilter.value) {
    return
  }

  pendingFilter.value = true

  reloadCatalog({
    tab: props.catalog,
    ...(value.length ? { category_ids: value.map(Number) } : {}),
  })
})

watch(
  () => [props.catalogCategoryIds, props.catalogCategoryId],
  ([ids, fallbackId]) => {
    const next = normalizeCategoryIds(ids, fallbackId)

    if (categoryIdsEqual(next, selectedCategoryIds.value)) {
      return
    }

    selectedCategoryIds.value = next
  },
  { deep: true },
)

watch(
  () => props.catalog,
  (value) => {
    if (pendingTab.value === value) {
      pendingTab.value = null
    }
  },
)

const focusedTabId = ref(null)

const tabFocusTarget = computed(() => focusedTabId.value ?? displayCatalog.value)

/**
 * Arrow keys move focus between tabs (roving tabindex); Enter or Space
 * selects, since selecting a tab loads a new catalog from the server.
 */
const onTabKeydown = (event) => {
  const ids = tabs.value.map((tab) => tab.id)
  const currentIndex = ids.indexOf(tabFocusTarget.value)
  const targetIndex = {
    ArrowRight: (currentIndex + 1) % ids.length,
    ArrowLeft: (currentIndex - 1 + ids.length) % ids.length,
    Home: 0,
    End: ids.length - 1,
  }[event.key]

  if (targetIndex === undefined) {
    return
  }

  event.preventDefault()
  focusedTabId.value = ids[targetIndex]
  document.getElementById(tabId(ids[targetIndex]))?.focus()
}

const onTablistFocusout = (event) => {
  if (!event.currentTarget.contains(event.relatedTarget)) {
    focusedTabId.value = null
  }
}

const onTabClick = (tab) => {
  focusedTabId.value = null
  switchTab(tab)
}

const panelId = (tab) => `home-catalog-panel-${tab}`
const tabId = (tab) => `home-catalog-tab-${tab}`
</script>

<template>
  <section id="home-catalog" class="space-y-4 lg:space-y-6" aria-labelledby="home-catalog-heading">
    <header class="home-catalog-header">
      <div class="sr-only">
        <h2 id="home-catalog-heading">
          {{ catalogHeading }}
        </h2>
        <p>
          {{ catalogSeoIntro }}
        </p>
      </div>

      <div class="home-rooms-toolbar">
        <div class="home-rooms-switch home-rooms-toolbar__tabs" role="tablist" :aria-label="t('Home catalog')" @keydown="onTabKeydown" @focusout="onTablistFocusout">
          <button v-for="tab in tabs" :id="tabId(tab.id)" :key="tab.id" type="button" role="tab" class="home-rooms-switch__tab" :class="{ 'home-rooms-switch__tab--active': displayCatalog === tab.id, 'home-rooms-switch__tab--icon-only': tab.iconOnly }" :aria-selected="displayCatalog === tab.id" :aria-controls="panelId(tab.id)" :aria-label="tab.iconOnly ? tab.label : undefined" :tabindex="tabFocusTarget === tab.id ? 0 : -1" @click="onTabClick(tab.id)">
            <span class="home-rooms-switch__tab-inner">
              <LucideIcon v-if="tab.icon === 'heart'" name="heart" class="home-rooms-switch__tab-icon" />
              <span v-if="!tab.iconOnly">{{ tab.label }}</span>
              <span v-if="tab.playerCount != null" class="home-rooms-switch__tab-count" :aria-label="t(':count players online', { count: tab.playerCount })">
                <Icon name="users" class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                <span>{{ tab.playerCount }}</span>
              </span>
            </span>
          </button>
        </div>

        <HomeCategoryFilter v-if="showCategoryFilter" v-model="selectedCategoryIds" :categories="activeCategories" :disabled="showCatalogSkeleton" />
      </div>

      <Link v-if="selectedCategory?.slug && displayCatalog === 'official'" :href="route('categories.show', selectedCategory.slug)" class="game-link-action text-sm">
        {{ t('View category page') }}
        <Icon name="cheveron-right" class="inline-block h-4 w-4" />
      </Link>
    </header>

    <div :id="panelId(displayCatalog)" role="tabpanel" :aria-labelledby="tabId(displayCatalog)" class="home-catalog-panel space-y-6">
      <div v-if="showCatalogSkeleton" class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 xl:grid-cols-4" role="status" aria-live="polite" aria-busy="true">
        <RoomCardSkeleton v-for="index in 8" :key="`catalog-skeleton-${index}`" :index="index" :variant="skeletonVariant" />
        <span class="sr-only">{{ t('Loading rooms...') }}</span>
      </div>

      <template v-else>
        <div v-if="isMinigamesCatalog && catalogItemsList.length" class="mb-4 flex justify-end">
          <Link :href="route('minigames.index')" class="game-link-action">
            {{ t('View all') }}
            <Icon name="cheveron-right" class="inline-block h-4 w-4" />
          </Link>
        </div>

        <div v-if="!catalogItemsList.length && displayCatalog === 'favorites'" class="home-rooms-empty">
          <p class="text-sm font-semibold text-white">
            {{ t('No bookmarks found') }}
          </p>
        </div>

        <div v-else-if="!catalogItemsList.length && displayCatalog === 'mine'" class="home-rooms-empty flex flex-col items-center gap-4">
          <h3 class="text-base font-bold text-white">
            {{ t('No rooms yet') }}
          </h3>
          <p class="max-w-md text-sm text-white/70">
            {{ canManageOwnRooms ? t('Create your first room to start playing') : t('Home mine catalog guest CTA body') }}
          </p>
          <div v-if="canManageOwnRooms" class="flex flex-col items-center gap-3 sm:flex-row sm:justify-center">
            <Link :href="route('rooms.create')" class="game-btn-secondary inline-flex">
              {{ t('Create my first room') }}
            </Link>
            <Link :href="route('docs.create-content')" class="game-link-action inline-flex items-center gap-1">
              {{ t('Créer rooms & playlists') }}
              <Icon name="cheveron-right" class="inline-block h-4 w-4" />
            </Link>
          </div>
          <div v-else class="flex flex-col items-center gap-3 sm:flex-row sm:justify-center">
            <Link :href="authEntryLoginHref" class="game-btn-secondary inline-flex">
              {{ t('Login') }}
            </Link>
            <Link :href="authEntryRegisterHref" class="game-link-action inline-flex items-center justify-center px-3 py-2">
              {{ t('Register') }}
            </Link>
          </div>
        </div>

        <div v-else-if="!catalogItemsList.length" class="home-rooms-empty">
          <p class="text-sm font-semibold text-white">
            {{ selectedCategoryIds.length ? t('No rooms in this category right now.') : t('No rooms available at the moment.') }}
          </p>
          <button v-if="selectedCategoryIds.length" type="button" class="game-link-action mt-3" @click="selectedCategoryIds = []">
            {{ t('Show all categories') }}
          </button>
        </div>

        <template v-else>
          <div id="catalog-grid" class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 xl:grid-cols-4">
            <template v-if="isMinigamesCatalog">
              <MinigameCard v-for="game in catalogItemsList" :key="game.type" :game="game" />
            </template>
            <template v-else>
              <Room v-for="room in catalogItemsList" :key="room.id" :room="room" variant="catalog" />
            </template>
          </div>

          <div v-if="hasMore" ref="loadMoreTrigger" class="flex justify-center py-4">
            <button v-if="showLoadMoreButton" type="button" class="game-btn-secondary" :disabled="loadingMore" @click="loadMore">
              {{ loadingMore ? t('Loading rooms...') : t('Show more rooms') }}
            </button>

            <p v-else-if="loadingMore" class="text-sm font-semibold text-white/70" role="status">
              {{ t('Loading rooms...') }}
            </p>
          </div>
        </template>
      </template>
    </div>
  </section>
</template>
