<script setup>
import { onMounted } from 'vue'
import { Deferred, router, usePage } from '@inertiajs/vue3'
import Layout from '@/Layouts/AppLayout.vue'
import Room from './partials/Room.vue'
import HomeSectionHeader from './partials/HomeSectionHeader.vue'
import HomeSidebar from './partials/HomeSidebar.vue'
import PublicRoomsGrid from './partials/PublicRoomsGrid.vue'
import DonationGoalMobileBar from '@/Components/Donations/DonationGoalMobileBar.vue'
import HolidaySnow from '@/Components/Holiday/HolidaySnow.vue'
import ChallengeModes from './partials/ChallengeModes.vue'
import RecentRooms from './partials/RecentRooms.vue'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'

defineProps({
  filters: Object,
  catalog: String,
  catalog_items: Object,
  catalog_category_id: [Number, String, null],
  catalog_category_ids: {
    type: Array,
    default: () => [],
  },
  public_categories: Array,
  community_categories: Array,
  catalog_tab_player_counts: Object,
  homepage_hidden_category_ids: Array,
  search_result: Object,
  weekly_top_users: Object,
  challenge_teaser: Object,
  weekly_rank: {
    type: Object,
    default: null,
  },
  recent_rooms: {
    type: Array,
    default: () => [],
  },
})

const user = usePage().props.auth.user

// The server-rendered landing is for crawlers only; the app replaces it once mounted.
onMounted(() => {
  document.getElementById('seo-landing-server')?.remove()
})
</script>

<template>
  <Layout>
    <HolidaySnow v-if="$page.props.holiday_season" />
    <h1 class="sr-only">Blinest : {{ __('Home meta title') }}</h1>

    <!-- Search Results -->
    <section v-if="search_result" class="mb-12">
      <h2 class="sr-only">{{ __('Search Results') }}</h2>
      <HomeSectionHeader :title="__('Search Results')">
        <template #action>
          <button type="button" class="game-btn-secondary" @click="router.visit(route('home'))">
            {{ __('Clear Search') }}
          </button>
        </template>
      </HomeSectionHeader>
      <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-4">
        <Room v-for="room in search_result" :key="room.id" :room="room" variant="catalog" />
      </div>
    </section>

    <div v-else class="flex flex-col gap-4 lg:gap-8">
      <div class="retro-hero flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-4">
        <div class="flex min-w-0 flex-1 items-center gap-4">
          <div class="retro-hero__icon">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-6 w-6" aria-hidden="true">
              <path d="M12 3v10.55c-.59-.34-1.27-.55-2-.55-2.21 0-4 1.79-4 4s1.79 4 4 4 4-1.79 4-4V7h4V3h-6z" />
            </svg>
          </div>
          <p class="text-sm font-semibold leading-snug text-white sm:text-base">
            {{ __('Pick a room, listen to the excerpt, be the fastest to answer.') }}
          </p>
        </div>
        <a :href="route('rooms.quick-play')" class="game-btn-play-hot shrink-0 sm:w-auto sm:px-6" data-umami-event="Quick play">
          <LucideIcon name="zap" icon-class="h-4 w-4" />
          {{ __('Quick play') }}
        </a>
      </div>

      <div class="flex flex-col gap-8 lg:flex-row lg:gap-8 xl:gap-10">
        <!-- Main Content -->
        <section class="min-w-0 flex-1 space-y-8">
          <Deferred data="challenge_teaser">
            <template #fallback>
              <div class="grid gap-3 sm:grid-cols-2" aria-hidden="true">
                <div v-for="index in 2" :key="index" class="h-[84px] animate-pulse rounded-2xl border border-white/10 bg-white/5" />
              </div>
            </template>
            <ChallengeModes v-if="challenge_teaser" :teaser="challenge_teaser" />
          </Deferred>
          <RecentRooms :rooms="recent_rooms" />
          <PublicRoomsGrid v-if="catalog_items" :catalog="catalog" :catalog-items="catalog_items" :catalog-category-id="catalog_category_id" :catalog-category-ids="catalog_category_ids" :categories="public_categories" :community-categories="community_categories" :catalog-tab-player-counts="catalog_tab_player_counts" :hidden-category-ids="homepage_hidden_category_ids" />
          <DonationGoalMobileBar class="lg:hidden" />
        </section>

        <!-- Sidebar -->
        <HomeSidebar :user="user" :weekly-top-users="weekly_top_users" :weekly-rank="weekly_rank" />
      </div>
    </div>
  </Layout>
</template>
