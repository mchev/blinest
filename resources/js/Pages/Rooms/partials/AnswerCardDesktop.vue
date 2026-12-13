<script setup>
import { computed } from 'vue'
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

const levelLabel = computed(() => (props.showLevel ? playerLevelLabel(props.track.level) : null))
const result = computed(() => trackResult(props.track, props.found))
const foundCount = computed(() => (props.track.answers ?? []).filter((answer) => props.found[answer.id]).length)
</script>

<template>
  <li class="track-card" :class="[showResult ? `track-card--${result}` : null, { 'track-card--fresh': isFresh, 'track-card--latest': isLatest }]" role="listitem">
    <div class="track-card__disc-wrap">
      <div class="track-card__disc" aria-hidden="true">
        <img v-if="track.artwork_url" :src="track.artwork_url" alt="" class="track-card__artwork" loading="lazy" />
        <span class="track-card__disc-hole"></span>
      </div>
      <span v-if="number" class="track-card__number">#{{ number }}</span>
    </div>

    <div class="track-card__body">
      <span v-if="levelLabel" class="track-card__level" :title="__('Track level')">{{ __(levelLabel) }}</span>
      <p v-if="showResult && result !== 'missed'" class="track-card__result" :class="`track-card__result--${result}`">
        <template v-if="result === 'perfect'">★ {{ __('Perfect!') }}</template>
        <template v-else>{{ __(':found/:total found', { found: foundCount, total: track.answers?.length ?? 0 }) }}</template>
      </p>
      <TrackAnswerList :answers="track.answers" :found="found" :show-result="showResult" />
    </div>

    <div class="track-card__votes">
      <TrackVoteActions v-if="user" :track="track" :room-id="roomId" variant="desktop" />
    </div>
  </li>
</template>
