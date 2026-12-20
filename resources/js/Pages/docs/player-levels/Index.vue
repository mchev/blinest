<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import Icon from '@/Components/Icon.vue'
import { PLAYER_LEVELS } from '@/composables/usePlayerLevel'
import { useTranslate } from '@/composables/useTranslate'

/**
 * Help page of the player levels. Times, shares of points and option count come from the server's configuration.
 */
const props = defineProps({
  /** One per level: { value, choices, hint_at, main_letter_at, second_letter_at } (shares of the track) */
  levels: {
    type: Array,
    required: true,
  },
  /** Share of an answer's points: { unaided, assisted, choices } */
  points: {
    type: Object,
    required: true,
  },
  choicesCount: {
    type: Number,
    required: true,
  },
})

const __ = useTranslate()
const page = usePage()
const locale = computed(() => page.props.locale || undefined)

/** Track length used by the examples, in seconds. */
const EXAMPLE_TRACK_SECONDS = 30
/** Points of an answer in the scoring example. */
const EXAMPLE_ANSWER_POINTS = 10

const formatPercent = (share, signed = false) => new Intl.NumberFormat(locale.value, { style: 'percent', signDisplay: signed ? 'exceptZero' : 'auto' }).format(signed ? share - 1 : share)
const formatNumber = (value) => new Intl.NumberFormat(locale.value, { maximumFractionDigits: 1 }).format(value)
const secondsAt = (share) => formatNumber(share * EXAMPLE_TRACK_SECONDS)

const assistedPenalty = computed(() => formatPercent(props.points.assisted, true))
const choicesPenalty = computed(() => formatPercent(props.points.choices, true))

const LEVEL_DETAILS = {
  0: { tone: 'emerald', audience: 'To discover a playlist, or to play with family and friends.' },
  1: { tone: 'sky', audience: 'The classic blind test, with a little help when you are stuck.' },
  2: { tone: 'amber', audience: 'You know your classics: help comes late, and the letters only for the main answer.' },
  3: { tone: 'rose', audience: 'No safety net: every answer you find scores in full.' },
}

/** Each level with its assists on the example track, in order. */
const levelCards = computed(() =>
  props.levels.map((level) => {
    const meta = PLAYER_LEVELS.find((item) => item.value === level.value)
    const markers = [
      { kind: 'hint', at: level.hint_at, symbol: '?', label: 'Hint' },
      { kind: 'main', at: level.main_letter_at, symbol: '1', label: 'First letters of the main answer' },
      { kind: 'second', at: level.second_letter_at, symbol: '2', label: 'First letters of the second answer' },
    ]
      .filter((marker) => marker.at !== null && marker.at !== undefined)
      .sort((first, second) => first.at - second.at)

    return {
      ...level,
      ...LEVEL_DETAILS[level.value],
      label: meta?.label,
      assists: meta?.assists,
      markers,
      /** Until the first assist, every answer scores in full. */
      fullUntil: markers.length ? markers[0].at : 1,
    }
  }),
)

const scoringRows = computed(() => [
  { key: 'unaided', share: props.points.unaided, title: 'Found alone', detail: 'Full points, plus the bonuses (first to find, speed).', bar: 'bg-emerald-400', text: 'text-emerald-300', bonus: true },
  { key: 'assisted', share: props.points.assisted, title: 'After an assist', detail: 'The hint, or the first letters of this answer. No bonus.', bar: 'bg-amber-400', text: 'text-amber-300', bonus: false },
  { key: 'choices', share: props.points.choices, title: 'With the multiple choice', detail: 'Easy level only. No bonus.', bar: 'bg-brand-primary', text: 'text-brand-primary-light', bonus: false },
])

const EXAMPLE_OPTIONS = ['Prince', 'Michael Jackson', 'Madonna', 'Whitney Houston']

const tones = {
  emerald: { border: 'border-emerald-500/40', badge: 'bg-emerald-500/15 text-emerald-300 ring-emerald-400/30' },
  sky: { border: 'border-sky-500/40', badge: 'bg-sky-500/15 text-sky-300 ring-sky-400/30' },
  amber: { border: 'border-amber-500/40', badge: 'bg-amber-500/15 text-amber-300 ring-amber-400/30' },
  rose: { border: 'border-rose-500/40', badge: 'bg-rose-500/15 text-rose-300 ring-rose-400/30' },
}

