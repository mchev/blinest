<script setup>
import { computed, nextTick, ref } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'
import ChallengeArena from './partials/ChallengeArena.vue'
import ChallengeResults from './partials/ChallengeResults.vue'
import DailyLeaderboard from './partials/DailyLeaderboard.vue'
import { useChallengeAudio } from '@/composables/useChallengeAudio'
import { useCountdown } from '@/composables/useCountdown'
import { useTranslate } from '@/composables/useTranslate'

const props = defineProps({
  challenge: { type: Object, required: true },
  state: { type: String, required: true },
  streak: { type: Number, default: 0 },
  summary: { type: Object, default: null },
  rules: { type: Object, required: true },
})

const __ = useTranslate()
const page = usePage()
const audio = useChallengeAudio()

const phase = ref(props.state === 'finished' ? 'finished' : 'intro')
const finalSummary = ref(props.summary)
const practiceSummary = ref(null)
const practiceRun = ref(0)
const resultsHeading = ref(null)

const { label: nextChallengeIn } = useCountdown(
  () => props.challenge.resets_at,
  () => router.reload(),
)

const longDate = computed(() => new Intl.DateTimeFormat(page.props.locale, { weekday: 'long', day: 'numeric', month: 'long' }).format(new Date(`${props.challenge.date}T12:00:00`)))
const shortDate = computed(() => new Intl.DateTimeFormat(page.props.locale, { day: 'numeric', month: 'long' }).format(new Date(`${props.challenge.date}T12:00:00`)))
const currentStreak = computed(() => finalSummary.value?.streak ?? props.streak)

const highlights = computed(() => {
  if (!finalSummary.value) return []

  return [
    { label: __('Rank'), value: `#${finalSummary.value.rank}`, icon: finalSummary.value.rank <= 3 ? 'trophy' : null },
    { label: __('Streak'), value: __(':count d', { count: finalSummary.value.streak }), icon: 'flame' },
  ]
})

const practiceHighlights = computed(() => {
  if (!finalSummary.value) return []

  return [{ label: __('Official score'), value: new Intl.NumberFormat(page.props.locale).format(finalSummary.value.results.score), icon: null }]
})

const ruleItems = computed(() => [
  { icon: 'timer', color: 'var(--color-joy-mint)', title: __(':seconds seconds per excerpt', { seconds: props.rules.question_seconds }), text: __('Four choices, only one is right. No room for error.') },
  { icon: 'zap', color: 'var(--color-joy-gold)', title: __('Speed pays'), text: __('Up to +:speed points for a lightning answer.', { speed: props.rules.speed }) },
  { icon: 'flame', color: 'var(--color-joy-coral)', title: __('Go for combos'), text: __('Each right answer in a row is worth +:step more (up to +:max).', { step: props.rules.combo_step, max: props.rules.combo_step * props.rules.combo_max }) },
])

function start() {
  audio.unlock()
  phase.value = 'playing'
}

function startPractice() {
  audio.unlock()
  practiceSummary.value = null
  practiceRun.value++
  phase.value = 'practicing'
}

function backToResults() {
  practiceSummary.value = null
}

async function onFinished(summary) {
  if (phase.value === 'practicing') {
    practiceSummary.value = summary
  } else {
    finalSummary.value = summary
  }
  phase.value = 'finished'
  window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: no-preference)').matches ? 'smooth' : 'auto' })
  await nextTick()
  resultsHeading.value?.focus({ preventScroll: true })
}
</script>

