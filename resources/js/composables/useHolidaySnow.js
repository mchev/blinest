import { ref } from 'vue'

const STORAGE_KEY = 'blinest:holiday-snow'

const isSnowing = ref(true)
let hydrated = false

/**
 * Shared on/off state for the holiday snowfall, remembered per browser.
 * Players can always stop the animation (WCAG 2.2.2 Pause, Stop, Hide).
 */
export function useHolidaySnow() {
  if (!hydrated && typeof window !== 'undefined') {
    hydrated = true

    try {
      isSnowing.value = window.localStorage.getItem(STORAGE_KEY) !== 'off'
    } catch {
      isSnowing.value = true
    }
  }

  const toggleSnow = () => {
    isSnowing.value = !isSnowing.value

    try {
      window.localStorage.setItem(STORAGE_KEY, isSnowing.value ? 'on' : 'off')
    } catch {
      // Storage unavailable (private mode): the choice lasts for this visit only.
    }
  }

  return { isSnowing, toggleSnow }
}
