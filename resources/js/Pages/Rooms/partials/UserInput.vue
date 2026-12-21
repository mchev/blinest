<script setup>
import { ref, onMounted, computed, watch, nextTick, useId } from 'vue'
import { usePage } from '@inertiajs/vue3'
import Volume from '@/Components/Volume.vue'
import Dropdown from '@/Components/Dropdown.vue'
import Icon from '@/Components/Icon.vue'
import { useAnswerSubmissionQueue } from '@/composables/useAnswerSubmissionQueue'
import { useAnswerFeedbackSounds } from '@/composables/useAnswerFeedbackSounds'
import { usePlayerLevelTrack } from '@/composables/usePlayerLevelTrack'
import { playerLevelLabel } from '@/composables/usePlayerLevel'
import Tooltip from '@/Components/Tooltip.vue'
import { placeNextToAnchor, showAnchoredPopover } from '@/composables/useAnchoredPopover'

const props = defineProps({
  room: Object,
  channel: String,
  currentTime: Number,
  initialTrack: Object,
  initialRound: Object,
  startedTrackId: {
    type: [Number, String],
    default: null,
  },
})

const input = ref(null)
const track = ref(props.initialTrack || null)
const round = ref(props.initialRound || null)
const text = ref('')
const words = ref([])
const answers = ref([])
const feedbackFlash = ref(null)
const hintMessage = ref(null)
const flashingAnswerIds = ref([])
const page = usePage()
const { auth } = page.props
const user = auth.user

const __ = (key, replace = {}) => {
  const translation = page.props.language?.[key] || key
  let result = translation

  Object.keys(replace).forEach((replaceKey) => {
    result = result.replace(`:${replaceKey}`, replace[replaceKey])
  })

  return result
}
/** Answers are accepted only once the track really started for this player (synchronised start). */
const isWaitingForTrackStart = computed(() => !!track.value && !!round.value && props.startedTrackId !== track.value.id)
const inputDisabled = computed(() => !track.value || !round.value || isWaitingForTrackStart.value)
const allAnswersFound = computed(() => Boolean(track.value?.answers?.length) && track.value.answers.every((answer) => isAnswerFound(answer.id)))
const inputPlaceholder = computed(() => {
  if (isWaitingForTrackStart.value) {
    return __('Get ready…')
  }
  if (allAnswersFound.value) {
    return __('All found, well done!')
  }

  return __('Any idea?')
})
const autoFocus = ref(localStorage.getItem('autoFocus') !== 'false')
const answerSounds = ref(localStorage.getItem('answerSounds') !== 'false')
const userHasInteracted = ref(false)
const isComposing = ref(false)
const { playSend, playGood, playAlmost, playBad, primeAnswerFeedbackAudio } = useAnswerFeedbackSounds()

let feedbackTimer = null
let hintTimer = null

const clearFeedbackTimer = () => {
  if (feedbackTimer) {
    clearTimeout(feedbackTimer)
    feedbackTimer = null
  }
}

const clearHintTimer = () => {
  if (hintTimer) {
    clearTimeout(hintTimer)
    hintTimer = null
  }
}

const attemptAutoFocus = () => {
  if (!autoFocus.value || userHasInteracted.value) {
    return
  }

  if (input.value && track.value) {
    requestAnimationFrame(() => {
      if (input.value && track.value && autoFocus.value && !userHasInteracted.value) {
        if (document.activeElement !== input.value) {
          input.value.focus()
          if (!text.value || text.value.length === 0) {
            requestAnimationFrame(() => {
              if (input.value && (!text.value || text.value.length === 0)) {
                input.value.select()
              }
            })
          }
        }
      }
    })
  }
}

watch(
  () => [props.initialTrack, props.initialRound],
  ([newTrack, newRound]) => {
    if (newTrack && newRound && (!track.value || track.value.id !== newTrack.id)) {
      track.value = newTrack
      round.value = newRound
      userHasInteracted.value = false
      attemptAutoFocus()
    }
  },
  { immediate: true, flush: 'post' },
)

const toggleAutoFocus = () => {
  autoFocus.value = !autoFocus.value
  localStorage.setItem('autoFocus', autoFocus.value)
}

const toggleAnswerSounds = () => {
  answerSounds.value = !answerSounds.value
  localStorage.setItem('answerSounds', answerSounds.value ? 'true' : 'false')

  if (answerSounds.value) {
    primeAnswerFeedbackAudio()
    playBad()
  }
}

