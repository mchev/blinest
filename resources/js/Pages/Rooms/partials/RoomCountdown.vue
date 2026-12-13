<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'

/**
 * The wait before something starts (next track, next game): a bar that drains smoothly, a message that fits
 * the moment and the seconds left. Once the time is up, it waits without a number rather than showing 0.
 * Same height as the track progress bar, so the room does not move when one replaces the other.
 */
const props = defineProps({
  /** Local instant (Date.now() scale) the wait ends, null when unknown */
  targetMs: {
    type: Number,
    default: null,
  },
  message: {
    type: String,
    required: true,
  },
  /** Shown in the last seconds */
  finalMessage: {
    type: String,
    default: null,
  },
  /** Shown once the time is up (or when it is unknown), until what was awaited starts */
  waitingMessage: {
    type: String,
    required: true,
  },
})

const FINAL_SECONDS_MS = 2500

const now = ref(Date.now())
/** Length of the whole wait: the bar starts full and keeps its scale when the target moves a little. */
const totalMs = ref(0)
let frame = null

const remainingMs = computed(() => (props.targetMs === null ? 0 : Math.max(0, props.targetMs - now.value)))
const isWaiting = computed(() => remainingMs.value === 0)
const seconds = computed(() => Math.ceil(remainingMs.value / 1000))
const fraction = computed(() => (totalMs.value > 0 ? Math.min(1, remainingMs.value / totalMs.value) : 0))
const shownMessage = computed(() => {
  if (isWaiting.value) {
    return props.waitingMessage
  }

  return props.finalMessage && remainingMs.value <= FINAL_SECONDS_MS ? props.finalMessage : props.message
})

const tick = () => {
  now.value = Date.now()
  frame = remainingMs.value > 0 ? requestAnimationFrame(tick) : null
}

watch(
  () => props.targetMs,
  (targetMs, previousTargetMs) => {
    const wasWaiting = previousTargetMs === undefined || previousTargetMs === null || previousTargetMs <= Date.now()
    now.value = Date.now()
    const remaining = targetMs === null ? 0 : targetMs - now.value
    // A new wait starts full; a target moved during the same wait keeps the bar's scale.
    totalMs.value = wasWaiting ? Math.max(remaining, 0) : Math.max(totalMs.value, remaining, 0)

    if (frame === null && remaining > 0) {
      frame = requestAnimationFrame(tick)
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  if (frame !== null) {
    cancelAnimationFrame(frame)
  }
})
</script>

<template>
  <div class="room-countdown" :class="{ 'room-countdown--waiting': isWaiting }" role="timer" aria-live="off">
    <div class="room-countdown__fill" :style="{ transform: `scaleX(${isWaiting ? 1 : fraction})` }" aria-hidden="true"></div>
    <div class="room-countdown__content">
      <Transition name="room-countdown-message" mode="out-in">
        <span :key="shownMessage" class="room-countdown__message">{{ shownMessage }}</span>
      </Transition>
      <Transition name="room-countdown-seconds">
        <span v-if="!isWaiting" :key="seconds" class="room-countdown__seconds">{{ seconds }}</span>
      </Transition>
    </div>
  </div>
</template>
