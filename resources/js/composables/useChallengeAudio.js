import { ref } from 'vue'

const MUTE_STORAGE_KEY = 'blinest:challenge-muted'
const SILENT_WAV = 'data:audio/wav;base64,UklGRiQAAABXQVZFZm10IBAAAAABAAEAQB8AAEAfAAABAAgAZGF0YQAAAAA='

let audio = null
const isPlaying = ref(false)
const isMuted = ref(typeof window !== 'undefined' && window.localStorage?.getItem(MUTE_STORAGE_KEY) === '1')
const isBlocked = ref(false)

function element() {
  if (audio || typeof window === 'undefined') {
    return audio
  }

  audio = new Audio()
  audio.preload = 'auto'
  audio.muted = isMuted.value
  audio.addEventListener('play', () => (isPlaying.value = true))
  audio.addEventListener('pause', () => (isPlaying.value = false))
  audio.addEventListener('ended', () => (isPlaying.value = false))

  return audio
}

/**
 * One audio element shared by every question: unlocking it inside a click
 * lets later excerpts start without a new gesture (iOS Safari).
 */
export function useChallengeAudio() {
  function unlock() {
    const player = element()
    if (!player) return
    player.src = SILENT_WAV
    player.play().catch(() => {})
  }

  async function play(url) {
    const player = element()
    if (!player || !url) return
    isBlocked.value = false
    player.src = url
    player.currentTime = 0
    try {
      await player.play()
    } catch {
      isBlocked.value = true
    }
  }

  function toggle() {
    const player = element()
    if (!player?.src) return
    if (player.paused) {
      isBlocked.value = false
      player.play().catch(() => (isBlocked.value = true))
    } else {
      player.pause()
    }
  }

  function stop() {
    const player = element()
    if (!player) return
    player.pause()
  }

  function toggleMute() {
    isMuted.value = !isMuted.value
    window.localStorage?.setItem(MUTE_STORAGE_KEY, isMuted.value ? '1' : '0')
    if (audio) audio.muted = isMuted.value
  }

  return { isPlaying, isMuted, isBlocked, unlock, play, toggle, stop, toggleMute }
}