const playResultSound = (type) => {
  if (type === 'good') {
    playGood()
  } else if (type === 'almost') {
    playAlmost()
  } else if (type === 'bad') {
    playBad()
  }
}

const flashAnswerChips = (goodAnswers) => {
  const ids = goodAnswers.map((answer) => answer.id)
  flashingAnswerIds.value = [...new Set([...flashingAnswerIds.value, ...ids])]

  window.setTimeout(() => {
    flashingAnswerIds.value = flashingAnswerIds.value.filter((id) => !ids.includes(id))
  }, 650)
}

/** Points just won float up from the input for a moment. */
const POINT_POP_MS = 1400
const pointPops = ref([])
const lastPointsWon = ref(null)
let pointPopId = 0
const formatPoints = (value) => Number(value).toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: 2 })

const popPoints = (goodAnswers) => {
  const scored = goodAnswers.filter((answer) => typeof answer.points === 'number')
  if (!scored.length) {
    return
  }

  pointPopId += 1
  const pop = {
    id: pointPopId,
    points: scored.reduce((sum, answer) => sum + answer.points, 0),
    speedBonus: scored.some((answer) => answer.speedBonus),
  }
  lastPointsWon.value = pop.points
  pointPops.value.push(pop)

  window.setTimeout(() => {
    pointPops.value = pointPops.value.filter((item) => item.id !== pop.id)
  }, POINT_POP_MS)
}

const celebrateGoodAnswers = (goodAnswers) => {
  answers.value.push(...goodAnswers)
  flashAnswerChips(goodAnswers)
  popPoints(goodAnswers)
}

const FEEDBACK_DURATIONS = {
  good: 700,
  almost: 1000,
  bad: 550,
}

const showFeedback = (type) => {
  if (!['good', 'bad', 'almost'].includes(type)) {
    return
  }

  clearFeedbackTimer()
  feedbackFlash.value = type
  playResultSound(type)

  feedbackTimer = window.setTimeout(() => {
    feedbackFlash.value = null
  }, FEEDBACK_DURATIONS[type])
}

const showHint = (body) => {
  clearHintTimer()
  hintMessage.value = body

  hintTimer = window.setTimeout(() => {
    hintMessage.value = null
  }, 5000)
}

const onServerMessage = (data) => {
  if (data.type === 'hint') {
    showHint(data.body)

    return
  }

  showFeedback(data.type)
}

/** Rooms with player levels: the assists of this player's level, and what each answer still scores. */
const { state: levelTrack, openChoices, choose } = usePlayerLevelTrack()
const hasPlayerLevel = computed(() => levelTrack.level !== null && levelTrack.level !== undefined)
/** What the player's level gives, on the room's assisted answers (main one first). */
const levelAssists = (level) => {
  const types = levelTrack.types.map((type) => __(type))
  const listFormat = new Intl.ListFormat(document.documentElement.lang || undefined, { type: 'conjunction' })

  switch (level) {
    case 0:
      return __('Your assists: the hint, then for each answer (:types) its first letters or a multiple choice, not both.', { types: listFormat.format(types) })
    case 1:
      return __('Your assists: the hint, then the first letters (:types).', { types: listFormat.format(types) })
    case 2:
      return __('Your assists: the hint at mid-track, then the first letters (:types).', { types: types[0] ?? '' })
    default:
      return __('No assist: every answer you find scores in full.')
  }
}
/** 0.75 → "−25 %": what an assist costs, read from the server's configuration. */
const formatPenalty = (share) => new Intl.NumberFormat(document.documentElement.lang || undefined, { style: 'percent', signDisplay: 'exceptZero' }).format(share - 1)
const hasChoicesLevel = computed(() => levelTrack.level === 0)
/** What the level gives, then how answers score. */
const levelExplanation = computed(() => {
  if (!hasPlayerLevel.value) {
    return ''
  }

  const parts = [levelAssists(levelTrack.level), __('Answer before an assist shows: full points and bonuses.')]
  if (levelTrack.level !== 3) {
    parts.push(__('After an assist: :penalty on that answer, no bonus.', { penalty: formatPenalty(levelTrack.points.assisted) }))
  }
  if (hasChoicesLevel.value) {
    parts.push(__('With the multiple choice: :penalty, no bonus.', { penalty: formatPenalty(levelTrack.points.choices) }))
  }

  return parts.join(' ')
})
const choiceFor = (answerId) => levelTrack.choices?.find((choice) => choice.answer_id === answerId) ?? null
const isChoosable = (answerId) => levelTrack.choosable.includes(answerId)
/** A wrong option was picked: the answer is lost for this track. */
const isLostInChoices = (answerId) => Boolean(choiceFor(answerId)?.tried) && !isAnswerFound(answerId)
/** What an answer still to find costs to the player's points, null while it still scores in full. */
const answerPenalty = (answerId) => {
  if (choiceFor(answerId)) {
    return formatPenalty(levelTrack.points.choices)
  }
  if (levelTrack.hint || lettersFor(answerId)) {
    return formatPenalty(levelTrack.points.assisted)
  }

  return null
}
const lettersFor = (answerId) => levelTrack.letters.find((letter) => letter.answer_id === answerId)?.mask
/** "T___ O_ M_" → [['T', '_', '_', '_'], ['O', '_'], ['M', '_']]: one tile per character, words kept apart. */
const maskWords = (mask) =>
  mask
    .split(' ')
    .filter(Boolean)
    .map((word) => [...word])
