<script setup>
import { onBeforeUnmount, onMounted, ref, useId, watch } from 'vue'
import { placeNextToAnchor, showAnchoredPopover } from '@/composables/useAnchoredPopover'

/**
 * A short hint shown on hover or keyboard focus, mostly for icon-only buttons. Wrap exactly one element.
 * It sits in the top layer (never clipped by a scrolling parent), closes with Escape, stays open while the
 * pointer is over it (WCAG 1.4.13) and never opens on touch.
 * A hint equal to the trigger's name adds no ARIA (it would be read twice); otherwise it describes or names it.
 *
 * `toggletip`: the trigger is a button whose only job is this hint. A click (or a tap) also opens it and keeps
 * it open until a second click, a click elsewhere, Escape or focus leaving.
 */
const props = defineProps({
  text: {
    type: String,
    required: true,
  },
  /** Several lines: up to ~20rem wide, wrapped */
  wide: {
    type: Boolean,
    default: false,
  },
  toggletip: {
    type: Boolean,
    default: false,
  },
})

const SHOW_DELAY_MS = 300
const HIDE_DELAY_MS = 120

const id = useId()
const root = ref(null)
const tooltip = ref(null)
const isOpen = ref(false)
const repeatsName = ref(true)
let showTimer = null
let hideTimer = null
let wiredAttribute = null
/** After a click the hint stays closed until the pointer leaves the trigger. */
let dismissedByClick = false
/** A toggletip opened by a click stays open when the pointer leaves. */
let pinned = false

const anchor = () => root.value?.firstElementChild ?? null

const clearTimers = () => {
  clearTimeout(showTimer)
  clearTimeout(hideTimer)
}

const onEscape = (event) => {
  if (event.key === 'Escape') {
    close()
  }
}

const onOutsidePointerDown = (event) => {
  if (!root.value?.contains(event.target)) {
    close()
  }
}

const open = () => {
  const trigger = anchor()
  if (!trigger || !tooltip.value) {
    return
  }

  showAnchoredPopover(tooltip.value, trigger)
  placeNextToAnchor(trigger, tooltip.value, { align: 'center', gap: 6 })
  isOpen.value = true
  document.addEventListener('keydown', onEscape, true)
  document.addEventListener('pointerdown', onOutsidePointerDown, true)
}

const close = () => {
  clearTimers()
  pinned = false
  isOpen.value = false
  document.removeEventListener('keydown', onEscape, true)
  document.removeEventListener('pointerdown', onOutsidePointerDown, true)
  if (tooltip.value?.matches(':popover-open')) {
    tooltip.value.hidePopover()
  }
}

const showSoon = (delay) => {
  clearTimers()
  showTimer = setTimeout(open, delay)
}

const hideSoon = () => {
  if (pinned) {
    return
  }
  clearTimers()
  hideTimer = setTimeout(close, HIDE_DELAY_MS)
}

const onPointerOver = (event) => {
  if (event.pointerType === 'touch' || dismissedByClick) {
    return
  }
  if (isOpen.value) {
    clearTimers()

    return
  }
  showSoon(SHOW_DELAY_MS)
}

const onPointerOut = (event) => {
  // Moving between the trigger's own parts, or onto the hint itself, keeps it open.
  if (root.value?.contains(event.relatedTarget)) {
    return
  }
  dismissedByClick = false
  hideSoon()
}

const onPointerDown = (event) => {
  if (props.toggletip || tooltip.value?.contains(event.target)) {
    return
  }
  dismissedByClick = true
  close()
}

const onClick = (event) => {
  if (!props.toggletip || !anchor()?.contains(event.target)) {
    return
  }
  if (pinned) {
    close()

    return
  }
  clearTimers()
  if (!isOpen.value) {
    open()
  }
  pinned = true
}

const onFocusIn = (event) => {
  if (event.target === anchor() && event.target.matches(':focus-visible')) {
    showSoon(0)
  }
}

const onFocusOut = (event) => {
  if (root.value?.contains(event.relatedTarget)) {
    return
  }
  pinned = false
  hideSoon()
}

const accessibleName = (element) => (element.getAttribute('aria-label') || element.textContent || '').replace(/\s+/g, ' ').trim()

const wireAria = () => {
  const trigger = anchor()
  if (!trigger) {
    return
  }

  if (wiredAttribute) {
    trigger.removeAttribute(wiredAttribute)
    wiredAttribute = null
  }

  const name = accessibleName(trigger)
  repeatsName.value = name === props.text.trim()
  if (repeatsName.value) {
    return
  }

  // A toggletip says whether it is open (aria-expanded, synced below); a plain hint describes its trigger.
  const attribute = props.toggletip ? 'aria-expanded' : name === '' ? 'aria-labelledby' : 'aria-describedby'
  if (!trigger.hasAttribute(attribute)) {
    trigger.setAttribute(attribute, props.toggletip ? String(isOpen.value) : id)
    wiredAttribute = attribute
  }
}

watch(isOpen, (value) => {
  if (wiredAttribute === 'aria-expanded') {
    anchor()?.setAttribute('aria-expanded', String(value))
  }
})

onMounted(wireAria)
watch(() => props.text, wireAria, { flush: 'post' })

onBeforeUnmount(close)
</script>

<template>
  <span ref="root" class="contents" @pointerover="onPointerOver" @pointerout="onPointerOut" @pointerdown="onPointerDown" @click="onClick" @focusin="onFocusIn" @focusout="onFocusOut">
    <slot />
    <span :id="id" ref="tooltip" popover="manual" :role="repeatsName ? undefined : 'tooltip'" class="anchored-popover anchored-popover--tooltip" :class="{ 'anchored-popover--tooltip-wide': wide }">{{ text }}</span>
  </span>
</template>
