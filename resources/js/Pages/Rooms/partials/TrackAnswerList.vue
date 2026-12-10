<script setup>
defineProps({
  answers: {
    type: Array,
    default: () => [],
  },
  /** The player's found answers of this track, by answer id: { time, speedBonus, order } */
  found: {
    type: Object,
    default: () => ({}),
  },
  showResult: {
    type: Boolean,
    default: true,
  },
  compact: {
    type: Boolean,
    default: false,
  },
})

const formatTime = (seconds) => `${Number(seconds).toLocaleString(undefined, { minimumFractionDigits: 1, maximumFractionDigits: 1 })} s`
</script>

<template>
  <ul class="track-answers" :class="{ 'track-answers--compact': compact }" role="list">
    <li v-for="(answer, index) in answers" :key="answer.id" class="track-answer" :class="showResult ? (found[answer.id] ? 'track-answer--found' : 'track-answer--missed') : 'track-answer--neutral'" :style="{ '--answer-index': index }" role="listitem">
      <span v-if="showResult" class="track-answer__status" aria-hidden="true">
        <svg v-if="found[answer.id]" viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3">
          <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
        </svg>
        <span v-else class="h-1.5 w-1.5 rounded-full bg-current"></span>
      </span>
      <span class="track-answer__type">{{ __(answer.type?.name ?? answer.type_name ?? '') }}</span>
      <span class="track-answer__value">{{ answer.value }}</span>
      <span v-if="showResult && found[answer.id]" class="track-answer__meta">
        <span v-if="found[answer.id].speedBonus" class="track-answer__bonus" :title="__('Speed bonus')">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-3 w-3" aria-hidden="true">
            <path fill-rule="evenodd" d="M13.5 4.938a7 7 0 11-9.006 1.737c.202-.257.59-.218.793.039.278.352.594.672.943.954.332.269.786-.049.773-.476a5.977 5.977 0 01.572-2.759 6.026 6.026 0 012.486-2.665c.247-.14.55-.016.677.238A6.967 6.967 0 0013.5 4.938zM14 12a4 4 0 01-4 4c-1.913 0-3.52-1.398-3.91-3.182-.093-.429.44-.643.814-.413a4.043 4.043 0 001.601.564c.303.038.531-.24.51-.544a5.975 5.975 0 011.315-4.192.447.447 0 01.431-.16A4.001 4.001 0 0114 12z" clip-rule="evenodd" />
          </svg>
          <span class="sr-only">{{ __('Speed bonus') }}</span>
        </span>
        <span v-if="found[answer.id].order && found[answer.id].order < 4" class="track-answer__order" :class="`track-answer__order--${found[answer.id].order}`">{{ found[answer.id].order }}</span>
        <span v-if="found[answer.id].time !== null && found[answer.id].time !== undefined && !compact" class="track-answer__time">{{ formatTime(found[answer.id].time) }}</span>
      </span>
      <span v-if="showResult" class="sr-only">{{ found[answer.id] ? __('Found') : __('Not found') }}</span>
    </li>
  </ul>
</template>