const faqs = computed(() => [
  { question: 'Which level should I choose?', answer: 'Start at Intermediate. Too easy? Move up a level. Stuck too often? Try Easy and its multiple choice.' },
  { question: 'Can I just copy an option from the multiple choice?', answer: __('No: once the multiple choice of an answer is open, that answer scores :penalty, whether you click it or type it.', { penalty: choicesPenalty.value }) },
  { question: 'Does an easy level help me climb the rankings?', answer: 'No: the ELO and the room rankings only count the answers found without help.' },
  { question: 'Why does a room not offer levels?', answer: 'Its owner turns them on with the Player levels option in the room settings.' },
])
</script>

<template>
  <AppLayout>
    <div class="mx-auto max-w-5xl space-y-8 px-4 py-8">
      <!-- Header -->
      <header class="space-y-4 text-center">
        <h1 class="text-4xl font-bold text-white">{{ __('Player levels') }}</h1>
        <p class="mx-auto max-w-2xl text-lg text-neutral-300">{{ __('Everyone in the room hears the same track. You choose your level: it sets the assists you get. How you answer sets your points.') }}</p>
      </header>

      <!-- The rule in two sentences -->
      <div class="grid gap-4 md:grid-cols-2">
        <div class="rounded-2xl border border-brand-accent/40 bg-gradient-to-br from-slate-800 to-slate-900 p-6">
          <p class="text-xs font-semibold uppercase tracking-wider text-brand-accent">1</p>
          <h2 class="mt-1 text-xl font-bold text-white">{{ __('Your level chooses your assists') }}</h2>
          <p class="mt-2 text-neutral-300">{{ __('From the multiple choice in Easy to no help at all in Expert.') }}</p>
        </div>
        <div class="rounded-2xl border border-brand-secondary/40 bg-gradient-to-br from-slate-800 to-slate-900 p-6">
          <p class="text-xs font-semibold uppercase tracking-wider text-brand-secondary">2</p>
          <h2 class="mt-1 text-xl font-bold text-white">{{ __('How you answer sets your points') }}</h2>
          <p class="mt-2 text-neutral-300">{{ __('Found alone: full points and bonuses, whatever your level. With an assist: fewer points.') }}</p>
        </div>
      </div>

      <nav :aria-label="__('On this page')" class="rounded-2xl border border-slate-700 bg-slate-800/50 p-4">
        <ul class="flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm">
          <li>
            <a href="#levels" class="text-brand-accent hover:text-brand-accent-light">{{ __('The four levels') }}</a>
          </li>
          <li>
            <a href="#assists" class="text-brand-accent hover:text-brand-accent-light">{{ __('The assists') }}</a>
          </li>
          <li>
            <a href="#points" class="text-brand-accent hover:text-brand-accent-light">{{ __('How your answers score') }}</a>
          </li>
          <li>
            <a href="#change" class="text-brand-accent hover:text-brand-accent-light">{{ __('Change your level') }}</a>
          </li>
          <li>
            <a href="#faq" class="text-brand-accent hover:text-brand-accent-light">{{ __('Questions') }}</a>
          </li>
        </ul>
      </nav>

      <!-- The four levels -->
      <section id="levels" class="scroll-mt-24 space-y-4">
        <div>
          <h2 class="text-2xl font-bold text-white">{{ __('The four levels') }}</h2>
          <p class="mt-1 text-neutral-400">{{ __('Each level gets its assists at set moments of the track. Below, a :seconds-second track.', { seconds: EXAMPLE_TRACK_SECONDS }) }}</p>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
          <article v-for="level in levelCards" :key="level.value" class="rounded-2xl border bg-gradient-to-br from-slate-800 to-slate-900 p-5" :class="tones[level.tone].border">
            <div class="flex items-center justify-between gap-3">
              <h3 class="text-lg font-bold text-white">{{ __(level.label) }}</h3>
              <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1" :class="tones[level.tone].badge">{{ __(level.assists) }}</span>
            </div>
            <p class="mt-1 text-sm text-neutral-400">{{ __(level.audience) }}</p>

            <!-- Timeline of the track: full points until the first assist, then what an assist costs -->
            <figure class="mt-5" :aria-label="__('Assists of the :level level on the track', { level: __(level.label) })">
              <div class="relative h-9 overflow-hidden rounded-lg border border-white/10 bg-brand-midnight">
                <div class="absolute inset-y-0 left-0 bg-emerald-500/25" :style="{ width: `${level.fullUntil * 100}%` }"></div>
                <div v-if="level.fullUntil < 1" class="absolute inset-y-0 right-0 bg-amber-500/15" :style="{ width: `${(1 - level.fullUntil) * 100}%` }"></div>
                <span v-for="marker in level.markers" :key="marker.kind" class="absolute top-1/2 flex h-5 w-5 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full border-2 border-yellow-300 bg-brand-midnight text-[10px] font-black text-yellow-300" :style="{ left: `${marker.at * 100}%` }" aria-hidden="true">{{ marker.symbol }}</span>
              </div>
              <div class="mt-1 flex justify-between text-[11px] tabular-nums text-neutral-500" aria-hidden="true">
                <span>0 s</span>
                <span>{{ EXAMPLE_TRACK_SECONDS }} s</span>
              </div>
              <p class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs font-semibold">
                <span class="inline-flex items-center gap-1.5 text-emerald-300"><span class="h-2.5 w-2.5 rounded-sm bg-emerald-500/60" aria-hidden="true"></span>{{ __('Found alone') }} · {{ formatPercent(points.unaided) }} + {{ __('bonus') }}</span>
                <span v-if="level.fullUntil < 1" class="inline-flex items-center gap-1.5 text-amber-300"><span class="h-2.5 w-2.5 rounded-sm bg-amber-500/60" aria-hidden="true"></span>{{ __('After an assist') }} · {{ assistedPenalty }}</span>
              </p>
              <figcaption>
                <ul class="mt-3 space-y-1.5 text-sm text-neutral-300">
                  <li v-if="level.choices" class="flex items-center gap-2">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-md border border-brand-primary/50 bg-brand-primary/20 text-[10px] font-black text-white" aria-hidden="true">{{ choicesCount }}</span>
                    {{ __('Multiple choice on each answer, from the start') }}
                  </li>
                  <li v-for="marker in level.markers" :key="marker.kind" class="flex items-center gap-2">
                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 border-yellow-300 text-[10px] font-black text-yellow-300" aria-hidden="true">{{ marker.symbol }}</span>
                    {{ __(':assist at :seconds s', { assist: __(marker.label), seconds: secondsAt(marker.at) }) }}
                  </li>
                  <li v-if="!level.choices && !level.markers.length" class="flex items-center gap-2 text-emerald-300">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="h-5 w-5 shrink-0" aria-hidden="true">
                      <path fill-rule="evenodd" d="M12.416 3.376a.75.75 0 0 1 .208 1.04l-5 7.5a.75.75 0 0 1-1.154.114l-3-3a.75.75 0 0 1 1.06-1.06l2.353 2.353 4.493-6.74a.75.75 0 0 1 1.04-.207Z" clip-rule="evenodd" />
                    </svg>
                    {{ __('No assist: every answer you find scores in full.') }}
                  </li>
                </ul>
              </figcaption>
            </figure>
          </article>
        </div>
      </section>

      <!-- The assists -->
      <section id="assists" class="scroll-mt-24 space-y-4">
        <h2 class="text-2xl font-bold text-white">{{ __('The assists') }}</h2>
        <div class="rounded-2xl border border-brand-accent/30 bg-brand-accent/10 p-5">
          <h3 class="font-bold text-white">{{ __('Which answers get them?') }}</h3>
          <p class="mt-2 text-sm text-neutral-300">{{ __('The room chooses a main answer and, if it wants, a second one: by default the artist then the title, but a Disney room may prefer the movie then the character. First letters and the multiple choice only concern these answers; the main one gets its letters first. The other answers are found without letters, but the hint still counts for them.') }}</p>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
          <article class="flex flex-col rounded-2xl border border-slate-700 bg-gradient-to-br from-slate-800 to-slate-900 p-5">
            <h3 class="text-lg font-bold text-white">{{ __('The hint') }}</h3>
            <p class="mt-2 text-sm text-neutral-300">{{ __('When the track has one, a clue shows below the answer field. From then on, every answer of the track scores :penalty.', { penalty: assistedPenalty }) }}</p>
            <div class="mt-auto pt-4" aria-hidden="true">
              <p class="room-input-hint">
                <Icon name="hint" class="mt-0.5 h-4 w-4 shrink-0" />
                <span>{{ __('Released in 1982, the best-selling album of all time.') }}</span>
              </p>
            </div>
          </article>

          <article class="flex flex-col rounded-2xl border border-slate-700 bg-gradient-to-br from-slate-800 to-slate-900 p-5">
            <h3 class="text-lg font-bold text-white">{{ __('The first letters') }}</h3>
            <p class="mt-2 text-sm text-neutral-300">{{ __('The first letter of each word shows, with one box per letter. Only this answer is concerned: it scores :penalty.', { penalty: assistedPenalty }) }}</p>
            <div class="mt-auto pt-4" aria-hidden="true">
              <ul class="room-answer-chips">
                <li class="room-answer-chip room-answer-chip--letters">
                  <span class="room-answer-chip__type">{{ __('Title') }}</span>
                  <span class="room-letter-mask">
                    <span
                      v-for="(word, wordIndex) in [
                        ['B', '_', '_', '_', '_', '_'],
                        ['J', '_', '_', '_'],
                      ]"
                      :key="wordIndex"
                      class="room-letter-mask__word"
                    >
                      <span v-for="(char, charIndex) in word" :key="charIndex" :class="char === '_' ? 'room-letter-mask__slot' : 'room-letter-mask__letter'">{{ char === '_' ? '' : char }}</span>
                    </span>
                  </span>
                  <span class="room-points-share ml-2">{{ assistedPenalty }}</span>
                </li>
              </ul>
            </div>
          </article>

          <article class="flex flex-col rounded-2xl border border-brand-primary/40 bg-gradient-to-br from-slate-800 to-slate-900 p-5">
            <h3 class="text-lg font-bold text-white">
              {{ __('The multiple choice') }}
              <span class="ml-1 align-middle text-xs font-semibold text-emerald-300">{{ __('Easy') }}</span>
            </h3>
            <p class="mt-2 text-sm text-neutral-300">{{ __('The :button button next to an answer opens :count options. The right one finds the answer, which scores :penalty.', { button: __('4 choices'), count: choicesCount, penalty: choicesPenalty }) }}</p>
            <div class="mt-auto space-y-2 pt-4" aria-hidden="true">
              <ul class="room-answer-chips">
                <li class="room-answer-chip">
                  <span class="font-medium">{{ __('Artist') }} ?</span>
                  <span class="room-chip-choices-btn">
                    <span>{{ __('4 choices') }}</span>
                    <span class="room-chip-choices-btn__penalty">{{ choicesPenalty }}</span>
                  </span>
                </li>
              </ul>
              <div class="grid grid-cols-2 gap-1.5 rounded-lg border border-white/10 bg-brand-midnight p-1.5">
                <span v-for="option in EXAMPLE_OPTIONS.slice(0, choicesCount)" :key="option" class="truncate rounded-md px-2 py-1 text-xs" :class="option === 'Michael Jackson' ? 'bg-emerald-500/20 text-emerald-200 ring-1 ring-emerald-400/40' : 'bg-white/5 text-white/70'">{{ option }}</span>
              </div>
            </div>
          </article>
        </div>

        <div class="rounded-2xl border border-brand-primary/30 bg-brand-primary/10 p-5">
          <h3 class="font-bold text-white">{{ __('The multiple choice rules') }}</h3>
          <ul class="mt-3 space-y-3 text-sm text-neutral-300">
            <li class="flex flex-wrap items-center gap-x-3 gap-y-2">
              <span class="room-answer-chip room-answer-chip--found" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="room-answer-chip__check">
                  <path fill-rule="evenodd" d="M12.416 3.376a.75.75 0 0 1 .208 1.04l-5 7.5a.75.75 0 0 1-1.154.114l-3-3a.75.75 0 0 1 1.06-1.06l2.353 2.353 4.493-6.74a.75.75 0 0 1 1.04-.207Z" clip-rule="evenodd" />
                </svg>
                <span class="room-answer-chip__type">{{ __('Artist') }}</span>
                <span class="room-answer-chip__value">Michael Jackson</span>
              </span>
              <span class="room-answer-chip" aria-hidden="true">
                <span class="room-answer-chip__type">{{ __('Artist') }}</span>
                <span class="room-answer-chip__lost">{{ __('Missed') }}</span>
              </span>
              <span>{{ __('One try only: a wrong option and the answer is missed for this track.') }}</span>
            </li>
            <li>{{ __('Once open, the answer scores :penalty even if you type it in the answer field.', { penalty: choicesPenalty }) }}</li>
            <li>{{ __('An answer gets its first letters or its multiple choice, never both: the button goes away when its letters show, and they never show once it is open.') }}</li>
          </ul>
        </div>
      </section>

      <!-- Points -->
      <section id="points" class="scroll-mt-24 rounded-2xl border border-slate-700 bg-gradient-to-br from-slate-800 to-slate-900 p-6">
        <h2 class="text-2xl font-bold text-white">{{ __('How your answers score') }}</h2>
        <p class="mt-1 text-neutral-400">{{ __('For an answer worth :points points:', { points: EXAMPLE_ANSWER_POINTS }) }}</p>

        <dl class="mt-5 space-y-4">
          <div v-for="row in scoringRows" :key="row.key" class="grid gap-2 sm:grid-cols-[12rem_1fr] sm:items-center sm:gap-4">
            <dt>
              <span class="block font-semibold text-white">{{ __(row.title) }}</span>
              <span class="block text-xs text-neutral-400">{{ __(row.detail) }}</span>
            </dt>
            <dd class="flex items-center gap-3">
              <div class="h-3 flex-1 overflow-hidden rounded-full bg-white/5">
                <div class="h-full rounded-full" :class="row.bar" :style="{ width: `${row.share * 100}%` }"></div>
              </div>
              <span class="w-28 shrink-0 text-right text-sm font-bold tabular-nums" :class="row.text">
                {{ formatNumber(row.share * EXAMPLE_ANSWER_POINTS) }} pts<template v-if="row.bonus"> + {{ __('bonus') }}</template>
              </span>
            </dd>
          </div>
        </dl>

        <ul class="mt-6 space-y-2 text-sm text-neutral-300">
          <li>{{ __('An assist only costs points on the answers it concerns: the hint concerns every answer of the track, first letters only their own.') }}</li>
          <li>{{ __('In Expert, no assist ever shows: every answer scores in full, with its bonuses.') }}</li>
        </ul>

        <div class="mt-6 rounded-lg border-l-4 border-brand-secondary bg-brand-secondary/10 p-4">
          <h3 class="font-semibold text-white">{{ __('Ranking and ELO') }}</h3>
          <p class="mt-1 text-sm text-neutral-300">{{ __('The game ranking adds up all your points, assists included. The ELO and the room rankings only count the answers found without help: an easy level never inflates them, and playing Expert costs you nothing there.') }}</p>
        </div>
      </section>

      <!-- Change level -->
      <section id="change" class="scroll-mt-24 rounded-2xl border border-slate-700 bg-gradient-to-br from-slate-800 to-slate-900 p-6">
        <h2 class="text-2xl font-bold text-white">{{ __('Change your level') }}</h2>

        <ol class="mt-5 space-y-5">
          <li class="flex gap-4">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border-2 border-brand-accent/50 bg-brand-accent/15 font-bold text-brand-accent">1</span>
            <div class="space-y-3">
              <p class="text-neutral-300">{{ __('In a room with player levels, open the Your level button at the top of the room.') }}</p>
              <span class="room-action-btn room-level-trigger pointer-events-none" aria-hidden="true">
                <span class="text-[10px] text-white/50">{{ __('Your level') }}</span>
                <span class="room-level-trigger__value">{{ __('Medium') }}</span>
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-4 w-4 shrink-0 text-white/50">
                  <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                </svg>
              </span>
            </div>
          </li>
          <li class="flex gap-4">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border-2 border-brand-accent/50 bg-brand-accent/15 font-bold text-brand-accent">2</span>
            <p class="text-neutral-300">{{ __('Pick your level in each room: every room keeps its own, so you can be an expert in one theme and a beginner in another.') }}</p>
          </li>
          <li class="flex gap-4">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full border-2 border-brand-accent/50 bg-brand-accent/15 font-bold text-brand-accent">3</span>
            <div class="space-y-3">
              <p class="text-neutral-300">{{ __('During a game your level stays the same until the end: a change applies from the next game. Meanwhile, an icon next to the button reminds you.') }}</p>
              <span class="inline-flex items-center gap-2 text-sm text-amber-300" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5">
                  <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd" />
                </svg>
                {{ __('Level change pending') }}
              </span>
            </div>
          </li>
        </ol>
      </section>

      <!-- FAQ -->
      <section id="faq" class="scroll-mt-24 space-y-3">
        <h2 class="text-2xl font-bold text-white">{{ __('Questions') }}</h2>
        <details v-for="faq in faqs" :key="faq.question" class="group rounded-xl border border-slate-700 bg-slate-800/50 open:bg-slate-800/80">
          <summary class="flex cursor-pointer list-none items-center justify-between gap-4 p-4 font-semibold text-white">
            {{ __(faq.question) }}
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="h-5 w-5 shrink-0 text-white/50 transition-transform group-open:rotate-180" aria-hidden="true">
              <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
            </svg>
          </summary>
          <p class="px-4 pb-4 text-sm text-neutral-300">{{ __(faq.answer) }}</p>
        </details>
      </section>

      <!-- Related -->
      <div class="flex flex-wrap justify-center gap-x-6 gap-y-2 pt-4 text-sm">
        <Link :href="route('docs.howto')" class="text-brand-accent hover:text-brand-accent-light">{{ __('How to play') }}</Link>
        <Link :href="route('docs.elo')" class="text-brand-accent hover:text-brand-accent-light">{{ __('ELO') }}</Link>
        <Link :href="route('docs.index')" class="text-brand-accent hover:text-brand-accent-light">{{ __('Back to the documentation') }}</Link>
      </div>
    </div>
  </AppLayout>
</template>
