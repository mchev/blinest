import { reactive } from 'vue'
import axios from 'axios'

/**
 * Rooms with player levels: the assists of the player's level on the current track, those shown so far included.
 * One shared state, read by the player (progress bar marks) and the answer input (letters, multiple choice).
 * Assists come from the server at their time only: the timers below just ask for them when they are due.
 */
const SERVER_MARGIN_MS = 500

const emptyState = () => ({
  roundId: null,
  trackId: null,
  level: null,
  /** The room's assisted answer types (Artist, Movie…), main one first. */
  types: [],
  points: { unaided: 1, assisted: 1, choices: 1 },
  schedule: [],
  hint: null,
  letters: [],
  /** Answers whose multiple choice may still be opened (Easy level). */
  choosable: [],
  choices: null,
  openingChoiceId: null,
})

const state = reactive(emptyState())

/** The level the server locked for the round (its first assists): kept between tracks, unlike `state`. */
const roundLevel = reactive({ roundId: null, level: null })
let timers = []
let loadGeneration = 0

const clearTimers = () => {
  timers.forEach((timer) => clearTimeout(timer))
  timers = []
}

const reset = () => {
  loadGeneration += 1
  clearTimers()
  Object.assign(state, emptyState())
}

const isCurrent = (roundId, trackId) => state.roundId === roundId && state.trackId === trackId

const applyAssists = (data) => {
  state.level = data.level
  state.types = data.types || []
  roundLevel.roundId = state.roundId
  roundLevel.level = data.level
  state.points = data.points || state.points
  state.schedule = data.schedule || []
  state.hint = data.hint
  state.letters = data.letters || []
  state.choosable = data.choosable || []
  state.choices = data.choices
}

const fetchAssists = async (roundId, trackId, generation) => {
  try {
    const { data } = await axios.get(`/rounds/${roundId}/tracks/${trackId}/assists`)
    if (generation === loadGeneration && isCurrent(roundId, trackId)) {
      applyAssists(data)
    }

    return data
  } catch {
    return null
  }
}

/**
 * The next assists are timed on the server clock (the `elapsed` it answers with), not on the audio:
 * when the track starts, the player may still report the position of the previous one.
 *
 * @param {object|null} round the current round (has_player_levels)
 * @param {number|null} trackId the track that just started for this player
 */
const loadForTrack = async (round, trackId) => {
  reset()

  if (!round?.has_player_levels || !trackId) {
    return
  }

  const generation = loadGeneration
  state.roundId = round.id
  state.trackId = trackId

  const data = await fetchAssists(round.id, trackId, generation)

  if (!data || generation !== loadGeneration) {
    return
  }

  for (const step of data.schedule || []) {
    const delay = (step.at - (data.elapsed || 0)) * 1000 + SERVER_MARGIN_MS

    if (delay > 0) {
      timers.push(setTimeout(() => fetchAssists(round.id, trackId, generation), delay))
    }
  }
}

/**
 * Opens the multiple choice of one answer (Easy level).
 *
 * @returns {Promise<boolean>} false when the answer can no longer have one (its first letters showed meanwhile)
 */
const openChoices = async (answerId) => {
  if (state.choices?.some((choice) => choice.answer_id === answerId)) {
    return true
  }
  if (!state.roundId || !state.trackId || state.openingChoiceId !== null) {
    return false
  }

  state.openingChoiceId = answerId

  try {
    const { data } = await axios.post(`/rounds/${state.roundId}/tracks/${state.trackId}/choices`, { answer_id: answerId })
    state.choices = data.choices

    return true
  } catch {
    return false
  } finally {
    state.choosable = state.choosable.filter((id) => id !== answerId)
    state.openingChoiceId = null
  }
}

/** A tab in the background delays the timers: back on it, the assists due meanwhile are asked for at once. */
if (typeof document !== 'undefined') {
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && state.roundId && state.trackId) {
      fetchAssists(state.roundId, state.trackId, loadGeneration)
    }
  })
}

/**
 * @returns {Promise<object|null>} the server answer ({ good_answers, message })
 */
const choose = async (answerId, option, currentTime) => {
  const choice = state.choices?.find((item) => item.answer_id === answerId)

  if (!choice || choice.tried) {
    return null
  }

  choice.tried = true

  try {
    const { data } = await axios.post(`/rounds/${state.roundId}/tracks/${state.trackId}/choices/choose`, {
      answer_id: answerId,
      option,
      currentTime,
    })

    return data
  } catch {
    return null
  }
}

export function usePlayerLevelTrack() {
  return { state, roundLevel, loadForTrack, reset, openChoices, choose }
}
