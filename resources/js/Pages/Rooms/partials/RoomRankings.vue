<script setup>
import { PLAYER_LEVELS, usePlayerLevel } from '@/composables/usePlayerLevel'
import { computed, ref } from 'vue'
import Card from '@/Components/Card.vue'
import Icon from '@/Components/Icon.vue'
import RoomRankingBoard from './RoomRankingBoard.vue'

const props = defineProps({
  /** The player's level in this room is the board shown first. */
  roomId: {
    type: Number,
    required: true,
  },
  rankings: {
    type: Object,
    required: true,
  },
})

const boards = [
  { key: 'week', title: 'This week' },
  { key: 'room', title: 'All time' },
]

const LEVELS = PLAYER_LEVELS

/** Rooms with player levels: this week's game points, one board per level, the player's own level first. */
const hasLevelBoards = computed(() => Object.keys(props.rankings.levels || {}).length > 0)
const { current: roomLevel } = usePlayerLevel(() => props.roomId)
const selectedLevel = ref(roomLevel.value)
</script>

<template>
  <Card>
    <template #header>
      <h2 class="retro-title retro-title--secondary flex items-center gap-2 text-sm">
        <Icon name="trophy" class="h-4 w-4" aria-hidden="true" />
        {{ __('Rankings') }}
      </h2>
    </template>

    <div class="grid gap-6" :class="hasLevelBoards ? 'md:grid-cols-3' : 'md:grid-cols-2'">
      <section v-for="board in boards" :key="board.key" class="min-w-0">
        <h3 class="mb-3 text-xs font-bold uppercase tracking-wide text-brand-secondary">{{ __(board.title) }}</h3>
        <RoomRankingBoard :board="rankings[board.key]" />
      </section>

      <section v-if="hasLevelBoards" class="min-w-0">
        <h3 class="mb-3 text-xs font-bold uppercase tracking-wide text-brand-secondary">{{ __('This week by level') }}</h3>

        <div role="tablist" class="mb-3 flex flex-wrap gap-1.5">
          <button v-for="level in LEVELS" :key="level.value" type="button" role="tab" :aria-selected="selectedLevel === level.value" class="rounded-md border px-2.5 py-0.5 text-xs font-semibold transition-colors" :class="selectedLevel === level.value ? 'border-brand-accent bg-brand-accent/20 text-white' : 'border-white/15 bg-white/5 text-white/70 hover:text-white'" @click="selectedLevel = level.value">
            {{ __(level.label) }}
          </button>
        </div>

        <RoomRankingBoard :board="rankings.levels[selectedLevel]" />
      </section>
    </div>
  </Card>
</template>