const maskInitials = (mask) =>
  maskWords(mask)
    .map((word) => word.find((char) => char !== '_') ?? '')
    .join(' ')

/** Multiple choice (Easy): one popover over the page, tethered to the answer it is for, so nothing below moves. */
const choicesPopoverId = useId()
const choicesPopover = ref(null)
const activeChoiceId = ref(null)
const activeChoice = computed(() => (activeChoiceId.value === null ? null : choiceFor(activeChoiceId.value)))

const showChoices = async (answerId, event) => {
  const trigger = event.currentTarget
  if (!(await openChoices(answerId))) {
    return
  }

  activeChoiceId.value = answerId
  await nextTick()
  showAnchoredPopover(choicesPopover.value, trigger)
  placeNextToAnchor(trigger, choicesPopover.value)
  choicesPopover.value?.querySelector('button')?.focus({ preventScroll: true })
}

const onChoicesToggle = (event) => {
  if (event.newState === 'closed') {
    activeChoiceId.value = null
  }
}

const pickOption = async (choice, option) => {
  if (inputDisabled.value) {
    return
  }

  choicesPopover.value?.hidePopover()

  primeAnswerFeedbackAudio()
  const data = await choose(choice.answer_id, option, props.currentTime)

  if (!data) {
    return
  }

  if (data.good_answers?.length) {
    celebrateGoodAnswers(data.good_answers)
  }

  if (data.message) {
    onServerMessage(data.message)
  }
}

const { submit, reset, pendingCount } = useAnswerSubmissionQueue({
  getRound: () => round.value,
  getTrack: () => track.value,
  getCurrentTime: () => props.currentTime,
  getWords: () => words.value,
  setWords: (nextWords) => {
    words.value = nextWords
  },
  onGoodAnswers: celebrateGoodAnswers,
  onMessage: onServerMessage,
  isDisabled: () => inputDisabled.value,
})

const clearInput = () => {
  text.value = ''

  if (input.value) {
    input.value.value = ''
  }
}

const check = () => {
  if (inputDisabled.value || isComposing.value) {
    return
  }

  const submittedText = text.value.trim()

  if (submittedText.length < 1) {
    return
  }

  clearInput()

  const didSubmit = submit(submittedText)

  if (!didSubmit) {
    if (!inputDisabled.value && round.value && track.value) {
      return
    }

    text.value = submittedText

    return
  }

  primeAnswerFeedbackAudio()
  playSend()

  nextTick(() => {
    requestAnimationFrame(() => {
      if (input.value) {
        input.value.focus()
      }
    })
  })
}

const onInputInteract = () => {
  userHasInteracted.value = true
  primeAnswerFeedbackAudio()
}

const onInputKeydown = () => {
  primeAnswerFeedbackAudio()
}

const pastedAnswer = (event) => {
  event.preventDefault()
  showFeedback('bad')
}

const resetFeedback = () => {
  clearFeedbackTimer()
  clearHintTimer()
  feedbackFlash.value = null
  hintMessage.value = null
  flashingAnswerIds.value = []
  pointPops.value = []
  lastPointsWon.value = null
}

