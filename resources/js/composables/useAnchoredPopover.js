/**
 * Popovers tethered to the element that opened them (menus, tooltips).
 * CSS anchor positioning places them (see .anchored-popover in custom.css). Browsers without it, or without the
 * implicit anchor that `showPopover({ source })` sets, get the same placement computed here instead.
 */
const VIEWPORT_MARGIN = 8

export const supportsAnchorPositioning = typeof window !== 'undefined' && window.CSS?.supports?.('position-area: block-end') === true && typeof ToggleEvent !== 'undefined' && 'source' in ToggleEvent.prototype

/**
 * Below the anchor, start edges aligned, flipped above or shifted left when it would leave the viewport.
 *
 * @param {HTMLElement} anchor
 * @param {HTMLElement} popover an open popover
 * @param {{ gap?: number, align?: 'start'|'center' }} options
 */
export function placeNextToAnchor(anchor, popover, { gap = 8, align = 'start' } = {}) {
  if (supportsAnchorPositioning || !anchor || !popover) {
    return
  }

  const anchorBox = anchor.getBoundingClientRect()
  const popoverBox = popover.getBoundingClientRect()

  let left = align === 'center' ? anchorBox.left + anchorBox.width / 2 - popoverBox.width / 2 : anchorBox.left
  left = Math.min(left, window.innerWidth - popoverBox.width - VIEWPORT_MARGIN)
  left = Math.max(left, VIEWPORT_MARGIN)

  let top = anchorBox.bottom + gap
  if (top + popoverBox.height > window.innerHeight - VIEWPORT_MARGIN && anchorBox.top - gap - popoverBox.height >= VIEWPORT_MARGIN) {
    top = anchorBox.top - gap - popoverBox.height
  }

  popover.style.left = `${left}px`
  popover.style.top = `${top}px`
}

/** Opens a popover tethered to `source`, so CSS anchor positioning can place it. */
export function showAnchoredPopover(popover, source) {
  if (!popover || popover.matches(':popover-open')) {
    return
  }

  // Browsers without `source` ignore the options: placeNextToAnchor() positions the popover there.
  popover.showPopover({ source })
}
