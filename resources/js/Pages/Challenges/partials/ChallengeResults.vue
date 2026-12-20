<script setup>
import { computed, onMounted, ref } from 'vue'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'
import { useTranslate } from '@/composables/useTranslate'

const props = defineProps({
  results: { type: Object, required: true },
  variant: { type: String, default: 'daily' },
  kicker: { type: String, required: true },
  /** Highlight shown next to the score (rank, outcome…). */
  highlights: { type: Array, default: () => [] },
  shareTitle: { type: String, required: true },
  shareLine: { type: String, default: '' },
  shareUrl: { type: String, required: true },
  /** Practice runs are not worth sharing: they are not on the ranking. */
  shareable: { type: Boolean, default: true },
})

const __ = useTranslate()

const FAST_ANSWER_MS = 5000

const displayedScore = ref(props.results.score)
const shareStatus = ref('')
const numberFormat = new Intl.NumberFormat(typeof document !== 'undefined' ? document.documentElement.lang || undefined : undefined)

const cells = computed(() =>
  props.results.questions.map((question) => ({
    ...question,
    kind: question.correct ? (question.ms !== null && question.ms <= FAST_ANSWER_MS ? 'fast' : 'correct') : 'wrong',
  })),
)

const shareText = computed(() => {
  const grid = cells.value.map((cell) => (cell.correct ? '🟩' : '🟥')).join('')
  const scoreLine = [`${numberFormat.format(props.results.score)} pts`, `${props.results.correct_count}/${props.results.total}`, props.shareLine].filter(Boolean).join(' · ')

  return `${props.shareTitle}\n${scoreLine}\n${grid}`
})

function countUp() {
  const prefersMotion = window.matchMedia('(prefers-reduced-motion: no-preference)').matches
  if (!prefersMotion || props.results.score === 0) return

  const duration = 1100
  const start = performance.now()
  const step = (now) => {
    const progress = Math.min(1, (now - start) / duration)
    const eased = 1 - Math.pow(1 - progress, 3)
    displayedScore.value = Math.round(props.results.score * eased)
    if (progress < 1) requestAnimationFrame(step)
  }
  displayedScore.value = 0
  requestAnimationFrame(step)
}

async function share() {
  shareStatus.value = ''
  const payload = { title: props.shareTitle, text: shareText.value, url: props.shareUrl }

  if (navigator.share && (!navigator.canShare || navigator.canShare(payload))) {
    try {
      await navigator.share(payload)

      return
    } catch (error) {
      if (error?.name === 'AbortError') return
    }
  }

  try {
    await navigator.clipboard.writeText(`${shareText.value}\n${props.shareUrl}`)
    shareStatus.value = __('Copied! Paste it wherever you like.')
  } catch {
    shareStatus.value = __('Copy failed, select the link manually.')
  }
}

onMounted(countUp)
</script>

