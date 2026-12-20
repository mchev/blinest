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
 * The signed-in player's level in a room (the one chosen for it, otherwise their account level),
 * saved at once and shown before the server answers.
 *
 * @param {() => number|null} roomId the room, or nothing for the account level
 */
export function usePlayerLevel(roomId = () => null) {
  const page = usePage()
  const saving = ref(false)

  const levelIn = (user, room) => (room != null ? user?.room_player_levels?.[room] : undefined) ?? user?.player_level ?? 1

  const current = computed(() => levelIn(page.props.auth.user, roomId()))

  const choose = async (value) => {
    const user = page.props.auth.user
    const room = roomId()

    if (saving.value || !user || value === current.value) {
      return false
    }

    const previous = { level: user.player_level, roomLevels: user.room_player_levels }
    if (room == null) {
      user.player_level = value
    } else {
      user.room_player_levels = { ...(Array.isArray(user.room_player_levels) ? {} : user.room_player_levels), [room]: value }
    }
    saving.value = true

    try {
      await axios.put('/player-level', { player_level: value, room_id: room })

      return true
    } catch {
      user.player_level = previous.level
      user.room_player_levels = previous.roomLevels

      return false
    } finally {
      saving.value = false
    }
  }

  return { current, saving, choose, levelIn }
}
