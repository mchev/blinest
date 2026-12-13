<script setup>
import { PLAYER_LEVELS, usePlayerLevel } from '@/composables/usePlayerLevel'

/**
 * The level a player plays with in the rooms with player levels (one level for the whole account).
 */
defineProps({
  /** Two columns instead of one row */
  grid: {
    type: Boolean,
    default: false,
  },
})

const { current, saving, choose } = usePlayerLevel()
</script>

<template>
  <div role="radiogroup" :aria-label="__('Your level')" class="gap-1.5" :class="grid ? 'grid grid-cols-2' : 'flex flex-wrap'">
    <button v-for="level in PLAYER_LEVELS" :key="level.value" type="button" role="radio" :aria-checked="current === level.value" class="rounded-md border px-3 py-1 text-sm font-semibold transition-colors" :class="current === level.value ? 'border-brand-accent bg-brand-accent/20 text-white' : 'border-white/15 bg-white/5 text-white/70 hover:border-white/30 hover:text-white'" :disabled="saving" @click="choose(level.value)">
      {{ __(level.label) }}
    </button>
  </div>
</template>
