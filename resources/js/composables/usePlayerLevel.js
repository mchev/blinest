import { computed, ref } from 'vue'
import { usePage } from '@inertiajs/vue3'
import axios from 'axios'

/** The four player levels, as App\Enums\PlayerLevel, with the assists each one gets (config/player_levels.php). */
export const PLAYER_LEVELS = [
  { value: 0, label: 'Easy', assists: 'Hint, first letters or multiple choice' },
  { value: 1, label: 'Medium', assists: 'Hint, first letters' },
  { value: 2, label: 'Hard', assists: 'Hint, then the main answer’s first letters' },
  { value: 3, label: 'Expert', assists: 'No assist' },
]

export const playerLevelLabel = (value) => PLAYER_LEVELS.find((level) => level.value === Number(value))?.label ?? null

/**
 * The signed-in player's level (one for the whole account), saved at once and shown before the server answers.
 */
export function usePlayerLevel() {
  const page = usePage()
  const saving = ref(false)

  const current = computed(() => page.props.auth.user?.player_level ?? 1)

  const choose = async (value) => {
    if (saving.value || !page.props.auth.user || value === current.value) {
      return false
    }

    const previous = current.value
    page.props.auth.user.player_level = value
    saving.value = true

    try {
      await axios.put('/player-level', { player_level: value })

      return true
    } catch {
      page.props.auth.user.player_level = previous

      return false
    } finally {
      saving.value = false
    }
  }

  return { current, saving, choose }
}
