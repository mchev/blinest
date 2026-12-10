import axios from 'axios'

/** The playlist panel is mounted twice (desktop + mobile HUD): both share one request per round. */
let request = { roundId: null, promise: null }

/**
 * The answers the player found on each track of the round: { [trackId]: [{ id, time, speedBonus }] }.
 *
 * @param {number} roundId
 * @returns {Promise<Record<string, Array<{ id: number, time: number|null, speedBonus: boolean }>>>}
 */
export function fetchMyRoundAnswers(roundId) {
  if (request.roundId !== roundId) {
    request = {
      roundId,
      promise: axios
        .get(route('rounds.answers.mine', roundId))
        .then(({ data }) => data.answers ?? {})
        .catch(() => {
          request = { roundId: null, promise: null }

          return {}
        }),
    }
  }

  return request.promise
}

/**
 * @param {{ answers?: Array<{ id: number }> }} track
 * @param {Record<number, object>} found the player's found answers of this track, by answer id
 * @returns {'perfect'|'partial'|'missed'}
 */
export function trackResult(track, found) {
  const total = track.answers?.length ?? 0
  const foundCount = (track.answers ?? []).filter((answer) => found?.[answer.id]).length

  if (total > 0 && foundCount === total) {
    return 'perfect'
  }

  return foundCount > 0 ? 'partial' : 'missed'
}
