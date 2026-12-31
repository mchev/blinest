<script setup>
import { onMounted, ref } from 'vue'
import { useHolidaySnow } from '@/composables/useHolidaySnow'

const CONFETTI_COUNT = 24

// Mostly gold, with a few touches of the other joyful accents.
const COLORS = ['gold', 'gold', 'gold', 'coral', 'mint', 'violet']

// Same on/off choice as the snow: whoever stopped one does not want the other.
const { isSnowing } = useHolidaySnow()

const isMounted = ref(false)
const confetti = ref([])

const randomBetween = (min, max) => min + Math.random() * (max - min)

onMounted(() => {
  confetti.value = Array.from({ length: CONFETTI_COUNT }, (_, index) => {
    const duration = randomBetween(14, 26)

    return {
      id: index,
      style: {
        '--flake-x': `${randomBetween(0, 100)}vw`,
        '--flake-size': `${randomBetween(4, 7).toFixed(1)}px`,
        '--flake-drift': `${randomBetween(-70, 70).toFixed(0)}px`,
        '--flake-opacity': randomBetween(0.3, 0.65).toFixed(2),
        '--flake-duration': `${duration.toFixed(1)}s`,
        // Negative delay so the sky is already full when the page appears.
        '--flake-delay': `${(-randomBetween(0, duration)).toFixed(1)}s`,
        '--confetti-color': `var(--color-joy-${COLORS[index % COLORS.length]})`,
        '--confetti-spin': `${randomBetween(720, 1800).toFixed(0)}deg`,
      },
    }
  })

  isMounted.value = true
})
</script>

<template>
  <Teleport v-if="isMounted" to="body">
    <div v-show="isSnowing" class="holiday-snow" aria-hidden="true">
      <span v-for="piece in confetti" :key="piece.id" class="holiday-confetti__piece" :style="piece.style" />
    </div>
  </Teleport>
</template>
