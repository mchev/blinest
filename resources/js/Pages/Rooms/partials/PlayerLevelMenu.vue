<script setup>
import { Link } from '@inertiajs/vue3'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId } from 'vue'
import { PLAYER_LEVELS, playerLevelLabel, usePlayerLevel } from '@/composables/usePlayerLevel'
import { placeNextToAnchor } from '@/composables/useAnchoredPopover'
import { usePlayerLevelTrack } from '@/composables/usePlayerLevelTrack'
import Tooltip from '@/Components/Tooltip.vue'

/**
 * Rooms with player levels: the player's level as a menu button in the room header (one radio item per level).
 * Popover menu: the trigger toggles it natively, arrow keys move between levels, Escape and outside clicks close it.
 */
const props = defineProps({
  round: {
    type: Object,
    default: null,
  },
  /** Each room keeps its own level. */
  roomId: {
    type: Number,
    required: true,
  },
  /** A small badge with the level alone (room cards), instead of the room header button. */
  badge: {
    type: Boolean,
    default: false,
  },
})

const { current, saving, choose } = usePlayerLevel(() => props.roomId)
const { roundLevel } = usePlayerLevelTrack()

const triggerId = useId()
const menuId = useId()
const trigger = ref(null)
const menu = ref(null)
const group = ref(null)
const open = ref(false)

const supportsInvokers = typeof HTMLButtonElement !== 'undefined' && 'command' in HTMLButtonElement.prototype
const supportsFocusgroup = typeof HTMLElement !== 'undefined' && 'focusGroup' in HTMLElement.prototype

/** Only a keyboard open moves focus into the menu; a click leaves it on the trigger. */
let enterOnOpen = false

const currentLabel = computed(() => playerLevelLabel(current.value) ?? 'Medium')
const roundIsPlaying = computed(() => Boolean(props.round?.is_playing))

/** The level this game is played at, when the player chose another one since it started (it applies to the next game). */
const levelInPlay = computed(() => {
  if (!roundIsPlaying.value || roundLevel.roundId !== props.round?.id || roundLevel.level === null || roundLevel.level === current.value) {
    return null
  }

  return playerLevelLabel(roundLevel.level)
})

const items = () => [...(group.value?.querySelectorAll('button:not([disabled])') ?? [])]

const onTriggerPointerDown = () => {
  enterOnOpen = false
}

const onTriggerKeydown = (event) => {
  if (event.key === 'Enter' || event.key === ' ') {
    enterOnOpen = true

    return
  }
  if (event.key !== 'ArrowDown') {
    return
  }

  event.preventDefault()
  if (open.value) {
    items()[0]?.focus()

    return
  }
  enterOnOpen = true
  trigger.value.click()
}

const onToggle = (event) => {
  open.value = event.newState === 'open'
  if (!open.value) {
    return
  }

  placeNextToAnchor(trigger.value, menu.value)
  if (enterOnOpen) {
    nextTick(() => items()[0]?.focus())
  }
  enterOnOpen = false
}

const onMenuKeydown = (event) => {
  if (event.key === 'Tab') {
    // Leaving the menu closes it: focus goes back to the trigger first, then on to the next control.
    menu.value.hidePopover()

    return
  }

  const keys = supportsFocusgroup ? ['Home', 'End'] : ['ArrowDown', 'ArrowUp', 'Home', 'End']
  if (!keys.includes(event.key)) {
    return
  }

  const list = items()
  const index = list.indexOf(document.activeElement)
  if (index < 0) {
    return
  }

  event.preventDefault()
  const next = event.key === 'Home' ? 0 : event.key === 'End' ? list.length - 1 : (index + (event.key === 'ArrowUp' ? -1 : 1) + list.length) % list.length
  list[next].focus({ preventScroll: true })
}

const select = async (value) => {
  menu.value?.hidePopover()
  await choose(value)
}

onMounted(() => {
  if (supportsFocusgroup || !group.value) {
    return
  }
  // No native focusgroup: give the items the menu roles it would have inferred.
  group.value.setAttribute('role', 'menu')
})

onBeforeUnmount(() => {
  if (menu.value?.matches(':popover-open')) {
    menu.value.hidePopover()
  }
})
</script>

<template>
  <button :id="triggerId" ref="trigger" type="button" :class="badge ? ['retro-badge room-level-badge', { 'room-level-badge--open': open }] : ['room-action-btn room-level-trigger', { 'room-action-btn--active': open }]" :aria-label="badge ? `${__('Your level')}: ${__(currentLabel)}` : undefined" aria-haspopup="menu" :aria-expanded="open" :commandfor="supportsInvokers ? menuId : undefined" :command="supportsInvokers ? 'toggle-popover' : undefined" :popovertarget="supportsInvokers ? undefined : menuId" @pointerdown="onTriggerPointerDown" @keydown="onTriggerKeydown">
    <span v-if="!badge" class="room-level-trigger__label">{{ __('Your level') }}</span>
    <span :class="badge ? undefined : 'room-level-trigger__value'">{{ __(currentLabel) }}</span>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="shrink-0 text-white/50 transition-transform" :class="[badge ? 'h-3.5 w-3.5' : 'h-4 w-4', { 'rotate-180': open }]" aria-hidden="true">
      <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
    </svg>
  </button>
  <Tooltip v-if="levelInPlay" :text="__('This game is played at :current. :next applies from the next game.', { current: __(levelInPlay), next: __(currentLabel) })" wide toggletip>
    <button type="button" class="room-level-pending" :aria-label="__('Level change pending')">
      <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4" aria-hidden="true">
        <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
      </svg>
    </button>
  </Tooltip>
  <div :id="menuId" ref="menu" popover="auto" class="anchored-popover anchored-popover--menu room-level-menu" @toggle="onToggle" @keydown="onMenuKeydown">
    <div ref="group" focusgroup="menu nomemory" :aria-labelledby="triggerId">
      <div role="group" :aria-label="__('Player level')" class="p-1">
        <button v-for="level in PLAYER_LEVELS" :key="level.value" type="button" role="menuitemradio" :aria-checked="current === level.value" class="room-level-menu__item" :disabled="saving" @click="select(level.value)" @pointermove="$event.currentTarget.focus({ preventScroll: true })">
          <span class="flex min-w-0 flex-col">
            <span>{{ __(level.label) }}</span>
            <span class="room-level-menu__assists">{{ __(level.assists) }}</span>
          </span>
        </button>
      </div>
      <hr aria-hidden="true" class="border-white/10" />
      <p class="room-level-menu__note">
        <span v-if="roundIsPlaying" class="mb-1 block font-semibold text-brand-secondary">{{ __('A change applies from the next round') }}</span>
        {{ __('Without help, an answer scores in full with its bonuses, whatever your level. After an assist it scores less.') }}
        <Link :href="route('docs.player-levels')" class="mt-1.5 block font-semibold text-brand-accent hover:text-brand-accent-light">{{ __('How the levels work') }} →</Link>
      </p>
    </div>
  </div>
</template>
