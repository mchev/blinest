<script setup>
import { onMounted, ref } from 'vue'
import { useHolidaySnow } from '@/composables/useHolidaySnow'

const FLAKE_COUNT = 28

const { isSnowing } = useHolidaySnow()

const isMounted = ref(false)
const flakes = ref([])

const randomBetween = (min, max) => min + Math.random() * (max - min)

onMounted(() => {
  flakes.value = Array.from({ length: FLAKE_COUNT }, (_, index) => {
    const duration = randomBetween(12, 24)

    return {
      id: index,
      style: {
        '--flake-x': `${randomBetween(0, 100)}vw`,
        '--flake-size': `${randomBetween(2, 5).toFixed(1)}px`,
        '--flake-drift': `${randomBetween(-50, 50).toFixed(0)}px`,
        '--flake-opacity': randomBetween(0.25, 0.7).toFixed(2),
        '--flake-duration': `${duration.toFixed(1)}s`,
        // Negative delay so the sky is already full when the page appears.
        '--flake-delay': `${(-randomBetween(0, duration)).toFixed(1)}s`,
      },
    }
  })

  isMounted.value = true
})
</script>

<template>
  <Teleport v-if="isMounted" to="body">
    <div v-show="isSnowing" class="holiday-snow" aria-hidden="true">
      <span v-for="flake in flakes" :key="flake.id" class="holiday-snow__flake" :style="flake.style" />
    </div>
  </Teleport>
</template>
