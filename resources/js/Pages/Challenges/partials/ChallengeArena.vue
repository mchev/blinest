<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import axios from 'axios'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'
import { useChallengeAudio } from '@/composables/useChallengeAudio'
import { useTranslate } from '@/composables/useTranslate'

const props = defineProps({
  code: { type: String, required: true },
  total: { type: Number, required: true },
  variant: { type: String, default: 'daily' },
  /** Score the player has to beat (duels), shown in the HUD. */
  target: { type: Number, default: null },
  /** Replay for fun: served by the practice endpoints, nothing is recorded. */
  practice: { type: Boolean, default: false },
})

const emit = defineEmits(['finished'])

const RING_RADIUS = 46
const RING_CIRCUMFERENCE = 2 * Math.PI * RING_RADIUS
const CHOICE_KEYS = ['A', 'B', 'C', 'D']

const __ = useTranslate()
const audio = useChallengeAudio()

const phase = ref('loading')
const errorMessage = ref(null)
const question = ref(null)
const reveal = ref(null)
const selectedChoice = ref(null)
const isSubmitting = ref(false)
const score = ref(0)
const combo = ref(0)
const outcomes = ref([])
const remainingMs = ref(0)
const announcement = ref('')
const choiceButtons = ref([])
const nextButton = ref(null)

let deadline = 0
let frame = null
let shouldRestartPractice = props.practice

const numberFormat = computed(() => new Intl.NumberFormat(document.documentElement.lang || undefined))
const timerRatio = computed(() => (question.value ? remainingMs.value / question.value.duration_ms : 0))
const timerSeconds = computed(() => Math.ceil(remainingMs.value / 1000))
const timerColor = computed(() => {
  if (timerRatio.value > 0.5) return 'var(--color-joy-mint)'
  if (timerRatio.value > 0.25) return 'var(--color-joy-gold)'

  return 'var(--color-joy-coral)'
})
const ringOffset = computed(() => RING_CIRCUMFERENCE * (1 - timerRatio.value))
const currentIndex = computed(() => question.value?.index ?? outcomes.value.length)
const isLastQuestion = computed(() => reveal.value?.finished === true)

const breakdown = computed(() => {
  const parts = reveal.value?.breakdown
  if (!parts) return []

  return [
    { key: 'base', icon: 'check', label: __('Right answer'), value: parts.base },
    { key: 'speed', icon: 'zap', label: __('Speed'), value: parts.speed },
    { key: 'combo', icon: 'flame', label: __('Combo'), value: parts.combo },
  ].filter((part) => part.value > 0)
})

function choiceClass(index) {
  if (phase.value !== 'reveal') return ''
  if (index === reveal.value.answer) return 'choice--correct'
  if (index === selectedChoice.value) return 'choice--wrong'

  return 'choice--dim'
}

function tick() {
  remainingMs.value = Math.max(0, deadline - performance.now())
  if (remainingMs.value === 0) {
    submit(null)

    return
  }
  frame = requestAnimationFrame(tick)
}

function stopTimer() {
  if (frame) cancelAnimationFrame(frame)
  frame = null
}

async function loadQuestion() {
  phase.value = 'loading'
  reveal.value = null
  selectedChoice.value = null
  errorMessage.value = null

  try {
    const { data } = props.practice
      ? await axios.post(route('challenges.practice.question', props.code), { restart: shouldRestartPractice })
      : await axios.post(route('challenges.question', props.code))
    shouldRestartPractice = false
    if (data.finished) {
      emit('finished', data.summary)

      return
    }

    question.value = data.question
    outcomes.value = outcomes.value.slice(0, data.question.index)
    deadline = performance.now() + data.question.remaining_ms
    remainingMs.value = data.question.remaining_ms
    phase.value = 'question'
    announcement.value = __('Excerpt :current of :total', { current: data.question.index + 1, total: data.question.total })
    audio.play(data.question.preview_url)
    stopTimer()
    frame = requestAnimationFrame(tick)
    await nextTick()
    choiceButtons.value[0]?.focus({ preventScroll: true })
  } catch (error) {
    phase.value = 'error'
    errorMessage.value = error.response?.data?.message || __('Failed to load question.')
  }
}