onMounted(() => {
  if (track.value && round.value) {
    attemptAutoFocus()
  }

  Echo.join(props.channel)
    .listen('TrackPlayed', (e) => {
      if (e.room) {
        Object.assign(props.room, e.room)
      }
      resetFeedback()
      reset()
      round.value = e.round
      track.value = e.track
      answers.value = []
      // Keep what was typed during the countdown: the player submits it as soon as the track starts.
      words.value = []
      userHasInteracted.value = false
      attemptAutoFocus()
    })
    .listen('TrackEnded', () => {
      resetFeedback()
      reset()
      track.value = null
      round.value = null
      text.value = ''
      words.value = []
    })
    .listen('UserHasFoundAllTheAnswers', (e) => {
      if (e.user === user) {
        // Input disables automatically when track ends
      }
    })
})

const feedbackWrapClass = computed(() => ({
  'room-input-wrap--flash-good': feedbackFlash.value === 'good',
  'room-input-wrap--flash-almost': feedbackFlash.value === 'almost',
  'room-input-wrap--flash-bad': feedbackFlash.value === 'bad',
  'room-input-wrap--complete': allAnswersFound.value,
}))

const feedbackMessage = computed(() => {
  switch (feedbackFlash.value) {
    case 'good':
      return lastPointsWon.value === null ? __('Correct answer') : `${__('Correct answer')} +${formatPoints(lastPointsWon.value)} ${__('PTS')}`
    case 'almost':
      return __('Almost!')
    case 'bad':
      return __('Wrong!')
    default:
      return ''
  }
})

const isAnswerFound = (answerId) => answers.value.some((a) => a.id === answerId)

const getFoundAnswer = (answerId) => answers.value.find((a) => a.id === answerId)

const isAnswerFlashing = (answerId) => flashingAnswerIds.value.includes(answerId)
</script>

