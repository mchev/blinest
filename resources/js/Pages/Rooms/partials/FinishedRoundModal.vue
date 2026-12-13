<script setup>
import { ref, watch, onMounted, computed } from 'vue'
import Modal from '@/Components/Modal.vue'
import Card from '@/Components/Card.vue'
import EloBadge from '@/Components/EloBadge.vue'
import Podium from './Podium.vue'
import { playerLevelLabel } from '@/composables/usePlayerLevel'
import { serverTimeToLocal } from '@/serverClock'
import RoomCountdown from './RoomCountdown.vue'

const props = defineProps({
  round: Object,
  users_podium: Array,
  teams_podium: Array,
  show: Boolean,
  room: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['close'])

const room = computed(() => props.room || props.round?.room)

/** When the next game starts, on this device's clock: from the server when known, else the room's pause from now. */
const nextGameAt = ref(null)
const users_results = ref(null)
const teams_results = ref(null)
const activeTab = ref('players')

const hasPlayers = computed(() => Boolean(users_results.value?.length))
const hasTeams = computed(() => Boolean(teams_results.value?.length))
const showTabs = computed(() => hasPlayers.value && hasTeams.value)

const visibleTab = computed(() => {
  if (!showTabs.value) {
    return hasPlayers.value ? 'players' : 'teams'
  }

  if (activeTab.value === 'teams' && hasTeams.value) {
    return 'teams'
  }

  return hasPlayers.value ? 'players' : 'teams'
})

/** Totals come from decimal columns ("12.00"): shown as 12, or 12,38, never past the hundredth. */
const formatScore = (score) => Number(score || 0).toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: 2 })

const scheduleNextGame = () => {
  nextGameAt.value = serverTimeToLocal(props.round?.next_round_at) ?? Date.now() + (parseInt(room.value?.pause_between_rounds, 10) || 0) * 1000
}

watch(
  () => props.show,
  (value) => {
    if (value) {
      users_results.value = props.users_podium ?? users_results.value
      teams_results.value = props.teams_podium ?? teams_results.value
      activeTab.value = 'players'
      scheduleNextGame()
    }
  },
)

watch(
  () => props.users_podium,
  (value) => {
    if (value) {
      users_results.value = value
    }
  },
)

watch(
  () => props.teams_podium,
  (value) => {
    if (value) {
      teams_results.value = value
    }
  },
)

onMounted(() => {
  scheduleNextGame()
})

const close = () => {
  emit('close')
}
</script>

<template>
  <Modal :show="show" maxWidth="3xl" @close="close">
    <Card>
      <template #header>
        <h2 class="retro-title retro-title--primary">{{ __('Round finished') }}</h2>
      </template>

      <div class="flex min-w-0 flex-col">
        <div v-if="showTabs" class="mb-4 flex gap-1 overflow-x-auto border-b border-white/10">
          <button type="button" class="relative -mb-px shrink-0 border-b-2 px-4 py-2 text-sm font-medium transition-colors" :class="activeTab === 'players' ? 'border-brand-accent text-white' : 'border-transparent text-white/60 hover:text-white'" @click="activeTab = 'players'">
            {{ __('Ranking') }}
          </button>
          <button type="button" class="relative -mb-px shrink-0 border-b-2 px-4 py-2 text-sm font-medium transition-colors" :class="activeTab === 'teams' ? 'border-brand-accent text-white' : 'border-transparent text-white/60 hover:text-white'" @click="activeTab = 'teams'">
            {{ __('Teams') }}
          </button>
        </div>

        <div v-if="visibleTab === 'players' && hasPlayers" class="w-full min-w-0">
          <h3 v-if="!showTabs" class="retro-title retro-title--secondary mb-2 py-2 text-center text-lg sm:text-xl">{{ __('Ranking') }}</h3>
          <Podium :list="users_results" />
          <ul class="max-h-64 overflow-y-auto overflow-x-hidden">
            <li v-for="(result, index) in users_results" :key="result.user?.id ?? index" class="room-rank-row m-1 min-w-0 text-sm sm:text-base">
              <span class="shrink-0 text-lg font-bold sm:text-xl">{{ index + 1 }}</span>
              <span class="flex min-w-0 flex-grow items-center gap-2">
                <span class="truncate font-medium">{{ result.user.name }}</span>
                <EloBadge v-if="result.user.elo" :elo="result.user.elo" size="sm" variant="compact" />
                <span v-if="playerLevelLabel(result.player_level)" class="shrink-0 whitespace-nowrap border border-brand-accent/40 bg-brand-accent/10 px-1.5 py-0.5 text-[9px] font-bold uppercase text-brand-accent" :title="__('Player level')">
                  {{ __(playerLevelLabel(result.player_level)) }}
                </span>
              </span>
              <span class="shrink-0 whitespace-nowrap font-semibold"
                >{{ formatScore(result.total) }}<sup class="ml-1 text-xs">{{ __('PTS') }}</sup></span
              >
            </li>
          </ul>
        </div>

        <div v-else-if="visibleTab === 'teams' && hasTeams" class="w-full min-w-0">
          <h3 v-if="!showTabs" class="retro-title retro-title--secondary mb-2 py-2 text-center text-lg sm:text-xl">{{ __('Teams') }}</h3>
          <Podium :list="teams_results" />
          <ul class="max-h-64 overflow-y-auto overflow-x-hidden">
            <li v-for="(result, index) in teams_results" :key="result.team?.id ?? index" class="room-rank-row m-1 min-w-0 text-sm sm:text-base">
              <span class="shrink-0 text-lg font-bold sm:text-xl">{{ index + 1 }}</span>
              <span class="min-w-0 flex-grow truncate font-medium">{{ result.team.name }}</span>
              <span class="shrink-0 whitespace-nowrap font-semibold"
                >{{ formatScore(result.total) }}<sup class="ml-1 text-xs">{{ __('PTS') }}</sup></span
              >
            </li>
          </ul>
        </div>

        <div v-if="!hasPlayers && !hasTeams">
          {{ __('No scores') }}
        </div>
      </div>

      <template #footer>
        <div class="flex w-full flex-col gap-3 sm:flex-row sm:items-center sm:gap-6">
          <div class="flex min-w-0 flex-grow flex-col">
            <RoomCountdown v-if="room && room.is_autostart" :target-ms="nextGameAt" :message="__('Next game')" :final-message="__('Get ready…')" :waiting-message="__('The next game is starting…')" />
          </div>
          <div class="flex shrink-0 items-center justify-end">
            <button type="button" class="btn-secondary" @click="close">{{ __('Close') }}</button>
          </div>
        </div>
      </template>
    </Card>
  </Modal>
</template>
