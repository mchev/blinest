import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

/**
 * Live "hh:mm:ss" countdown to an ISO date; calls onElapsed once when it reaches zero.
 */
export function useCountdown(targetIso, onElapsed = null) {
  const now = ref(Date.now())
  let timer = null
  let hasElapsed = false

  const remainingMs = computed(() => Math.max(0, new Date(targetIso()).getTime() - now.value))

  const label = computed(() => {
    const totalSeconds = Math.floor(remainingMs.value / 1000)
    const hours = Math.floor(totalSeconds / 3600)
    const minutes = Math.floor((totalSeconds % 3600) / 60)
    const seconds = totalSeconds % 60

    return [hours, minutes, seconds].map((part) => String(part).padStart(2, '0')).join(':')
  })

  onMounted(() => {
    timer = window.setInterval(() => {
      now.value = Date.now()
      if (remainingMs.value === 0 && !hasElapsed) {
        hasElapsed = true
        onElapsed?.()
      }
    }, 1000)
  })

  onBeforeUnmount(() => window.clearInterval(timer))

  return { label, remainingMs }
}
