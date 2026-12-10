import { ref } from 'vue'

/**
 * Tell open pages that a new build is live, so the player can refresh when it suits them.
 *
 * Inertia already reloads on the next navigation, but a player who stays in a room never navigates.
 * The server announces each deployment over the WebSocket; a page that was offline at that moment
 * asks for the version when it reconnects.
 */

const REFRESHED_FOR_VERSION_KEY = 'blinest:refreshed-for-version'
const MAX_CHECK_SPREAD_MS = 10_000
const VISIBLE_CHECK_MIN_INTERVAL_MS = 5 * 60_000

export const isUpdateAvailable = ref(false)

let currentVersion = null
let availableVersion = null
let lastCheckAt = 0

const refreshedFor = () => {
  try {
    return sessionStorage.getItem(REFRESHED_FOR_VERSION_KEY)
  } catch {
    return null
  }
}

const offerUpdate = (version) => {
  // After refreshing for a build, never offer it again: a stale cache serving the old page must not nag forever.
  if (!version || !currentVersion || version === currentVersion || refreshedFor() === version) {
    return
  }

  availableVersion = version
  isUpdateAvailable.value = true
}

const checkVersion = async () => {
  lastCheckAt = Date.now()

  try {
    const response = await fetch('/app-version', { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin' })

    if (response.ok) {
      offerUpdate((await response.json())?.version)
    }
  } catch {
    // Offline: the next reconnection checks again.
  }
}

export function refreshToUpdate() {
  try {
    sessionStorage.setItem(REFRESHED_FOR_VERSION_KEY, availableVersion ?? '')
  } catch {
    // Private mode: the version comparison alone is enough once the new build is loaded.
  }

  window.location.reload()
}

export function dismissUpdate() {
  isUpdateAvailable.value = false
}

/**
 * @param {string} initialVersion version of the page that was loaded
 * @param {{ on: Function }} router the Inertia router
 */
export function startDeploymentRefresh(initialVersion, router) {
  if (typeof window === 'undefined' || !window.Echo) {
    return
  }

  currentVersion = initialVersion || null
  lastCheckAt = Date.now()

  // Inertia fully reloads on navigation when the build changed: nothing left to offer then.
  router.on('navigate', (event) => {
    currentVersion = event.detail.page?.version || currentVersion

    if (availableVersion === currentVersion) {
      isUpdateAvailable.value = false
    }
  })

  window.Echo.channel('deployments').listen('AppDeployed', ({ version }) => offerUpdate(version))

  const connection = window.Echo.connector?.pusher?.connection
  let hasConnectedOnce = connection?.state === 'connected'

  connection?.bind('connected', () => {
    // A deployment usually restarts the WebSocket server: the announcement may have been missed.
    if (hasConnectedOnce) {
      setTimeout(checkVersion, Math.floor(Math.random() * MAX_CHECK_SPREAD_MS))
    }

    hasConnectedOnce = true
  })

  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && !isUpdateAvailable.value && Date.now() - lastCheckAt > VISIBLE_CHECK_MIN_INTERVAL_MS) {
      checkVersion()
    }
  })
}
