<script setup>
import { computed, nextTick, ref } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'
import ChallengeArena from './partials/ChallengeArena.vue'
import ChallengeResults from './partials/ChallengeResults.vue'
import { useChallengeAudio } from '@/composables/useChallengeAudio'
import { useTranslate } from '@/composables/useTranslate'

const props = defineProps({
  duel: { type: Object, required: true },
  total: { type: Number, required: true },
  state: { type: String, required: true },
  summary: { type: Object, default: null },
  questionSeconds: { type: Number, required: true },
})

const __ = useTranslate()
const page = usePage()
const audio = useChallengeAudio()

const CONFETTI_COLORS = ['--color-joy-coral', '--color-joy-gold', '--color-joy-mint', '--color-joy-violet']

const phase = ref(props.state === 'finished' ? 'finished' : props.state)
const currentDuel = ref(props.duel)
const finalSummary = ref(props.summary)
const linkStatus = ref('')
const verdictHeading = ref(null)

const numberFormat = new Intl.NumberFormat(page.props.locale)
const me = computed(() => currentDuel.value.me)
const rival = computed(() => currentDuel.value.rival)
const isGuestAccount = computed(() => Boolean(page.props.auth.user?.is_guest))
const isCreator = computed(() => currentDuel.value.is_creator)
const status = computed(() => currentDuel.value.status)
const isResolved = computed(() => ['win', 'loss', 'draw'].includes(status.value))
const targetScore = computed(() => (rival.value?.finished ? rival.value.score : null))

const verdict = computed(() => {
  if (status.value === 'win') return { title: __('Victory!'), text: __('You won against :name. Nicely played!', { name: rival.value?.name }), tone: 'text-joy-mint' }
  if (status.value === 'loss') return { title: __('Defeat…'), text: __(':name takes this round. Rematch?', { name: rival.value?.name }), tone: 'text-joy-coral' }

  return { title: __('Perfect draw!'), text: __('Same score to the point. Rematch?'), tone: 'text-joy-gold' }
})

const confetti = computed(() =>
  Array.from({ length: 42 }, (_, index) => ({
    left: `${(index * 37) % 100}%`,
    color: `rgb(var(${CONFETTI_COLORS[index % CONFETTI_COLORS.length]}))`,
    delay: `${(index % 7) * 0.08}s`,
    x: `${((index * 53) % 160) - 80}px`,
    r: `${360 + ((index * 97) % 540)}deg`,
  })),
)

const comparison = computed(() => {
  const mine = finalSummary.value?.results?.questions ?? []
  const theirs = finalSummary.value?.rival_results?.questions ?? []

  return mine.map((question, index) => ({
    title: question.title,
    artist: question.artist,
    mine: question.points,
    theirs: theirs[index]?.points ?? 0,
  }))
})

const highlights = computed(() => {
  if (!isResolved.value) return []

  return [{ label: __('Result'), value: status.value === 'win' ? __('Won') : status.value === 'loss' ? __('Lost') : __('Draw'), icon: status.value === 'win' ? 'trophy' : null }]
})

function start() {
  audio.unlock()
  phase.value = 'playing'
}

async function onFinished(summary) {
  finalSummary.value = summary
  currentDuel.value = summary.duel
  phase.value = 'finished'
  window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: no-preference)').matches ? 'smooth' : 'auto' })
  await nextTick()
  verdictHeading.value?.focus({ preventScroll: true })
}

async function shareLink() {
  linkStatus.value = ''
  const payload = {
    title: __('Blinest duel'),
    text: targetScore.value === null && me.value?.finished ? __('I scored :score points on this blind test. Think you can beat that?', { score: numberFormat.format(me.value.score) }) : __('Blind test duel on Blinest. You in?'),
    url: currentDuel.value.url,
  }

  if (navigator.share) {
    try {
      await navigator.share(payload)

      return
    } catch (error) {
      if (error?.name === 'AbortError') return
    }
  }

  try {
    await navigator.clipboard.writeText(currentDuel.value.url)
    linkStatus.value = __('Link copied!')
  } catch {
    linkStatus.value = __('Copy failed, select the link manually.')
  }
}

function selectLink(event) {
  event.target.select()
}
</script>

