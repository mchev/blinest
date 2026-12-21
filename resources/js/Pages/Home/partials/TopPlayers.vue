<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import EloBadge from '@/Components/EloBadge.vue'

const props = defineProps({
  list: {
    type: Array,
    default: () => [],
  },
  embedded: {
    type: Boolean,
    default: false,
  },
  myRank: {
    type: Object,
    default: null,
  },
  showsMyRank: {
    type: Boolean,
    default: false,
  },
})

const numberFormat = new Intl.NumberFormat(usePage().props.locale)

/** Points the player still needs to pass the 10th of the week, when they are not in the top 10 yet. */
const pointsToTopTen = computed(() => {
  if (!props.myRank || props.myRank.rank <= 10 || (props.list || []).length < 10) {
    return null
  }

  return Math.max(1, Math.ceil(props.list[9].total_score - props.myRank.total_score))
})

const podium = computed(() => (props.list || []).slice(0, 3))
const rest = computed(() => (props.list || []).slice(3))

const podiumOrder = computed(() => {
  if (podium.value.length < 2) {
    return podium.value.map((player, index) => ({ player, rank: index + 1 }))
  }

  return [
    { player: podium.value[1], rank: 2 },
    { player: podium.value[0], rank: 1 },
    { player: podium.value[2], rank: 3 },
  ].filter((entry) => entry.player)
})

const avatarRingClass = (rank) => {
  if (rank === 1) return 'ring-brand-secondary/80'
  if (rank === 2) return 'ring-brand-accent/70'

  return 'ring-brand-primary/70'
}

const rankBadgeClass = (rank) => {
  if (rank === 1) return 'home-weekly-podium__badge home-weekly-podium__badge--1'
  if (rank === 2) return 'home-weekly-podium__badge home-weekly-podium__badge--2'

  return 'home-weekly-podium__badge home-weekly-podium__badge--3'
}
</script>

<template>
  <article v-if="list && list.length">
    <h3 v-if="!embedded" class="retro-title retro-title--secondary mb-5 text-center text-sm">
      {{ __('Top 10 of the week') }}
    </h3>

    <div v-if="podium.length" class="home-weekly-podium" :class="{ 'mb-0': embedded && !rest.length, 'mb-4': !embedded || rest.length }">
      <div v-for="{ player, rank } in podiumOrder" :key="player.user?.id || rank" class="home-weekly-podium__spot" :class="`home-weekly-podium__spot--${rank}`">
        <div class="home-weekly-podium__avatar">
          <span :class="rankBadgeClass(rank)" aria-hidden="true">{{ rank }}</span>
          <Link v-if="player.user?.id" :href="route('user.profile', { user: player.user.id })">
            <img :src="player.user.photo" :alt="player.user.name" class="home-weekly-podium__photo" :class="[rank === 1 ? 'home-weekly-podium__photo--first' : '', avatarRingClass(rank)]" loading="lazy" />
          </Link>
          <img v-else :src="player.user?.photo || 'https://ui-avatars.com/api/?name=User&color=7F9CF5&background=EBF4FF'" :alt="player.user?.name || __('Deleted user')" class="home-weekly-podium__photo" :class="avatarRingClass(rank)" loading="lazy" />
        </div>

        <div class="home-weekly-podium__card">
          <Link v-if="player.user?.id" :href="route('user.profile', { user: player.user.id })" class="home-weekly-podium__name" :title="player.user.name">
            {{ player.user.name }}
          </Link>
          <span v-else class="home-weekly-podium__name text-white/70" :title="player.user?.name || __('Deleted user')">
            {{ player.user?.name || __('Deleted user') }}
          </span>
          <p class="home-weekly-podium__score">
            {{ player.total_score }}<sup>{{ __('PTS') }}</sup>
          </p>
        </div>
      </div>
    </div>

    <ul v-if="rest.length" class="flex flex-col gap-2">
      <li v-for="(score, index) in rest" :key="score.user?.id || index + 4" class="flex items-center gap-3 rounded-lg border border-white/10 bg-brand-deep px-3 py-2 transition hover:border-white/20 hover:bg-brand-deep-hover">
        <span class="w-5 shrink-0 text-center text-xs font-black text-white/60">{{ index + 4 }}</span>
        <Link v-if="score.user?.id" :href="route('user.profile', { user: score.user.id })" class="shrink-0">
          <img :src="score.user.photo" :alt="score.user.name" class="h-8 w-8 rounded-full ring-1 ring-white/15" loading="lazy" />
        </Link>
        <div class="min-w-0 flex-1">
          <Link v-if="score.user?.id" :href="route('user.profile', { user: score.user.id })" class="block truncate text-sm font-medium text-white hover:text-white/80">
            {{ score.user.name }}
          </Link>
          <span v-else class="block truncate text-sm text-white/70">{{ score.user?.name || __('Deleted user') }}</span>
        </div>
        <div class="flex shrink-0 flex-col items-end gap-0.5">
          <span class="text-xs font-bold text-white">{{ score.total_score }} {{ __('PTS') }}</span>
          <EloBadge v-if="score.user?.elo" :elo="score.user.elo" size="sm" variant="minimal" />
        </div>
      </li>
    </ul>

    <p v-if="showsMyRank" class="home-weekly-me">
      <template v-if="myRank">
        <span class="font-semibold text-white">{{ __('You are :rank this week', { rank: myRank.rank }) }}</span>
        · {{ numberFormat.format(myRank.total_score) }} {{ __('PTS') }}
        <span v-if="pointsToTopTen" class="block text-white/60">{{ __(':points pts to reach the top 10', { points: numberFormat.format(pointsToTopTen) }) }}</span>
      </template>
      <template v-else>{{ __("Play in a Blinest room to join this week's ranking") }}</template>
    </p>
  </article>
</template>
