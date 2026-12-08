/**
 * One shared poller for every homepage room card: a single batched request
 * every 30 s instead of one request per card, paused while the tab is hidden.
 * Echo still delivers joins/leaves live; polling catches silent departures.
 */
const POLL_MS = 30_000
const NEW_CARDS_DELAY_MS = 250
const MAX_ROOMS_PER_REQUEST = 60

/** @type {Map<number, Set<(payload: object) => void>>} */
const listeners = new Map()
const pendingRoomIds = new Set()
let pollTimer = null
let newCardsTimer = null
let visibilityListening = false

async function fetchStates(roomIds) {
  for (let index = 0; index < roomIds.length; index += MAX_ROOMS_PER_REQUEST) {
    const params = new URLSearchParams()
    roomIds.slice(index, index + MAX_ROOMS_PER_REQUEST).forEach((id) => params.append('rooms[]', id))

    try {
      const response = await fetch(`${route('rooms.public-states')}?${params}`, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      })

      if (!response.ok) {
        continue
      }

      for (const payload of await response.json()) {
        listeners.get(payload.roomId)?.forEach((callback) => callback(payload))
      }
    } catch {
      // Network error: Echo or the next poll will catch up.
    }
  }
}

function pollAll() {
  if (document.hidden || listeners.size === 0) {
    return
  }

  fetchStates([...listeners.keys()])
}

function startPolling() {
  if (!pollTimer) {
    pollTimer = setInterval(pollAll, POLL_MS)
  }
}

function stopPolling() {
  clearInterval(pollTimer)
  pollTimer = null
}

function onVisibilityChange() {
  if (document.hidden) {
    stopPolling()

    return
  }

  // Back on the tab: refresh at once, counts may be stale.
  pollAll()
  startPolling()
}

function flushNewCards() {
  newCardsTimer = null
  const roomIds = [...pendingRoomIds].filter((id) => listeners.has(id))
  pendingRoomIds.clear()

  if (roomIds.length && !document.hidden) {
    fetchStates(roomIds)
  }
}

/**
 * Receive the live state of a room while its card is visible.
 *
 * @returns {() => void} unsubscribe
 */
export function watchRoomPublicState(roomId, callback) {
  if (!listeners.has(roomId)) {
    listeners.set(roomId, new Set())
  }
  listeners.get(roomId).add(callback)

  // Cards entering the viewport while scrolling are fetched together.
  pendingRoomIds.add(roomId)
  newCardsTimer ??= setTimeout(flushNewCards, NEW_CARDS_DELAY_MS)

  if (!visibilityListening) {
    document.addEventListener('visibilitychange', onVisibilityChange)
    visibilityListening = true
  }
  if (!document.hidden) {
    startPolling()
  }

  return () => {
    const callbacks = listeners.get(roomId)
    callbacks?.delete(callback)

    if (callbacks?.size === 0) {
      listeners.delete(roomId)
    }

    if (listeners.size === 0) {
      stopPolling()
      document.removeEventListener('visibilitychange', onVisibilityChange)
      visibilityListening = false
    }
  }
}