async function submit(choice) {
  if (phase.value !== 'question' || isSubmitting.value) return
  isSubmitting.value = true
  selectedChoice.value = choice
  stopTimer()

  try {
    const { data } = await axios.post(route(props.practice ? 'challenges.practice.answer' : 'challenges.answer', props.code), {
      question: question.value.index,
      choice,
    })
    reveal.value = data
    score.value = data.score
    combo.value = data.combo
    outcomes.value = [...outcomes.value, data.correct ? 'correct' : 'wrong']
    phase.value = 'reveal'

    const answerLabel = `${data.track.title}, ${data.track.artist}`
    announcement.value = data.correct ? __('Right answer! +:points points', { points: data.points }) : choice === null ? __("Time's up! It was :answer", { answer: answerLabel }) : __('Wrong! It was :answer', { answer: answerLabel })

    await nextTick()
    nextButton.value?.focus({ preventScroll: true })
  } catch (error) {
    if (error.response?.status === 422) {
      await loadQuestion()
    } else {
      phase.value = 'error'
      errorMessage.value = error.response?.data?.message || __('Something went wrong.')
    }
  } finally {
    isSubmitting.value = false
  }
}

function next() {
  audio.stop()
  if (reveal.value?.finished) {
    emit('finished', reveal.value.summary)

    return
  }
  loadQuestion()
}

function onKeydown(event) {
  if (event.metaKey || event.ctrlKey || event.altKey) return

  if (phase.value === 'question') {
    const key = event.key.toUpperCase()
    const index = ['1', '2', '3', '4'].includes(key) ? Number(key) - 1 : CHOICE_KEYS.indexOf(key)
    if (index >= 0 && index < (question.value?.options.length ?? 0)) {
      event.preventDefault()
      submit(index)
    }
  }
}

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  loadQuestion()
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
  stopTimer()
  audio.stop()
})
</script>

