import { onBeforeUnmount, onMounted } from 'vue'

const AD_SELECTOR = 'ins.adsbygoogle, .google-auto-placed, [id^="aswift"], [id^="google_ads"]'
const GUARDED_PROPERTIES = ['height', 'min-height']

/**
 * AdSense Auto ads write `height: auto !important` (and min-height) inline on every
 * ancestor of an ad they insert. Inline !important beats any stylesheet, so fixed-height
 * layouts (room: game + chat filling the viewport) stretch to the whole content height.
 * This removes those overrides from our own elements, never from the ads themselves.
 */
export function useAutoAdsLayoutGuard(rootRef) {
  let observer = null

  function restore(element) {
    if (!(element instanceof HTMLElement) || element.closest(AD_SELECTOR)) return

    for (const property of GUARDED_PROPERTIES) {
      if (element.style.getPropertyPriority(property) === 'important') {
        element.style.removeProperty(property)
      }
    }
  }

  onMounted(() => {
    const root = rootRef.value
    if (!root || typeof MutationObserver === 'undefined') return

    root.querySelectorAll('[style]').forEach(restore)
    restore(root)

    observer = new MutationObserver((mutations) => {
      for (const mutation of mutations) {
        restore(mutation.target)
      }
    })
    observer.observe(root, { attributes: true, attributeFilter: ['style'], subtree: true })
  })

  onBeforeUnmount(() => observer?.disconnect())
}