<template>
  <div class="room-user-input flex w-full flex-col gap-2">
    <form class="m-0 flex w-full items-center justify-center p-0" @submit.prevent="check">
      <div class="relative flex w-full flex-col">
        <span class="sr-only" aria-live="polite" aria-atomic="true">{{ feedbackMessage }}</span>

        <div class="room-input-wrap" :class="feedbackWrapClass">
          <div class="room-point-pops" aria-hidden="true">
            <span v-for="pop in pointPops" :key="pop.id" class="room-point-pop" :class="{ 'room-point-pop--zero': pop.points === 0, 'room-point-pop--bonus': pop.speedBonus }">
              <svg v-if="pop.speedBonus" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4">
                <path d="M11.983 1.907a.75.75 0 0 0-1.292-.657l-8.5 9.5A.75.75 0 0 0 2.75 12h6.572l-1.305 6.093a.75.75 0 0 0 1.292.657l8.5-9.5A.75.75 0 0 0 17.25 8h-6.572l1.305-6.093Z" />
              </svg>
              +{{ formatPoints(pop.points) }}
              <small>{{ __('PTS') }}</small>
            </span>
          </div>
          <div class="room-input-field">
            <input ref="input" v-model="text" type="text" class="room-input" :placeholder="inputPlaceholder" :aria-label="__('Any idea?')" :aria-disabled="inputDisabled" tabindex="0" @paste.prevent="pastedAnswer" @drop.prevent="pastedAnswer" @focus="onInputInteract" @click="onInputInteract" @keydown="onInputKeydown" @compositionstart="isComposing = true" @compositionend="isComposing = false" @keydown.enter.prevent="check" autocomplete="off" maxlength="255" />
          </div>

          <div class="room-input-actions">
            <Dropdown placement="bottom-end">
              <button type="button" class="room-input-settings" :aria-label="__('Settings')">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5" aria-hidden="true">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z" />
                  <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
              </button>

              <template #dropdown>
                <div class="w-64 py-2">
                  <div class="space-y-3 px-4 py-2">
                    <div class="flex items-center justify-between">
                      <label class="text-sm text-white/70">{{ __('Auto-focus') }}</label>
                      <button type="button" class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors duration-200" :class="autoFocus ? 'bg-brand-accent-dark' : 'bg-brand-midnight'" :aria-pressed="autoFocus" @click="toggleAutoFocus">
                        <span class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform duration-200" :class="autoFocus ? 'translate-x-6' : 'translate-x-1'" />
                      </button>
                    </div>

                    <div class="flex items-center justify-between">
                      <label class="text-sm text-white/70">{{ __('Answer sounds') }}</label>
                      <button type="button" class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors duration-200" :class="answerSounds ? 'bg-brand-accent-dark' : 'bg-brand-midnight'" :aria-pressed="answerSounds" @click="toggleAnswerSounds">
                        <span class="inline-block h-4 w-4 transform rounded-full bg-white transition-transform duration-200" :class="answerSounds ? 'translate-x-6' : 'translate-x-1'" />
                      </button>
                    </div>

                    <Volume class="w-full" />
                  </div>
                </div>
              </template>
            </Dropdown>

            <button type="submit" class="room-input-submit" :class="{ 'room-input-submit--busy': pendingCount > 0 }" :disabled="inputDisabled || !text.trim()" :aria-label="__('Send')" :aria-busy="pendingCount > 0">
              <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="h-5 w-5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
              </svg>
            </button>
          </div>
        </div>

        <p v-if="levelTrack.hint" class="room-input-hint">
          <Icon name="hint" class="mt-0.5 h-4 w-4 shrink-0" />
          <span>{{ levelTrack.hint }}</span>
        </p>

        <transition name="fade">
          <p v-if="hintMessage" class="room-input-hint">
            <Icon name="hint" class="mt-0.5 h-4 w-4 shrink-0" />
            <span>{{ hintMessage }}</span>
          </p>
        </transition>
      </div>
    </form>

    <div class="room-answer-chips-row">
      <Transition name="room-pop">
        <div v-if="hasPlayerLevel" class="room-level-status">
          <Tooltip :text="levelExplanation" wide toggletip>
            <button type="button" class="room-level-pill">
              <span>{{ __('Level') }}</span>
              <span class="room-level-pill__value">{{ __(playerLevelLabel(levelTrack.level)) }}</span>
              <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-3.5 w-3.5 shrink-0 opacity-60" aria-hidden="true">
                <path fill-rule="evenodd" d="M15 8A7 7 0 1 1 1 8a7 7 0 0 1 14 0ZM9 5a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM6.75 8a.75.75 0 0 0 0 1.5h.75v1.75a.75.75 0 0 0 1.5 0v-2.5A.75.75 0 0 0 8.25 8h-1.5Z" clip-rule="evenodd" />
              </svg>
            </button>
          </Tooltip>
        </div>
      </Transition>

      <transition-group name="fade-slide" tag="ul" v-if="track" class="room-answer-chips">
        <li v-for="answer in track.answers" :key="answer.id" class="room-answer-chip" :class="{ 'room-answer-chip--found': isAnswerFound(answer.id), 'room-answer-chip--flash': isAnswerFlashing(answer.id), 'room-answer-chip--letters': !isAnswerFound(answer.id) && lettersFor(answer.id) }">
          <template v-if="isAnswerFound(answer.id)">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="room-answer-chip__check" aria-hidden="true">
              <path fill-rule="evenodd" d="M12.416 3.376a.75.75 0 0 1 .208 1.04l-5 7.5a.75.75 0 0 1-1.154.114l-3-3a.75.75 0 0 1 1.06-1.06l2.353 2.353 4.493-6.74a.75.75 0 0 1 1.04-.207Z" clip-rule="evenodd" />
            </svg>
            <span class="room-answer-chip__type">{{ __(answer.name) }}</span>
            <span class="room-answer-chip__value">{{ getFoundAnswer(answer.id)?.value || answer.value }}</span>
            <svg v-if="getFoundAnswer(answer.id)?.speedBonus" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="room-answer-chip__bonus" aria-hidden="true">
              <path fill-rule="evenodd" d="M13.5 4.938a7 7 0 11-9.006 1.737c.202-.257.59-.218.793.039.278.352.594.672.943.954.332.269.786-.049.773-.476a5.977 5.977 0 01.572-2.759 6.026 6.026 0 012.486-2.665c.247-.14.55-.016.677.238A6.967 6.967 0 0013.5 4.938zM14 12a4 4 0 01-4 4c-1.913 0-3.52-1.398-3.91-3.182-.093-.429.44-.643.814-.413a4.043 4.043 0 001.601.564c.303.038.531-.24.51-.544a5.975 5.975 0 011.315-4.192.447.447 0 01.431-.16A4.001 4.001 0 0114 12z" clip-rule="evenodd" />
            </svg>
            <span v-if="getFoundAnswer(answer.id)?.speedBonus" class="sr-only">{{ __('Speed bonus') }}</span>
          </template>
          <template v-else-if="lettersFor(answer.id)">
            <span class="room-answer-chip__type">{{ __(answer.name) }}</span>
            <span class="room-letter-mask" aria-hidden="true">
              <span v-for="(word, wordIndex) in maskWords(lettersFor(answer.id))" :key="wordIndex" class="room-letter-mask__word">
                <span v-for="(char, charIndex) in word" :key="charIndex" :style="{ '--tile': charIndex }" :class="char === '_' ? 'room-letter-mask__slot' : /[\p{L}\p{N}]/u.test(char) ? 'room-letter-mask__letter' : 'room-letter-mask__mark'">{{ char === '_' ? '' : char }}</span>
              </span>
            </span>
            <span class="sr-only">{{ __(':type starts with :letters', { type: __(answer.name), letters: maskInitials(lettersFor(answer.id)) }) }}</span>
          </template>
          <template v-else-if="isLostInChoices(answer.id)">
            <span class="room-answer-chip__type">{{ __(answer.name) }}</span>
            <span class="room-answer-chip__lost">{{ __('Missed') }}</span>
          </template>
          <template v-else>
            <span class="font-medium">{{ __(answer.name) }} ?</span>
          </template>
          <template v-if="!isAnswerFound(answer.id) && !isLostInChoices(answer.id) && answerPenalty(answer.id) !== null">
            <span class="room-points-share ml-2" aria-hidden="true">{{ answerPenalty(answer.id) }}</span>
            <span class="sr-only">{{ __(':penalty on the points of this answer', { penalty: answerPenalty(answer.id) }) }}</span>
          </template>
          <button v-if="!isAnswerFound(answer.id) && (isChoosable(answer.id) || (choiceFor(answer.id) && !choiceFor(answer.id).tried))" type="button" class="room-chip-choices-btn" :aria-label="__('Multiple choice for :type', { type: __(answer.name) })" aria-haspopup="dialog" :aria-expanded="activeChoiceId === answer.id" :aria-controls="choicesPopoverId" :disabled="inputDisabled || levelTrack.openingChoiceId !== null" @click="showChoices(answer.id, $event)">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-3.5 w-3.5 shrink-0" aria-hidden="true">
              <path d="M2 3.5A1.5 1.5 0 0 1 3.5 2h1A1.5 1.5 0 0 1 6 3.5v1A1.5 1.5 0 0 1 4.5 6h-1A1.5 1.5 0 0 1 2 4.5v-1ZM2 11.5A1.5 1.5 0 0 1 3.5 10h1A1.5 1.5 0 0 1 6 11.5v1A1.5 1.5 0 0 1 4.5 14h-1A1.5 1.5 0 0 1 2 12.5v-1ZM10 3.5A1.5 1.5 0 0 1 11.5 2h1A1.5 1.5 0 0 1 14 3.5v1A1.5 1.5 0 0 1 12.5 6h-1A1.5 1.5 0 0 1 10 4.5v-1ZM10 11.5a1.5 1.5 0 0 1 1.5-1.5h1a1.5 1.5 0 0 1 1.5 1.5v1a1.5 1.5 0 0 1-1.5 1.5h-1a1.5 1.5 0 0 1-1.5-1.5v-1Z" />
            </svg>
            <span>{{ __('4 choices') }}</span>
            <span v-if="!choiceFor(answer.id)" class="room-chip-choices-btn__penalty" aria-hidden="true">{{ formatPenalty(levelTrack.points.choices) }}</span>
          </button>
        </li>
      </transition-group>

      <!-- In the top layer when open: placed here, it never takes part in the layout. -->
      <div :id="choicesPopoverId" ref="choicesPopover" popover="auto" role="dialog" :aria-label="activeChoice ? __('Multiple choice for :type', { type: __(activeChoice.name) }) : undefined" class="anchored-popover anchored-popover--menu room-choices-popover" @toggle="onChoicesToggle">
        <template v-if="activeChoice">
          <p class="room-choices-popover__title">
            {{ __(activeChoice.name) }}
            <span class="room-choices-popover__rule">{{ __('One try · :penalty, no bonus', { penalty: formatPenalty(levelTrack.points.choices) }) }}</span>
          </p>
          <div class="room-choices-popover__options">
            <button v-for="(option, index) in activeChoice.options" :key="option" type="button" class="room-choice-option" :disabled="inputDisabled || activeChoice.tried" @click="pickOption(activeChoice, option)">
              <span class="room-choice-option__key" aria-hidden="true">{{ 'ABCDEF'[index] }}</span>
              <span class="min-w-0 truncate">{{ option }}</span>
            </button>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>