<template>
  <section class="arena p-5 sm:p-8" :class="{ 'arena--duel': variant === 'duel' }" :aria-label="variant === 'duel' ? __('Duel') : practice ? __('Replay for fun') : __('Daily challenge')">
    <p class="sr-only" aria-live="polite" aria-atomic="true">{{ announcement }}</p>

    <!-- HUD -->
    <header class="flex flex-col gap-4">
      <div class="flex items-end justify-between gap-4">
        <div class="hud-stat">
          <span class="hud-stat__label">{{ __('Excerpt') }}</span>
          <span class="hud-stat__value">{{ Math.min(currentIndex + 1, total) }}<span class="text-base text-white/40">/{{ total }}</span></span>
        </div>
        <span v-if="combo > 1" class="combo-badge" :aria-label="__('Combo x:count', { count: combo })">
          <LucideIcon name="flame" icon-class="h-3.5 w-3.5" />
          x{{ combo }}
        </span>
        <div class="hud-stat items-end text-right">
          <span class="hud-stat__label">{{ target !== null ? __('Score / to beat') : __('Score') }}</span>
          <span class="hud-stat__value">
            {{ numberFormat.format(score) }}<span v-if="target !== null" class="text-base text-white/40"> / {{ numberFormat.format(target) }}</span>
          </span>
        </div>
      </div>
      <div class="hud-pips" aria-hidden="true">
        <span v-for="index in total" :key="index" class="hud-pip" :class="{ 'hud-pip--correct': outcomes[index - 1] === 'correct', 'hud-pip--wrong': outcomes[index - 1] === 'wrong', 'hud-pip--current': !outcomes[index - 1] && index - 1 === currentIndex }" />
      </div>
    </header>

    <!-- Stage -->
    <div class="mt-8 flex flex-col items-center gap-5">
      <div class="vinyl-stage">
        <template v-if="phase === 'reveal'">
          <img v-if="reveal.track.artwork_url" :src="reveal.track.artwork_url" alt="" class="reveal-cover object-cover" />
          <div v-else class="reveal-cover reveal-cover--fallback">
            <LucideIcon name="music" icon-class="h-12 w-12" />
          </div>
        </template>
        <template v-else>
          <svg class="timer-ring" viewBox="0 0 100 100" aria-hidden="true" :style="{ '--timer-color': timerColor }">
            <circle class="timer-ring__track" cx="50" cy="50" :r="RING_RADIUS" fill="none" stroke-width="3" />
            <circle class="timer-ring__value" cx="50" cy="50" :r="RING_RADIUS" fill="none" stroke-width="3" stroke-linecap="round" :stroke-dasharray="RING_CIRCUMFERENCE" :stroke-dashoffset="ringOffset" />
          </svg>
          <div class="vinyl" :class="{ 'is-spinning': audio.isPlaying.value && phase === 'question' }">
            <div class="vinyl__label" />
          </div>
          <span v-if="phase === 'question'" class="timer-count" role="timer" :aria-label="__(':seconds seconds left', { seconds: timerSeconds })">
            <span aria-hidden="true">{{ timerSeconds }}s</span>
          </span>
        </template>
      </div>

      <div v-if="phase === 'question' || phase === 'reveal'" class="flex items-center gap-3">
        <div class="equalizer" :class="{ 'is-playing': audio.isPlaying.value }" aria-hidden="true">
          <span v-for="bar in 5" :key="bar" />
        </div>
        <button type="button" class="challenge-ghost !min-h-[36px] !px-3" :aria-label="audio.isPlaying.value ? __('Pause the excerpt') : __('Play the excerpt')" @click="audio.toggle()">
          <LucideIcon :name="audio.isPlaying.value ? 'pause' : 'play'" icon-class="h-4 w-4" />
        </button>
        <button type="button" class="challenge-ghost !min-h-[36px] !px-3" :aria-pressed="audio.isMuted.value" :aria-label="audio.isMuted.value ? __('Unmute') : __('Mute')" @click="audio.toggleMute()">
          <LucideIcon :name="audio.isMuted.value ? 'volume-off' : 'volume'" icon-class="h-4 w-4" />
        </button>
      </div>
      <p v-if="audio.isBlocked.value && phase === 'question'" class="text-sm text-joy-gold">{{ __('Your browser blocked the sound: press play.') }}</p>

      <!-- Reveal -->
      <div v-if="phase === 'reveal'" class="flex flex-col items-center gap-2 text-center">
        <p class="points-total" :class="{ 'points-total--miss': !reveal.correct }">
          {{ reveal.correct ? `+${reveal.points}` : selectedChoice === null ? __("Time's up!") : __('Missed!') }}
        </p>
        <p class="max-w-md text-lg font-semibold text-white">
          {{ reveal.track.title }}
          <span class="block text-base font-normal text-white/60">{{ reveal.track.artist }}</span>
        </p>
        <ul v-if="breakdown.length" class="mt-1 flex flex-wrap justify-center gap-2">
          <li v-for="item in breakdown" :key="item.key" class="points-chip">
            <LucideIcon :name="item.icon" icon-class="h-3.5 w-3.5" />
            {{ item.label }} +{{ item.value }}
          </li>
        </ul>
      </div>
    </div>

    <!-- Answers -->
    <div v-if="phase === 'question' || phase === 'reveal'" class="mt-8">
      <h2 class="sr-only">{{ __('Which track is it?') }}</h2>
      <ul class="grid gap-3 sm:grid-cols-2">
        <li v-for="(option, index) in question.options" :key="`${question.index}-${index}`">
          <button :ref="(el) => (choiceButtons[index] = el)" type="button" class="choice" :class="choiceClass(index)" :disabled="phase !== 'question' || isSubmitting" @click="submit(index)">
            <span class="choice__key" aria-hidden="true">{{ CHOICE_KEYS[index] }}</span>
            <span class="min-w-0">
              <span class="choice__title">{{ option.title }}</span>
              <span class="choice__artist">{{ option.artist }}</span>
            </span>
            <span v-if="phase === 'reveal' && (index === reveal.answer || index === selectedChoice)" class="choice__mark">
              <LucideIcon :name="index === reveal.answer ? 'check' : 'x'" icon-class="h-4 w-4" />
              <span class="sr-only">{{ index === reveal.answer ? __('Correct answer') : __('Your answer') }}</span>
            </span>
          </button>
        </li>
      </ul>
      <p v-if="phase === 'question'" class="mt-4 hidden text-center text-xs text-white/45 sm:block">{{ __('Tip: answer with keys A, B, C, D or 1 to 4.') }}</p>

      <div v-if="phase === 'reveal'" class="mt-6 flex justify-center">
        <button ref="nextButton" type="button" class="challenge-cta w-full sm:w-auto" :class="{ 'challenge-cta--duel': variant === 'duel' }" @click="next">
          {{ isLastQuestion ? __('See my results') : __('Next excerpt') }}
          <LucideIcon name="arrow-right" icon-class="h-5 w-5" />
        </button>
      </div>
    </div>

    <!-- Loading / error -->
    <div v-if="phase === 'loading'" class="mt-8 grid gap-3 sm:grid-cols-2" aria-busy="true">
      <div v-for="placeholder in 4" :key="placeholder" class="h-[4.25rem] animate-pulse rounded-2xl bg-white/5" />
    </div>
    <div v-if="phase === 'error'" class="mt-8 flex flex-col items-center gap-4 text-center" role="alert">
      <p class="text-joy-coral">{{ errorMessage }}</p>
      <button type="button" class="challenge-ghost" @click="loadQuestion">{{ __('Retry') }}</button>
    </div>
  </section>
</template>
