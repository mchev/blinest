/**
 * Server clock, so every player starts a track at the same instant whatever their device's clock.
 *
 * The offset is measured NTP-style: the server time is assumed to be read halfway through the
 * round trip, and the sample with the shortest round trip (least affected by network jitter) wins.
 */

const SAMPLES_PER_SYNC = 4
const RESYNC_INTERVAL_MS = 10 * 60_000
const MAX_TRUSTED_ROUND_TRIP_MS = 3_000

let offsetMs = 0
let isSynced = false
let syncPromise = null
let lastSyncAt = 0

const measureOnce = async () => {
  const sentAt = Date.now()
  const startedAt = performance.now()
  const response = await fetch('/api/time', { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' })
  const roundTrip = performance.now() - startedAt

  if (!response.ok) {
    throw new Error(`Server time unavailable (${response.status})`)
  }

  const { now } = await response.json()

  return { roundTrip, offset: now - (sentAt + roundTrip / 2) }
}

/**
 * Measure the offset again (on mount, after a reconnection, when the tab comes back).
 * Concurrent calls share the same measurement.
 */
export function syncServerClock() {
  if (typeof window === 'undefined') {
    return Promise.resolve(false)
  }

  syncPromise ??= (async () => {
    let best = null

    for (let sample = 0; sample < SAMPLES_PER_SYNC; sample++) {
      try {
        const measure = await measureOnce()

        if (measure.roundTrip <= MAX_TRUSTED_ROUND_TRIP_MS && (!best || measure.roundTrip < best.roundTrip)) {
          best = measure
        }
      } catch {
        // Offline or throttled: keep the previous offset.
      }
    }

    if (best) {
      offsetMs = best.offset
      isSynced = true
      lastSyncAt = Date.now()
    }

    return isSynced
  })().finally(() => {
    syncPromise = null
  })

  return syncPromise
}

/**
 * Resync when the last measure is old (device clocks drift, sleep, manual changes).
 */
export function syncServerClockIfStale() {
  if (!isSynced || Date.now() - lastSyncAt > RESYNC_INTERVAL_MS) {
    syncServerClock()
  }
}

export function isServerClockSynced() {
  return isSynced
}

/**
 * Local timestamp (ms, Date.now() scale) of a server ISO date, or null when unknown.
 *
 * @param {string|null|undefined} serverIso
 */
export function serverTimeToLocal(serverIso) {
  if (!serverIso || !isSynced) {
    return null
  }

  const serverMs = Date.parse(serverIso)

  return Number.isNaN(serverMs) ? null : serverMs - offsetMs
}

/** Beyond this gap between the server clock and the announcement, the measured offset is not trusted. */
const MAX_ANNOUNCEMENT_GAP_MS = 4_000

/**
 * When a track starts, on this device's clock (Date.now() scale).
 *
 * - Announced track (TrackPlayed): server clock when synced, else the announced delay counted
 *   from the moment the event arrived (late by the network latency only).
 * - Track joined mid-way: server clock when synced, else the elapsed time the server computed.
 *
 * @param {{ startsAt?: string|null, startsInMs?: number|null, elapsedSeconds?: number|null, receivedAt?: number }} options
 */
export function localTrackStart({ startsAt = null, startsInMs = null, elapsedSeconds = null, receivedAt = Date.now() }) {
  const fromServerClock = serverTimeToLocal(startsAt)

  const fallback = startsInMs !== null && startsInMs !== undefined ? receivedAt + startsInMs : receivedAt - Math.max(0, elapsedSeconds ?? 0) * 1000

  if (fromServerClock === null || Math.abs(fromServerClock - fallback) > MAX_ANNOUNCEMENT_GAP_MS) {
    return fallback
  }

  return fromServerClock
}