<template>
  <div class="flex flex-col gap-6">
    <article class="result-ticket" :class="{ 'result-ticket--duel': variant === 'duel' }">
      <div class="result-ticket__inner">
        <div class="flex items-start justify-between gap-4">
          <p class="arena-kicker">
            <LucideIcon :name="variant === 'duel' ? 'swords' : 'calendar-days'" icon-class="h-3.5 w-3.5" />
            {{ kicker }}
          </p>
          <span class="text-sm font-bold tracking-tight text-white/80">Blinest</span>
        </div>

        <div class="mt-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
          <div>
            <p class="text-xs font-semibold uppercase tracking-[0.14em] text-white/55">{{ __('Score') }}</p>
            <p class="challenge-gradient-text text-6xl font-bold tabular-nums leading-none sm:text-7xl" :class="{ 'challenge-gradient-text--duel': variant === 'duel' }">
              {{ numberFormat.format(displayedScore) }}
            </p>
          </div>
          <dl class="flex flex-wrap gap-2">
            <div class="hub-stat">
              <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ __('Found') }}</dt>
              <dd class="text-xl font-bold tabular-nums text-white">{{ results.correct_count }}/{{ results.total }}</dd>
            </div>
            <div v-for="highlight in highlights" :key="highlight.label" class="hub-stat">
              <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ highlight.label }}</dt>
              <dd class="flex items-center gap-1 text-xl font-bold tabular-nums text-white">
                <LucideIcon v-if="highlight.icon" :name="highlight.icon" icon-class="h-4 w-4 text-joy-gold" />
                {{ highlight.value }}
              </dd>
            </div>
            <div v-if="results.xp > 0" class="hub-stat">
              <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ __('XP earned') }}</dt>
              <dd class="text-xl font-bold tabular-nums text-joy-mint">+{{ results.xp }}</dd>
            </div>
          </dl>
        </div>

        <div class="result-ticket__perforation" aria-hidden="true" />

        <ol class="result-grid" :aria-label="__('Answers per excerpt')">
          <li v-for="(cell, index) in cells" :key="index" class="result-cell" :class="`result-cell--${cell.kind}`" :style="{ '--cell-index': index }">
            <LucideIcon :name="cell.kind === 'fast' ? 'zap' : cell.correct ? 'check' : 'x'" icon-class="h-3.5 w-3.5 sm:h-4 sm:w-4" />
            <span class="sr-only">{{ __('Excerpt :number', { number: index + 1 }) }}: {{ cell.correct ? __('found') : __('missed') }}</span>
          </li>
        </ol>
        <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-xs text-white/50">
          <span class="inline-flex items-center gap-1"><LucideIcon name="zap" icon-class="h-3 w-3 text-joy-gold" /> {{ __('Found in under 5 s') }}</span>
          <span class="inline-flex items-center gap-1"><LucideIcon name="check" icon-class="h-3 w-3 text-joy-mint" /> {{ __('found') }}</span>
          <span class="inline-flex items-center gap-1"><LucideIcon name="x" icon-class="h-3 w-3" /> {{ __('missed') }}</span>
        </p>

        <div class="mt-6 flex flex-col gap-3 sm:flex-row">
          <button v-if="shareable" type="button" class="challenge-cta flex-1" :class="{ 'challenge-cta--duel': variant === 'duel' }" @click="share">
            <LucideIcon name="share" icon-class="h-5 w-5" />
            {{ __('Share my score') }}
          </button>
          <slot name="actions" />
        </div>
        <p v-if="shareable" class="mt-2 min-h-[1.25rem] text-center text-sm text-joy-mint" role="status">{{ shareStatus }}</p>
      </div>
    </article>

    <details class="group rounded-2xl border border-white/10 bg-brand-deep">
      <summary class="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-4 text-sm font-semibold text-white">
        {{ __('Review the :count excerpts', { count: results.total }) }}
        <LucideIcon name="arrow-right" icon-class="h-4 w-4 text-white/50 transition-transform group-open:rotate-90" />
      </summary>
      <ol class="divide-y divide-white/5 border-t border-white/5">
        <li v-for="(cell, index) in cells" :key="index" class="flex items-center gap-3 px-5 py-3">
          <span class="w-5 shrink-0 text-xs font-semibold tabular-nums text-white/40">{{ index + 1 }}</span>
          <img v-if="cell.artwork_url" :src="cell.artwork_url" alt="" class="h-11 w-11 shrink-0 rounded-lg object-cover" loading="lazy" />
          <span v-else class="grid h-11 w-11 shrink-0 place-items-center rounded-lg bg-white/5 text-white/30"><LucideIcon name="music" icon-class="h-5 w-5" /></span>
          <span class="min-w-0 flex-1">
            <span class="block truncate text-sm font-semibold text-white">{{ cell.title }}</span>
            <span class="block truncate text-xs text-white/55">{{ cell.artist }}</span>
          </span>
          <span v-if="cell.correct && cell.ms !== null" class="hidden text-xs tabular-nums text-white/45 sm:inline">{{ (cell.ms / 1000).toFixed(1) }} s</span>
          <span class="status-pill tabular-nums" :class="cell.correct ? 'status-pill--win' : 'status-pill--neutral'">
            {{ cell.correct ? `+${cell.points}` : '0' }}
          </span>
        </li>
      </ol>
    </details>
  </div>
</template>
