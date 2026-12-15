<script setup>
import { ref, onMounted, computed, onBeforeUnmount, watch } from 'vue'
import axios from 'axios'
import UserGestureModal from '@/Components/UserGestureModal.vue'
import { localTrackStart, serverTimeToLocal, syncServerClock, syncServerClockIfStale } from '@/serverClock'
import { usePlayerLevelTrack } from '@/composables/usePlayerLevelTrack'
import { useTranslate } from '@/composables/useTranslate'
import Tooltip from '@/Components/Tooltip.vue'
import RoomCountdown from './RoomCountdown.vue'

const __ = useTranslate()

const props = defineProps({
  room: {
    type: Object,
    required: true,
    validator: (room) => room.track_duration && room.pause_between_tracks,
  },
  channel: {
    type: String,
    required: true,
  },
  initialTrack: {
    type: Object,
    default: null,
  },
  initialStartTime: {
    type: Number,
    default: 0,
  },
  initialRound: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['track:played', 'track:started', 'track:ended', 'track:paused', 'track:stopped', 'track:currentTime'])

// Core player state
const audio = ref(new Audio())
const track = ref(null)
const loading = ref(true)
const isPlaying = ref(false)
const error = ref(null)
const percent = ref(0)
const usersWithAllAnswers = ref([])
/** Local instant the current wait ends (next track, next game), null when unknown */
const countdownTargetMs = ref(null)
/** What the player is waiting for: the next track of the round, the first one, the last one, or the next game. */
const upcoming = ref({ kind: 'idle', number: null, total: null })
const countdowning = ref(false)
const waitingForNextTrack = ref(false)
const currentTime = ref(0)
const pendingStartTime = ref(0) // Store startTime to apply after audio loads
const hasHandledInitialTrack = ref(false) // Flag to prevent double playback
const userGestureModal = ref(null) // Reference to UserGestureModal
let playerChannel = null // Store channel reference to prevent multiple listeners

// YouTube specific state
const youtubePlayer = ref(null)
const isYoutubeTrack = computed(() => track.value?.provider === 'youtube')
const windowYTScriptLoaded = ref(false)

// Device detection
const isIOS = computed(() => /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream)

// Intervals/timers refs for cleanup
const countdownInterval = ref(null)
const progressInterval = ref(null)
const preloadedTrackId = ref(null)
const preloadedAudioUrl = ref(null)
const roundState = ref(props.initialRound)

/** Rooms with player levels: where scoring stops for this player, and when each assist shows. */
const { state: levelTrack } = usePlayerLevelTrack()
/** The hint, or the first letters of one of the room's assisted answers (its type: Artist, Movie…). */
const assistLabel = (step) => (step.kind === 'hint' ? __('Hint') : __(':type: first letters', { type: __(step.type ?? '') }))
/** Short mark on the progress bar: "?" for the hint, else the initial of the answer type, in the player's language. */
const assistIcon = (step) => (step.kind === 'hint' ? '?' : (__(step.type ?? '').charAt(0) || '·').toLocaleUpperCase())
const trackDurationSeconds = computed(() => parseInt(props.room.track_duration) || 0)
/** The share of the track that earns the speed bonus (RoundAnswerRecorder::SPEED_BONUS_SHARE). */
const SPEED_BONUS_PERCENT = 18
const ENDING_SECONDS = 5
const secondsLeft = computed(() => Math.max(0, Math.ceil(trackDurationSeconds.value - currentTime.value)))
/** The last seconds of a track: the bar warns that time is running out. */
const isEnding = computed(() => Boolean(track.value) && percent.value > 0 && percent.value < 100 && secondsLeft.value <= ENDING_SECONDS)
const assistMarks = computed(() => (trackDurationSeconds.value ? levelTrack.schedule.map((step) => ({ kind: step.kind, label: assistLabel(step), icon: assistIcon(step), left: Math.min(100, (step.at / trackDurationSeconds.value) * 100) })) : []))

// --- Synchronised start: every player starts the track at the same server instant ---

/** Below this gap, seeking would only cause an audible glitch. */
const SYNC_SEEK_THRESHOLD_SECONDS = 0.35
/** A playing track this far from the shared clock is re-aligned (e.g. after a reconnection). */
const RESYNC_DRIFT_SECONDS = 1

let trackStartLocalMs = null
let startTimer = null
let isStartDeferredByPause = false

const elapsedSinceTrackStart = () => (trackStartLocalMs === null ? 0 : Math.max(0, (Date.now() - trackStartLocalMs) / 1000))

/** Where playback should be right now: the shared clock when known, else the requested start. */
const targetPlaybackTime = () => (trackStartLocalMs !== null ? elapsedSinceTrackStart() : pendingStartTime.value)

const clearScheduledStart = () => {
  clearTimeout(startTimer)
  startTimer = null
}

const beginPlayback = () => {
  startTimer = null
  isStartDeferredByPause = false
  clearInterval(countdownInterval.value)
  countdowning.value = false
  emit('track:started', track.value)
  play(elapsedSinceTrackStart())
}

/**
 * Start `track.value` at a local instant: wait for it while loading the audio, or catch up when late.
 *
 * @param {number} startLocalMs
 */
const startTrackAt = (startLocalMs) => {
  clearScheduledStart()
  trackStartLocalMs = startLocalMs

  const delay = startLocalMs - Date.now()

  if (delay <= 40) {
    beginPlayback()

    return
  }

  waitingForNextTrack.value = true
  upcoming.value = upcomingTrack(Number(roundState.value?.current) || 1, roundState.value?.tracks?.length ?? null)
  startCountdownTo(startLocalMs)

  // The audio loads during the wait, so the first note plays on time.
  if (!isYoutubeTrack.value && track.value?.audio && preloadedTrackId.value !== track.value.id) {
    preloadNextTrack(track.value.audio, track.value.id)
  }

  startTimer = setTimeout(beginPlayback, delay)
}

const onVisibilityChange = () => {
  if (!document.hidden) {
    syncServerClockIfStale()
  }
}

/** Between tracks or games: what is coming, then a word for the last seconds and for a late start. */
const countdownMessages = computed(() => {
  const { kind, number, total } = upcoming.value

  if (kind === 'ended') {
    return { message: __('Track over'), finalMessage: null, waitingMessage: __('Track over') }
  }
  if (kind === 'idle') {
    return { message: __('Waiting for the game to start'), finalMessage: null, waitingMessage: __('Waiting for the game to start') }
  }
  if (kind === 'nextGame') {
    return { message: __('Next game'), finalMessage: __('Get ready…'), waitingMessage: props.room.is_autostart ? __('The next game is starting…') : __('Game over') }
  }

  const message = kind === 'first' ? __('The game starts') : kind === 'last' ? __('Last track') : total ? __('Track :number of :total', { number, total }) : __('Next track')

  return { message, finalMessage: __('Listen up…'), waitingMessage: __('Here it comes…') }
})

// While the audio loads: a turntable getting ready rather than a plain "Loading".
const LOADING_STEPS = ['Placing the record on the turntable…', 'Switching to 45 RPM…', 'Lowering the needle…', 'Here it comes!']
const LOADING_STEP_DURATION_MS = 900
const loadingStep = ref(0)
let loadingStepTimer = null

const stopLoadingSteps = () => {
  clearInterval(loadingStepTimer)
  loadingStepTimer = null
}

watch(
  () => loading.value && !countdowning.value && !waitingForNextTrack.value && !error.value,
  (isLoading) => {
    stopLoadingSteps()
    loadingStep.value = 0

    if (isLoading) {
      loadingStepTimer = setInterval(() => {
        loadingStep.value = (loadingStep.value + 1) % LOADING_STEPS.length
      }, LOADING_STEP_DURATION_MS)
    }
  },
)

// Volume handling
const volume = ref(parseFloat(localStorage.getItem('volume') || '1'))
watch(volume, (newVolume) => {
  audio.value.volume = newVolume
  if (youtubePlayer.value) {
    youtubePlayer.value.setVolume(newVolume * 100)
  }
  localStorage.setItem('volume', newVolume.toString())
})

const triggerUserGesture = async () => {
  try {
    // Preserve the startTime if we're joining mid-track
    const preservedTime = targetPlaybackTime() > SYNC_SEEK_THRESHOLD_SECONDS ? targetPlaybackTime() : 0
    await audio.value.play()
    audio.value.pause()
    // Only reset to 0 if we don't have a startTime to preserve
    audio.value.currentTime = preservedTime
    if (preservedTime > 0) {
      currentTime.value = preservedTime
      const calculatedPercent = (100 / props.room.track_duration) * (preservedTime + 0.25)
      percent.value = Math.min(100, Math.round(calculatedPercent))
    }
    // Now that we have user interaction, try to play again
    if (isPlaying.value && track.value) {
      await audio.value.play()
    }
  } catch (error) {
    console.error('Error during user gesture:', error)
  }
}

const initializeAudio = () => {
  audio.value.muted = true
  audio.value.volume = volume.value

  if (!window.YT && !windowYTScriptLoaded.value) {
    loadYouTubeAPI()
  }
}

const loadYouTubeAPI = () => {
  windowYTScriptLoaded.value = true
  const tag = document.createElement('script')
  tag.src = 'https://www.youtube.com/iframe_api'
  const firstScriptTag = document.getElementsByTagName('script')[0]
  firstScriptTag.parentNode.insertBefore(tag, firstScriptTag)
}

const getYoutubeVideoId = (url) => {
  if (!url) return null
  try {
    if (url.includes('youtube.com')) {
      const urlParams = new URLSearchParams(new URL(url).search)
      return urlParams.get('v')
    } else if (url.includes('youtu.be')) {
      return new URL(url).pathname.substring(1)
    }
    return url // Assume direct video ID
  } catch {
    return null
  }
}

const cleanupYoutubePlayer = () => {
  if (youtubePlayer.value) {
    youtubePlayer.value.destroy()
    youtubePlayer.value = null
  }
}

const initYoutubePlayer = (videoId, startTime = 0) => {
  cleanupYoutubePlayer()

  const player = new YT.Player('youtube-player', {
    height: '0',
    width: '0',
    videoId,
    playerVars: {
      autoplay: 1,
      controls: 0,
      disablekb: 1,
      origin: window.location.origin,
    },
    events: {
      onReady: (event) => {
        youtubePlayer.value = event.target
        youtubePlayer.value.setVolume(volume.value * 100)
        // The iframe takes a while to load: catch up with the shared clock rather than the requested start.
        const liveStartTime = trackStartLocalMs !== null ? elapsedSinceTrackStart() : startTime
        if (liveStartTime > SYNC_SEEK_THRESHOLD_SECONDS) {
          youtubePlayer.value.seekTo(liveStartTime, true)
          currentTime.value = liveStartTime
          const calculatedPercent = (100 / props.room.track_duration) * (liveStartTime + 0.25)
          percent.value = Math.min(100, Math.round(calculatedPercent))
        }
        loading.value = false
        startYoutubeProgress()
      },
      onStateChange: (event) => {
        if (event.data === YT.PlayerState.ENDED) {
          handleAudioEnded()
        } else if (event.data === YT.PlayerState.PLAYING) {
          isPlaying.value = true
        } else if (event.data === YT.PlayerState.PAUSED) {
          isPlaying.value = false
        }
      },
      onError: (event) => {
        const errorMessages = {
          2: 'Invalid YouTube video ID',
          5: 'HTML5 player error',
          100: 'Video not found',
          101: 'Video playback not allowed',
          150: 'Video playback not allowed',
        }
        const errorCode = event.data
        const videoUrl = track.value?.preview_url
        const trackProvider = track.value?.provider

        error.value = `YouTube Error (${errorCode}): ${errorMessages[errorCode] || 'Unknown error'}
          Details:
          - Video ID: ${videoId}
          - Video URL: ${videoUrl}
          - Provider: ${trackProvider}
          - Browser: ${navigator.userAgent}
          ${
            errorCode === 5
              ? `
          Possible causes:
          - Browser doesn't support HTML5 video
          - YouTube player failed to initialize
          - Network connectivity issues
          `
              : ''
          }`
        loading.value = false
        isPlaying.value = false
      },
    },
  })
}

const play = async (startTime = 0) => {
  if (isPlaying.value) await stop()

  // Clear waitingForNextTrack when we start playing
  waitingForNextTrack.value = false

  loading.value = true
  error.value = null
  isPlaying.value = true
  pendingStartTime.value = startTime
  currentTime.value = startTime

  // Initialize percent based on startTime if joining mid-track
  if (startTime > 0) {
    const calculatedPercent = (100 / props.room.track_duration) * (startTime + 0.25)
    percent.value = Math.min(100, Math.round(calculatedPercent))
  } else {
    percent.value = 0
  }

  if (isYoutubeTrack.value) {
    const videoId = getYoutubeVideoId(track.value?.preview_url)
    if (!videoId) {
      error.value = 'Invalid YouTube URL'
      loading.value = false
      isPlaying.value = false
      return
    }

    if (window.YT?.Player) {
      initYoutubePlayer(videoId, startTime)
    } else {
      window.onYouTubeIframeAPIReady = () => initYoutubePlayer(videoId, startTime)
    }
    return
  }

  try {
    const audioUrl = track.value?.audio

    if (!audioUrl) {
      error.value = 'Missing audio URL'
      loading.value = false
      isPlaying.value = false
      return
    }

    addAudioEventListeners()

    const canReusePreload = preloadedTrackId.value === track.value.id && audio.value.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA && !isYoutubeTrack.value

    if (canReusePreload) {
      audio.value.muted = false
      audio.value.volume = volume.value

      const liveStartTime = targetPlaybackTime()
      if (liveStartTime > SYNC_SEEK_THRESHOLD_SECONDS) {
        try {
          audio.value.currentTime = liveStartTime
          currentTime.value = liveStartTime
        } catch (e) {
          // handleCanPlayThrough may apply startTime
        }
      }

      try {
        await audio.value.play()
        loading.value = false
        clearPreloadState()
        emit('track:played', track.value)
        return
      } catch (e) {
        clearPreloadState()
        // Fall through to full reload
      }
    }

    clearPreloadState()

    audio.value.src = audioUrl
    audio.value.crossOrigin = 'anonymous'
    audio.value.muted = false
    audio.value.volume = volume.value

    audio.value.load()

    // If we have a startTime, also try to set it early (but handleCanPlayThrough is the main handler)
    if (startTime > 0) {
      // Try to set it as soon as metadata is available
      const trySetStartTime = () => {
        if (audio.value.readyState >= 1) {
          // HAVE_METADATA
          try {
            audio.value.currentTime = startTime
            currentTime.value = startTime
          } catch (e) {
            // Ignore - handleCanPlayThrough will handle it
          }
        }
      }
      audio.value.addEventListener('loadedmetadata', trySetStartTime, { once: true })
    }
  } catch (e) {
    error.value = `Error loading audio: ${e.message}`
    loading.value = false
    isPlaying.value = false
  }
}

const setupEventListeners = () => {
  window.addEventListener('volume-localstorage-changed', handleVolumeChange)

  // Clean up existing listeners to prevent duplicates
  if (playerChannel) {
    playerChannel.stopListening('TrackPlayed')
    playerChannel.stopListening('TrackEnded')
    playerChannel.stopListening('TrackPaused')
    playerChannel.stopListening('TrackResumed')
    playerChannel.stopListening('UserHasFoundAllTheAnswers')
  }

  // Presence channel (same as Show.vue) so we receive TrackPlayed / TrackEnded
  playerChannel = Echo.join(props.channel)
  playerChannel
    .listen('TrackPlayed', handleTrackPlayed)
    .listen('TrackEnded', handleTrackEnded)
    .listen('TrackPaused', pause)
    .listen('TrackResumed', resume)
    .listen('UserHasFoundAllTheAnswers', handleUserFoundAllAnswers)
    .error((error) => {
      console.error('Echo channel error:', error)
    })
}

const cleanup = () => {
  clearScheduledStart()
  stopLoadingSteps()
  stop()

  // Clean up Echo listeners only (do not Echo.leave - Show.vue owns the presence subscription)
  if (playerChannel) {
    playerChannel.stopListening('TrackPlayed')
    playerChannel.stopListening('TrackEnded')
    playerChannel.stopListening('TrackPaused')
    playerChannel.stopListening('TrackResumed')
    playerChannel.stopListening('UserHasFoundAllTheAnswers')
    playerChannel = null
  }

  window.removeEventListener('volume-localstorage-changed', handleVolumeChange)
  document.removeEventListener('visibilitychange', onVisibilityChange)
  removeAudioEventListeners()
  clearInterval(countdownInterval.value)
  clearInterval(progressInterval.value)
}

const handleVolumeChange = (event) => {
  volume.value = event.detail.volume
}

const handleTrackPlayed = (e) => {
  const receivedAt = Date.now()

  // Prevent playing the same track multiple times
  if (track.value && track.value.id === e.track.id && (isPlaying.value || startTimer)) {
    return
  }
  track.value = e.track
  if (e.round) {
    roundState.value = e.round
  }
  waitingForNextTrack.value = false
  countdowning.value = false
  clearInterval(countdownInterval.value)

  // Enregistrer que le joueur a écouté cette track (même sans trouver de réponse)
  if (e.round && e.round.id && e.track && e.track.id) {
    axios.post(`/rounds/${e.round.id}/tracks/${e.track.id}/listened`).catch(() => {
      // Ignorer les erreurs silencieusement (peut arriver si le round est terminé)
    })
  }

  startTrackAt(
    localTrackStart({
      startsAt: e.starts_at ?? e.round?.current_track_started_at ?? null,
      startsInMs: e.starts_in_ms ?? 0,
      receivedAt,
    }),
  )
}

const clearPreloadState = () => {
  preloadedTrackId.value = null
  preloadedAudioUrl.value = null
}

const preloadNextTrack = (audioUrl, trackId) => {
  if (!audioUrl || !trackId || preloadedTrackId.value === trackId) {
    return
  }

  preloadedTrackId.value = trackId
  preloadedAudioUrl.value = audioUrl

  removeAudioEventListeners()
  audio.value.pause()
  audio.value.muted = true
  audio.value.preload = 'auto'
  audio.value.crossOrigin = 'anonymous'
  audio.value.src = audioUrl
  audio.value.load()
}

const handleTrackEnded = (e) => {
  clearScheduledStart()
  trackStartLocalMs = null
  usersWithAllAnswers.value = []
  stop()
  waitingForNextTrack.value = true

  const nextAudioUrl = e?.next_track_audio_url || e?.next_track_preview_url

  if (nextAudioUrl && e?.next_track_id) {
    preloadNextTrack(nextAudioUrl, e.next_track_id)
  }

  const round = e?.round ?? roundState.value
  const total = round?.tracks?.length ?? null
  const isLastTrack = !e?.next_track_at && total !== null && Number(round?.current) >= total

  if (isLastTrack) {
    // The game is over: the next one starts after the pause between games, if the room restarts on its own.
    upcoming.value = { kind: 'nextGame', number: null, total: null }
    startCountdownTo(serverTimeToLocal(e?.next_round_at) ?? (props.room.is_autostart ? Date.now() + (parseInt(props.room.pause_between_rounds, 10) || 0) * 1000 : null))

    return
  }

  upcoming.value = upcomingTrack((Number(round?.current) || 0) + 1, total)
  startCountdown(e?.next_track_at)
}

const handleUserFoundAllAnswers = (e) => {
  if (!usersWithAllAnswers.value.some((user) => user.id === e.user.id)) {
    usersWithAllAnswers.value.push(e.user)
  }
}

const addAudioEventListeners = () => {
  if (isYoutubeTrack.value) return

  const events = {
    error: handleAudioError,
    loadedmetadata: handleCanPlayThrough,
    loadeddata: handleCanPlayThrough,
    canplaythrough: handleCanPlayThrough,
    timeupdate: handleTimeUpdate,
    ended: handleAudioEnded,
  }

  Object.entries(events).forEach(([event, handler]) => {
    audio.value.addEventListener(event, handler)
  })
}

const removeAudioEventListeners = () => {
  const events = {
    error: handleAudioError,
    loadedmetadata: handleCanPlayThrough,
    loadeddata: handleCanPlayThrough,
    canplaythrough: handleCanPlayThrough,
    timeupdate: handleTimeUpdate,
    ended: handleAudioEnded,
  }

  Object.entries(events).forEach(([event, handler]) => {
    audio.value.removeEventListener(event, handler)
  })
}

const handleAudioError = () => {
  const errorMessages = {
    1: 'Fetching process aborted by user',
    2: 'Error occurred while downloading',
    3: 'Error occurred while decoding',
    4: 'Audio not supported',
  }

  const errorCode = audio.value.error.code
  const errorMessage = audio.value.error.message
  const trackUrl = track.value?.audio
  const trackProvider = track.value?.provider

  // If we get an invalid audio URL error (code 4), try to reload once
  if (errorCode === 4 && !audio.value.dataset.retried) {
    audio.value.dataset.retried = 'true'
    audio.value.load()
    return
  }

  error.value = `Audio Error (${errorCode}): ${errorMessages[errorCode] || errorMessage}
    ${
      errorCode === 4
        ? `
    Possible causes:
    - Unsupported audio format
    - Invalid audio URL: ${trackUrl}
    - Provider: ${trackProvider}
    - Browser: ${navigator.userAgent}
    `
        : ''
    }`

  isPlaying.value = false
  loading.value = false
}

const applyStartTime = () => {
  if (pendingStartTime.value > 0 && audio.value.readyState >= 2) {
    try {
      const timeDiff = Math.abs(audio.value.currentTime - pendingStartTime.value)
      if (timeDiff > 0.5) {
        audio.value.currentTime = pendingStartTime.value
        currentTime.value = pendingStartTime.value
        // Update percent based on current time
        const calculatedPercent = (100 / props.room.track_duration) * (pendingStartTime.value + 0.25)
        percent.value = Math.min(100, Math.round(calculatedPercent))
        return true
      }
    } catch (e) {
      console.warn('Could not set currentTime:', e)
    }
  }
  return false
}

const handleCanPlayThrough = async () => {
  if (waitingForNextTrack.value) return

  // This runs on several loading events: only seek when clearly off the shared clock, a seek is audible.
  const liveTarget = targetPlaybackTime()
  const isOffSchedule = Math.abs(audio.value.currentTime - liveTarget) > SYNC_SEEK_THRESHOLD_SECONDS
  const targetStartTime = isOffSchedule && liveTarget > SYNC_SEEK_THRESHOLD_SECONDS ? liveTarget : 0

  // Apply the start time BEFORE playing - this is critical
  if (targetStartTime > 0 && audio.value.readyState >= 2) {
    try {
      audio.value.currentTime = targetStartTime
      currentTime.value = targetStartTime
      const calculatedPercent = (100 / props.room.track_duration) * (targetStartTime + 0.25)
      percent.value = Math.min(100, Math.round(calculatedPercent))
    } catch (e) {
      console.warn('Could not set currentTime before play:', e)
    }
  }

  loading.value = false

  // For iOS, we need to pause and set time before playing
  if (isIOS.value && targetStartTime > 0) {
    audio.value.pause()
    try {
      audio.value.currentTime = targetStartTime
      currentTime.value = targetStartTime
    } catch (e) {
      console.warn('Player::handleCanPlayThrough - Could not set currentTime on iOS:', e)
    }
  }

  try {
    await audio.value.play()

    // CRITICAL: Verify and re-apply startTime AFTER play() - browsers often reset it
    if (targetStartTime > 0) {
      // Wait a tiny bit for the browser to settle, then check and fix
      setTimeout(() => {
        const actualTime = audio.value.currentTime
        const timeDiff = Math.abs(actualTime - targetStartTime)

        if (timeDiff > 0.2) {
          // If more than 200ms off, fix it
          try {
            audio.value.currentTime = targetStartTime
            currentTime.value = targetStartTime
            const calculatedPercent = (100 / props.room.track_duration) * (targetStartTime + 0.25)
            percent.value = Math.min(100, Math.round(calculatedPercent))
          } catch (e) {
            console.warn('Could not fix startTime:', e)
          }
        }

        // Clear pendingStartTime after we've applied it
        pendingStartTime.value = 0
      }, 50) // Small delay to let browser settle
    }
  } catch (error) {
    // If NotAllowedError, show user gesture modal
    if (error.name === 'NotAllowedError' && userGestureModal.value) {
      userGestureModal.value.showModal()
    }
    // If play failed, try to apply startTime when it succeeds
    if (targetStartTime > 0) {
      audio.value.addEventListener(
        'play',
        () => {
          // Playback may only resume much later (user gesture): catch up with the live position.
          const liveStartTime = targetPlaybackTime()
          try {
            audio.value.currentTime = liveStartTime
            currentTime.value = liveStartTime
            pendingStartTime.value = 0
          } catch (e) {
            console.warn('Could not apply startTime on play event:', e)
          }
        },
        { once: true },
      )
    }
  }
}

const handleTimeUpdate = () => {
  const time = isYoutubeTrack.value && youtubePlayer.value ? youtubePlayer.value.getCurrentTime() : audio.value.currentTime

  currentTime.value = time
  emit('track:currentTime', time)

  const calculatedPercent = (100 / props.room.track_duration) * (time + 0.25)
  percent.value = Math.min(100, Math.round(calculatedPercent))
}

const handleAudioEnded = () => {
  if (!waitingForNextTrack.value) {
    isPlaying.value = false
    loading.value = true
    // The audio may end a moment before the server ends the track: say so rather than look stuck.
    waitingForNextTrack.value = true
    countdownTargetMs.value = null
    upcoming.value = { kind: 'ended', number: null, total: null }
    emit('track:ended', track.value)
  }
}

const pause = () => {
  if (startTimer) {
    clearScheduledStart()
    isStartDeferredByPause = true
    clearInterval(countdownInterval.value)
    countdowning.value = false
  }

  if (isYoutubeTrack.value) {
    youtubePlayer.value?.pauseVideo()
  } else {
    audio.value.pause()
  }
  isPlaying.value = false
  emit('track:paused', track.value)
}

const resume = async () => {
  if (isStartDeferredByPause) {
    beginPlayback()

    return
  }

  if (isYoutubeTrack.value) {
    youtubePlayer.value?.playVideo()
  } else {
    try {
      await audio.value.play()
      isPlaying.value = true
    } catch (error) {
      console.error('Error resuming audio:', error)
    }
  }
}

const stop = async () => {
  isPlaying.value = false

  if (isYoutubeTrack.value) {
    cleanupYoutubePlayer()
  } else {
    audio.value.pause()
    audio.value.currentTime = 0
    removeAudioEventListeners()
  }

  waitingForNextTrack.value = true
  emit('track:stopped', track.value)
}

/**
 * @param {number} targetLocalMs local instant the countdown reaches zero
 */
const startCountdownTo = (targetLocalMs) => {
  clearInterval(countdownInterval.value)
  countdownTargetMs.value = targetLocalMs
  countdowning.value = targetLocalMs !== null && targetLocalMs > Date.now()

  if (countdowning.value) {
    // The display runs on its own; this only tells the rest of the player when the wait is over.
    countdownInterval.value = setInterval(() => {
      if (Date.now() >= targetLocalMs) {
        clearInterval(countdownInterval.value)
        countdowning.value = false
      }
    }, 250)
  }
}

/** The next track of a round, by its number: the first and the last one get their own message. */
const upcomingTrack = (number, total) => ({
  kind: number === 1 ? 'first' : total && number >= total ? 'last' : 'track',
  number,
  total,
})

const startCountdown = (nextTrackAt = null) => {
  const pauseSeconds = parseInt(props.room.pause_between_tracks, 10)
  const fallback = Date.now() + pauseSeconds * 1000
  const fromServerClock = serverTimeToLocal(nextTrackAt)

  // The device clock may be far off: only the synced server clock is trusted, and only within reason.
  startCountdownTo(fromServerClock !== null && Math.abs(fromServerClock - fallback) < 5000 ? fromServerClock : fallback)
}

const startYoutubeProgress = () => {
  clearInterval(progressInterval.value)

  progressInterval.value = setInterval(() => {
    if (isYoutubeTrack.value && youtubePlayer.value && isPlaying.value) {
      handleTimeUpdate()
    } else {
      clearInterval(progressInterval.value)
    }
  }, 100)
}

const markerPositionStyle = (user) => {
  const percent = Math.min(94, Math.max(6, (100 / props.room.track_duration) * (user.time ?? 0)))

  return {
    left: `${percent}%`,
  }
}

/**
 * Join a track that is already running (or about to start): align on the shared clock.
 *
 * @param {object} newTrack
 * @param {number} elapsedSeconds server-computed position, used when the clocks are not synced
 */
const joinTrackInProgress = (newTrack, elapsedSeconds) => {
  const startLocalMs = localTrackStart({
    startsAt: props.initialRound?.current_track_started_at ?? null,
    elapsedSeconds,
  })

  // The track is already over (pause between tracks, or a late next track): wait for the next one
  // rather than seeking past the end of the audio.
  if ((Date.now() - startLocalMs) / 1000 >= props.room.track_duration - 0.5) {
    waitingForNextTrack.value = true
    loading.value = false
    upcoming.value = upcomingTrack((Number(props.initialRound?.current) || 0) + 1, props.initialRound?.tracks?.length ?? null)

    return
  }

  track.value = newTrack
  loading.value = false
  waitingForNextTrack.value = false
  startTrackAt(startLocalMs)
}

// Tracks given after mount: joining mid-track, or a re-sync after a reconnection.
watch(
  () => [props.initialTrack, props.initialStartTime],
  ([newTrack, newStartTime]) => {
    // The initial values are handled by onMounted, once the audio element is ready.
    if (!hasHandledInitialTrack.value || !newTrack) {
      return
    }

    if (!track.value || track.value.id !== newTrack.id) {
      joinTrackInProgress(newTrack, newStartTime || 0)

      return
    }

    // Same track: only re-align when it clearly drifted, a seek is audible.
    const expectedStart = localTrackStart({ startsAt: props.initialRound?.current_track_started_at ?? null, elapsedSeconds: newStartTime || 0 })
    const expectedTime = (Date.now() - expectedStart) / 1000

    if (isPlaying.value && Math.abs(expectedTime - currentTime.value) > RESYNC_DRIFT_SECONDS) {
      trackStartLocalMs = expectedStart
      play(elapsedSinceTrackStart())
    }
  },
  { deep: true },
)

onMounted(() => {
  initializeAudio()
  setupEventListeners()
  document.addEventListener('visibilitychange', onVisibilityChange)
  syncServerClock()

  hasHandledInitialTrack.value = true

  if (props.initialTrack) {
    joinTrackInProgress(props.initialTrack, props.initialStartTime || 0)
  } else {
    waitingForNextTrack.value = true
    if (props.initialRound?.is_playing && !props.initialRound?.finished_at) {
      upcoming.value = upcomingTrack((Number(props.initialRound.current) || 0) + 1, props.initialRound.tracks?.length ?? null)
    }
  }
})

onBeforeUnmount(() => {
  cleanup()
  cleanupYoutubePlayer()
})
</script>

<template>
  <div id="youtube-player" class="hidden"></div>

  <div class="room-player-shell room-player-shell--mobile">
    <TransitionGroup name="user-answer" tag="ul" class="room-player__markers" :class="{ 'room-player__markers--empty': usersWithAllAnswers.length === 0 }">
      <li v-for="user in usersWithAllAnswers" :key="user.id" class="room-player__marker" :style="markerPositionStyle(user)" :title="user.name">
        <img v-if="user.photo" :src="user.photo" :alt="user.name" class="room-player__marker-avatar" />
        <span class="room-player__marker-name">{{ user.name }}</span>
        <div class="room-player__marker-tail" aria-hidden="true"></div>
      </li>
    </TransitionGroup>

    <div id="player" class="room-player">
      <div class="room-player__track relative overflow-hidden">
        <Transition name="room-phase">
          <!-- Error state -->
          <div v-if="error" key="error">
            <div class="flex h-auto w-full flex-col bg-brand-primary/10 p-3 text-white/90">
              <div class="mb-2 flex items-center">
                <svg xmlns="http://www.w3.org/2000/svg" class="mr-2 h-5 w-5 text-brand-primary" viewBox="0 0 20 20" fill="currentColor">
                  <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
                </svg>
                <span class="font-medium text-brand-primary-light">{{ error.split('\n')[0] }}</span>
              </div>
              <div class="whitespace-pre-line pl-7 text-sm text-white/70">
                {{ error.split('\n').slice(1).join('\n') }}
              </div>
            </div>
          </div>

          <!-- Waiting for the next track or game -->
          <RoomCountdown v-else-if="countdowning || waitingForNextTrack" key="countdown" :target-ms="countdownTargetMs" :message="countdownMessages.message" :final-message="countdownMessages.finalMessage" :waiting-message="countdownMessages.waitingMessage" />

          <!-- Loading state -->
          <div v-else-if="loading" key="loading">
            <div class="flex h-6 w-full items-center justify-center bg-brand-midnight/60">
              <div class="flex items-center space-x-2" role="status">
                <div class="h-4 w-4 animate-spin rounded-full border-2 border-brand-accent border-t-transparent" aria-hidden="true"></div>
                <Transition name="loading-step" mode="out-in">
                  <span :key="loadingStep" class="text-sm font-medium text-white/80">{{ __(LOADING_STEPS[loadingStep]) }}</span>
                </Transition>
              </div>
            </div>
          </div>

          <!-- Playing state -->
          <div v-else key="playing">
            <div class="room-progress" :class="{ 'room-progress--ending': isEnding }">
              <!-- Speed bonus: a good answer before this mark scores more -->
              <Tooltip :text="__('Speed bonus: answer before this mark')">
                <div class="room-progress__bonus" :class="{ 'room-progress__bonus--over': percent >= SPEED_BONUS_PERCENT }" :style="`width: ${SPEED_BONUS_PERCENT}%`">
                  <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="room-progress__bonus-icon" aria-hidden="true">
                    <path d="M11.983 1.907a.75.75 0 0 0-1.292-.657l-8.5 9.5A.75.75 0 0 0 2.75 12h6.572l-1.305 6.093a.75.75 0 0 0 1.292.657l8.5-9.5A.75.75 0 0 0 17.25 8h-6.572l1.305-6.093Z" />
                  </svg>
                  <span class="sr-only">{{ __('Speed bonus: answer before this mark') }}</span>
                </div>
              </Tooltip>

              <div class="room-progress__fill" :class="{ 'room-progress__fill--bonus': percent < SPEED_BONUS_PERCENT }" :style="`width: ${percent}%`">
                <div class="absolute inset-0 opacity-10">
                  <div class="shine-wave"></div>
                </div>
              </div>
              <span class="room-progress__playhead" :style="`left: ${percent}%`" aria-hidden="true"></span>

              <!-- Player levels: when each assist shows -->
              <Tooltip v-for="mark in assistMarks" :key="mark.kind" :text="mark.label">
                <span class="room-player__assist" :class="{ 'room-player__assist--reached': percent >= mark.left }" :style="`left: ${mark.left}%`">
                  <span aria-hidden="true">{{ mark.icon }}</span>
                  <span class="sr-only">{{ mark.label }}</span>
                </span>
              </Tooltip>

              <span v-if="track" class="room-progress__time" aria-hidden="true">{{ secondsLeft }}s</span>
            </div>
          </div>
        </Transition>
      </div>
    </div>
  </div>

  <UserGestureModal ref="userGestureModal" @play="triggerUserGesture" />
</template>

<style scoped>
.loading-step-enter-active,
.loading-step-leave-active {
  transition:
    opacity 0.2s ease,
    transform 0.2s ease;
}

.loading-step-enter-from {
  opacity: 0;
  transform: translateY(4px);
}

.loading-step-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

.user-answer-move {
  transition: transform 0.35s ease;
}

.user-answer-enter-active,
.user-answer-leave-active {
  transition: opacity 0.35s ease;
}

.user-answer-enter-from,
.user-answer-leave-to {
  opacity: 0;
}

.shine-wave {
  position: absolute;
  top: 0;
  left: -100%;
  width: 50%;
  height: 100%;
  background: linear-gradient(90deg, rgba(255, 255, 255, 0) 0%, rgba(255, 255, 255, 0.1) 50%, rgba(255, 255, 255, 0) 100%);
  animation: shine 2s infinite;
}

@keyframes shine {
  0% {
    left: -100%;
  }
  100% {
    left: 200%;
  }
}
</style>
