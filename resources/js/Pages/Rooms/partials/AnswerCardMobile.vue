<script setup>
import { ref, computed } from 'vue'
import TrackVoteActions from './TrackVoteActions.vue'
import TrackAnswerList from './TrackAnswerList.vue'
import { trackResult } from '@/composables/useMyRoundAnswers'
import { playerLevelLabel } from '@/composables/usePlayerLevel'

const props = defineProps({
  track: {
    type: Object,
    required: true,
  },
  found: {
    type: Object,
    default: () => ({}),
  },
  number: {
    type: Number,
    default: null,
  },
  showResult: Boolean,
  user: Object,
  roomId: Number,
  isLatest: Boolean,
  isFresh: Boolean,
  /** Rooms with player levels: show the track's level */
  showLevel: Boolean,
})

const expanded = ref(props.isLatest)

const levelLabel = computed(() => (props.showLevel ? playerLevelLabel(props.track.level) : null))
const result = computed(() => trackResult(props.track, props.found))
const foundCount = computed(() => (props.track.answers ?? []).filter((answer) => props.found[answer.id]).length)

const summaryLine = computed(
  () =>
    props.track.answers
      ?.map((answer) => answer.value)
      .filter(Boolean)
      .join(' · ') ?? '',
)
</script>

<template>
  <li class="track-card track-card--mobile" :class="[showResult ? `track-card--${result}` : null, { 'track-card--fresh': isFresh, 'track-card--latest': isLatest }]" role="listitem">
    <div class="flex items-center gap-2 p-2">
      <button type="button" class="flex min-w-0 flex-1 items-center gap-2 text-left" :aria-expanded="expanded" @click="expanded = !expanded">
        <span class="track-card__disc-wrap track-card__disc-wrap--small">
          <span class="track-card__disc" aria-hidden="true">
            <img v-if="track.artwork_url" :src="track.artwork_url" alt="" class="track-card__artwork" loading="lazy" />
            <span class="track-card__disc-hole"></span>
          </span>
          <span v-if="number" class="track-card__number">{{ number }}</span>
        </span>

        <span class="min-w-0 flex-1">
          <span class="block truncate text-sm font-medium text-white/90">{{ summaryLine }}</span>
          <span v-if="levelLabel" class="track-card__level track-card__level--inline" :title="__('Track level')">{{ __(levelLabel) }}</span>
          <span v-if="showResult && result !== 'missed'" class="track-card__result track-card__result--inline" :class="`track-card__result--${result}`">
            <template v-if="result === 'perfect'">★ {{ __('Perfect!') }}</template>
            <template v-else>{{ __(':found/:total found', { found: foundCount, total: track.answers?.length ?? 0 }) }}</template>
          </span>
        </span>

        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 text-white/60 transition-transform duration-200" :class="{ 'rotate-180': expanded }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
        </svg>
      </button>

      <div v-if="user" class="shrink-0">
        <TrackVoteActions :track="track" :room-id="roomId" variant="mobile" />
      </div>
    </div>

    <div v-if="expanded" class="border-t border-white/10 px-2 pb-2 pt-1.5">
      <TrackAnswerList :answers="track.answers" :found="found" :show-result="showResult" compact />
    </div>
  </li>
</template>