<template>
  <AppLayout>
    <div class="mx-auto flex max-w-3xl flex-col" :class="phase === 'playing' ? 'gap-3 sm:px-4 sm:py-2' : 'gap-6 px-4 py-8'">
      <Link v-if="state !== 'needs_account'" :href="route('challenges.index')" :class="{ 'max-sm:hidden': phase === 'playing' }" class="inline-flex w-fit items-center gap-2 text-sm text-white/60 transition hover:text-white">
        <LucideIcon name="arrow-right" icon-class="h-4 w-4 rotate-180" />
        {{ __('Challenges') }}
      </Link>

      <!-- Versus header -->
      <section v-if="phase !== 'playing'" class="arena arena--duel relative p-6 sm:p-10">
        <div v-if="phase === 'finished' && status === 'win'" class="confetti" aria-hidden="true">
          <span v-for="(piece, index) in confetti" :key="index" :style="{ left: piece.left, background: piece.color, '--confetti-delay': piece.delay, '--confetti-x': piece.x, '--confetti-r': piece.r }" />
        </div>

        <p class="arena-kicker">
          <LucideIcon name="swords" icon-class="h-3.5 w-3.5" />
          {{ __('Duel') }} · {{ __(':count excerpts', { count: total }) }}
        </p>

        <div class="versus mt-8">
          <div class="versus__player">
            <template v-if="me">
              <img :src="me.photo" alt="" class="versus__avatar versus__avatar--me" />
              <span class="max-w-full truncate text-sm font-semibold text-white"
                >{{ me.name }} <span class="font-normal text-white/50">({{ __('you') }})</span></span
              >
              <span v-if="me.finished" class="text-2xl font-bold tabular-nums text-joy-mint">{{ numberFormat.format(me.score) }}</span>
            </template>
            <template v-else>
              <img :src="rival.photo" alt="" class="versus__avatar versus__avatar--rival" />
              <span class="max-w-full truncate text-sm font-semibold text-white">{{ rival.name }}</span>
              <span v-if="rival.finished" class="text-2xl font-bold tabular-nums text-joy-coral">{{ numberFormat.format(rival.score) }}</span>
            </template>
          </div>

          <span class="versus__badge">VS</span>

          <div class="versus__player">
            <template v-if="me && rival">
              <img :src="rival.photo" alt="" class="versus__avatar versus__avatar--rival" />
              <span class="max-w-full truncate text-sm font-semibold text-white">{{ rival.name }}</span>
              <span v-if="rival.finished" class="text-2xl font-bold tabular-nums text-joy-coral">{{ numberFormat.format(rival.score) }}</span>
              <span v-else class="status-pill status-pill--neutral"><LucideIcon name="clock" icon-class="h-3 w-3" /> {{ __('Not played yet') }}</span>
            </template>
            <template v-else>
              <span class="versus__avatar versus__avatar--empty"><span class="text-2xl font-bold">?</span></span>
              <span class="text-sm font-semibold text-white/70">{{ me ? __('Your rival') : __('You?') }}</span>
            </template>
          </div>
        </div>

        <!-- Invitation for visitors without an account -->
        <div v-if="phase === 'needs_account'" class="mt-10 text-center">
          <h1 class="challenge-display">
            {{ __(':name challenges you', { name: rival.name }) }}
            <span class="challenge-gradient-text block">{{ __('to a duel. You in?') }}</span>
          </h1>
          <p class="mx-auto mt-4 max-w-md text-white/70">{{ __(':count excerpts, :seconds seconds each, 4 choices. Exactly the same as your rival. Best score wins, period.', { count: total, seconds: questionSeconds }) }}</p>
          <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
            <Link :href="isGuestAccount ? route('guest.to-register') : route('register')" class="challenge-cta challenge-cta--duel">
              {{ __('Create my free account') }}
              <LucideIcon name="arrow-right" icon-class="h-5 w-5" />
            </Link>
            <Link :href="isGuestAccount ? route('guest.to-login') : route('login')" class="challenge-ghost !min-h-[52px] !rounded-2xl">{{ __('I already have an account') }}</Link>
          </div>
          <p class="mt-4 text-xs text-white/50">{{ __('Come back to this link once logged in to take up the challenge.') }}</p>
        </div>

        <!-- Ready -->
        <div v-else-if="phase === 'ready' || phase === 'in_progress'" class="mt-10 text-center">
          <h1 class="challenge-display">
            <template v-if="isCreator">{{ __('Your duel is ready. Set the score.') }}</template>
            <template v-else>{{ __(':name is waiting for you. Bring it.', { name: rival.name }) }}</template>
          </h1>
          <p class="mx-auto mt-4 max-w-md text-white/70">
            <template v-if="isCreator">{{ __('Play first, then send the link. Your rival gets exactly the same excerpts: no excuses.') }}</template>
            <template v-else-if="targetScore !== null">{{ __(':score points to beat. Same excerpts. Show them.', { score: numberFormat.format(targetScore) }) }}</template>
            <template v-else>{{ __('Same excerpts for both of you. Your move.') }}</template>
          </p>
          <div class="mt-8 flex flex-col items-center gap-3">
            <button type="button" class="challenge-cta challenge-cta--duel w-full sm:w-auto sm:min-w-[16rem]" @click="start">
              <LucideIcon name="play" icon-class="h-5 w-5" />
              {{ phase === 'in_progress' ? __('Resume the duel') : __('Start the duel') }}
            </button>
            <p class="text-sm text-white/55">{{ __('Turn it up: the clock starts with the music.') }}</p>
          </div>
        </div>

        <!-- Closed -->
        <div v-else-if="phase === 'closed'" class="mt-10 text-center">
          <h1 class="challenge-display">{{ __('Too late for this duel.') }}</h1>
          <p class="mx-auto mt-4 max-w-md text-white/70">{{ __('It expired or both spots are taken. Start your own.') }}</p>
          <Link :href="route('duels.store')" method="post" as="button" class="challenge-cta challenge-cta--duel mt-8">
            <LucideIcon name="swords" icon-class="h-5 w-5" />
            {{ __('Start a new duel') }}
          </Link>
        </div>

        <!-- Finished -->
        <div v-else-if="phase === 'finished'" class="mt-10 text-center">
          <template v-if="isResolved">
            <h1 ref="verdictHeading" tabindex="-1" class="challenge-display focus:outline-none" :class="verdict.tone">{{ verdict.title }}</h1>
            <p class="mt-3 text-white/70">{{ verdict.text }}</p>
          </template>
          <template v-else>
            <h1 ref="verdictHeading" tabindex="-1" class="challenge-display focus:outline-none">
              {{ status === 'waiting_join' ? __('Score set. Now pass the link around!') : __(":name hasn't played yet", { name: rival?.name }) }}
            </h1>
            <p class="mx-auto mt-3 max-w-md text-white/70">
              {{ status === 'waiting_join' ? __('Whoever opens the link first becomes your rival. They have 7 days to do better.') : __('As soon as they play, the verdict drops here.') }}
            </p>
            <div class="mx-auto mt-6 flex max-w-lg flex-col gap-2 sm:flex-row">
              <label class="sr-only" for="duel-link">{{ __('Duel link') }}</label>
              <input id="duel-link" :value="currentDuel.url" readonly class="min-h-[52px] flex-1 rounded-2xl border border-white/15 bg-brand-midnight/70 px-4 text-sm text-white/80 focus:border-joy-mint focus:outline-none focus:ring-2 focus:ring-joy-mint/40" @focus="selectLink" />
              <button type="button" class="challenge-cta challenge-cta--duel" @click="shareLink">
                <LucideIcon name="link" icon-class="h-5 w-5" />
                {{ __('Send the link') }}
              </button>
            </div>
            <p class="mt-2 min-h-[1.25rem] text-sm text-joy-mint" role="status">{{ linkStatus }}</p>
          </template>
        </div>
      </section>

      <!-- Playing -->
      <ChallengeArena v-if="phase === 'playing'" :code="duel.code" :total="total" variant="duel" :target="targetScore" @finished="onFinished" />

      <!-- Comparison & results -->
      <template v-if="phase === 'finished' && finalSummary">
        <section v-if="isResolved && finalSummary.rival_results" class="rounded-3xl border border-white/10 bg-brand-deep p-5 sm:p-6" aria-labelledby="duel-comparison-title">
          <h2 id="duel-comparison-title" class="mb-2 text-lg font-semibold text-white">{{ __('Excerpt by excerpt') }}</h2>
          <div class="versus-row !border-t-0 text-xs font-semibold uppercase tracking-[0.14em] text-white/50">
            <span>{{ me?.name }}</span>
            <span />
            <span class="text-right">{{ rival?.name }}</span>
          </div>
          <div v-for="(row, index) in comparison" :key="index" class="versus-row">
            <div class="flex items-center gap-2">
              <span class="w-10 text-sm font-bold tabular-nums" :class="row.mine > row.theirs ? 'text-joy-mint' : 'text-white/60'">{{ row.mine }}</span>
              <span class="versus-bar flex-1 bg-joy-mint/70" :style="{ maxWidth: `${(row.mine / 300) * 100}%` }" aria-hidden="true" />
            </div>
            <span class="max-w-[9rem] truncate text-center text-xs text-white/70 sm:max-w-[14rem]" :title="`${row.title} · ${row.artist}`">{{ row.title }}</span>
            <div class="flex items-center justify-end gap-2">
              <span class="versus-bar flex-1 bg-joy-coral/70" :style="{ maxWidth: `${(row.theirs / 300) * 100}%` }" aria-hidden="true" />
              <span class="w-10 text-right text-sm font-bold tabular-nums" :class="row.theirs > row.mine ? 'text-joy-coral' : 'text-white/60'">{{ row.theirs }}</span>
            </div>
          </div>
        </section>

        <ChallengeResults :results="finalSummary.results" variant="duel" :kicker="__('Duel')" :highlights="highlights" :share-title="isResolved ? __('Blinest duel against :name', { name: rival?.name }) : __('Blinest duel')" :share-line="isResolved ? highlights[0]?.value : ''" :share-url="currentDuel.url">
          <template #actions>
            <Link v-if="isResolved" :href="route('duels.rematch', currentDuel.code)" method="post" as="button" class="challenge-ghost flex-1 !min-h-[52px] !rounded-2xl">
              <LucideIcon name="rematch" icon-class="h-5 w-5" />
              {{ __('Rematch') }}
            </Link>
          </template>
        </ChallengeResults>
      </template>
    </div>
  </AppLayout>
</template>