<template>
  <AppLayout>
    <div class="mx-auto flex max-w-3xl flex-col" :class="phase === 'playing' || phase === 'practicing' ? 'gap-3 sm:px-4 sm:py-2' : 'gap-6 px-4 py-8'">
      <Link :href="route('challenges.index')" :class="{ 'max-sm:hidden': phase === 'playing' || phase === 'practicing' }" class="inline-flex w-fit items-center gap-2 text-sm text-white/60 transition hover:text-white">
        <LucideIcon name="arrow-right" icon-class="h-4 w-4 rotate-180" />
        {{ __('Challenges') }}
      </Link>

      <!-- Intro -->
      <section v-if="phase === 'intro'" class="arena p-6 sm:p-10">
        <div class="flex flex-wrap items-center gap-2">
          <p class="arena-kicker">
            <LucideIcon name="calendar-days" icon-class="h-3.5 w-3.5" />
            {{ __('Daily challenge') }}
          </p>
          <p class="arena-kicker capitalize">{{ longDate }}</p>
        </div>

        <h1 class="challenge-display mt-6">
          {{ __(':count excerpts.', { count: challenge.total }) }}
          <span class="challenge-gradient-text block">{{ __('Everyone on equal terms.') }}</span>
        </h1>
        <p class="mt-4 max-w-xl text-base text-white/70">{{ __('One shot, no second chance. Name it faster than the others and climb today\'s ranking.') }}</p>

        <dl class="mt-8 grid grid-cols-3 gap-2 sm:gap-3">
          <div class="hub-stat">
            <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ __('Games played') }}</dt>
            <dd class="mt-1 text-2xl font-bold tabular-nums text-white">{{ challenge.players }}</dd>
          </div>
          <div class="hub-stat">
            <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ __('Streak') }}</dt>
            <dd class="mt-1 flex items-center gap-1 text-2xl font-bold tabular-nums text-white">
              <LucideIcon name="flame" icon-class="h-5 w-5" :class="currentStreak > 0 ? 'text-joy-coral' : 'text-white/30'" />
              {{ currentStreak }}
            </dd>
          </div>
          <div class="hub-stat">
            <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ __('Ends in') }}</dt>
            <dd class="mt-1 text-2xl font-bold tabular-nums text-white">{{ nextChallengeIn }}</dd>
          </div>
        </dl>

        <ul class="mt-6 grid gap-3 sm:grid-cols-3">
          <li v-for="rule in ruleItems" :key="rule.icon" class="rule-chip sm:flex-col" :style="{ '--rule-color': rule.color }">
            <span class="rule-chip__icon"><LucideIcon :name="rule.icon" icon-class="h-5 w-5" /></span>
            <span>
              <span class="block text-sm font-semibold text-white">{{ rule.title }}</span>
              <span class="mt-0.5 block text-sm text-white/60">{{ rule.text }}</span>
            </span>
          </li>
        </ul>

        <div class="mt-8 flex flex-col items-center gap-3 sm:flex-row">
          <button type="button" class="challenge-cta w-full sm:w-auto sm:min-w-[16rem]" @click="start">
            <LucideIcon name="play" icon-class="h-5 w-5" />
            {{ state === 'in_progress' ? __('Resume the challenge') : __('Let\'s go') }}
          </button>
          <p class="text-sm text-white/55">{{ __('Turn it up: the clock starts with the music.') }}</p>
        </div>
      </section>

      <!-- Playing -->
      <ChallengeArena v-else-if="phase === 'playing'" :code="challenge.code" :total="challenge.total" variant="daily" @finished="onFinished" />

      <!-- Practice replay -->
      <template v-else-if="phase === 'practicing'">
        <p class="flex items-center gap-2 rounded-2xl border border-white/10 bg-white/5 px-4 py-3 text-sm text-white/70 max-sm:py-2 max-sm:text-xs" role="note">
          <LucideIcon name="rematch" icon-class="h-4 w-4 shrink-0" />
          {{ __('Replay for fun: this run does not count toward the ranking, streak or XP.') }}
        </p>
        <ChallengeArena :key="practiceRun" :code="challenge.code" :total="challenge.total" variant="daily" practice @finished="onFinished" />
      </template>

      <!-- Practice results -->
      <template v-else-if="practiceSummary">
        <h1 ref="resultsHeading" tabindex="-1" class="challenge-display focus:outline-none">
          {{ __('Just for fun!') }}
          <span class="mt-1 block text-base font-normal text-white/60">{{ __('This replay does not count toward the ranking, streak or XP.') }}</span>
        </h1>

        <ChallengeResults :key="`practice-${practiceRun}`" :results="practiceSummary.results" variant="daily" :kicker="__('Replay for fun · :date', { date: shortDate })" :highlights="practiceHighlights" :shareable="false" :share-title="__('Blinest daily challenge, :date', { date: shortDate })" :share-url="route('challenges.daily')">
          <template #actions>
            <button type="button" class="challenge-cta flex-1" @click="startPractice">
              <LucideIcon name="rematch" icon-class="h-5 w-5" />
              {{ __('Replay for fun') }}
            </button>
            <button type="button" class="challenge-ghost flex-1 !min-h-[52px] !rounded-2xl" @click="backToResults">
              <LucideIcon name="trophy" icon-class="h-5 w-5" />
              {{ __('Back to my results') }}
            </button>
          </template>
        </ChallengeResults>
      </template>

      <!-- Finished -->
      <template v-else-if="finalSummary">
        <h1 ref="resultsHeading" tabindex="-1" class="challenge-display focus:outline-none">
          {{ __('Done and dusted!') }}
          <span class="mt-1 block text-base font-normal text-white/60">
            {{ __('Next challenge in') }} <span class="font-semibold tabular-nums text-white">{{ nextChallengeIn }}</span>
          </span>
        </h1>

        <ChallengeResults :results="finalSummary.results" variant="daily" :kicker="__('Daily challenge of :date', { date: shortDate })" :highlights="highlights" :share-title="__('Blinest daily challenge, :date', { date: shortDate })" :share-line="`#${finalSummary.rank}/${finalSummary.players}`" :share-url="route('challenges.daily')">
          <template #actions>
            <button type="button" class="challenge-ghost flex-1 !min-h-[52px] !rounded-2xl" @click="startPractice">
              <LucideIcon name="rematch" icon-class="h-5 w-5" />
              {{ __('Replay for fun') }}
            </button>
            <Link :href="route('duels.store')" method="post" as="button" class="challenge-ghost flex-1 !min-h-[52px] !rounded-2xl">
              <LucideIcon name="swords" icon-class="h-5 w-5" />
              {{ __('Challenge someone') }}
            </Link>
          </template>
        </ChallengeResults>

        <section class="rounded-3xl border border-white/10 bg-brand-deep p-5 sm:p-6" aria-labelledby="daily-ranking-title">
          <div class="mb-4 flex items-baseline justify-between gap-3">
            <h2 id="daily-ranking-title" class="text-lg font-semibold text-white">{{ __("Today's ranking") }}</h2>
            <p class="text-sm text-white/55">{{ __('Games played: :count', { count: finalSummary.players }) }}</p>
          </div>
          <DailyLeaderboard :list="finalSummary.leaderboard" :current-user-id="page.props.auth.user?.id" />
        </section>
      </template>
    </div>
  </AppLayout>
</template>
