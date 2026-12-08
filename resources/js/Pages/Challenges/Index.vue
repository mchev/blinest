<script setup>
import { computed } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'
import DailyLeaderboard from './partials/DailyLeaderboard.vue'
import { useCountdown } from '@/composables/useCountdown'
import { useTranslate } from '@/composables/useTranslate'

const props = defineProps({
  daily: { type: Object, default: null },
  canPlay: { type: Boolean, default: false },
  streak: { type: Number, default: 0 },
  duelRecord: { type: Object, required: true },
  duels: { type: Array, default: () => [] },
})

const __ = useTranslate()
const page = usePage()
const numberFormat = new Intl.NumberFormat(page.props.locale)

const { label: dailyEndsIn } = useCountdown(
  () => props.daily?.resets_at ?? new Date().toISOString(),
  () => props.daily && router.reload(),
)

const isGuestAccount = computed(() => Boolean(page.props.auth.user?.is_guest))
const registerUrl = computed(() => (isGuestAccount.value ? route('guest.to-register') : route('register')))

const totalDuels = computed(() => props.duelRecord.wins + props.duelRecord.losses + props.duelRecord.draws)

const STATUS = {
  your_turn: { label: 'Your turn', className: 'status-pill--turn', icon: 'play' },
  waiting_join: { label: 'Link to send', className: 'status-pill--neutral', icon: 'link' },
  waiting_rival: { label: 'Waiting', className: 'status-pill--neutral', icon: 'clock' },
  win: { label: 'Won', className: 'status-pill--win', icon: 'trophy' },
  loss: { label: 'Lost', className: 'status-pill--loss', icon: 'x' },
  draw: { label: 'Draw', className: 'status-pill--neutral', icon: 'swords' },
  expired: { label: 'Expired', className: 'status-pill--neutral', icon: 'clock' },
}

function statusOf(duel) {
  return STATUS[duel.status] ?? STATUS.expired
}
</script>

<template>
  <AppLayout>
    <div class="mx-auto flex max-w-5xl flex-col gap-8 px-4 py-8">
      <header class="flex flex-col gap-3">
        <p class="game-section-kicker">{{ __('New') }}</p>
        <h1 class="challenge-display">
          {{ __('Challenges') }}
          <span class="challenge-gradient-text block">{{ __('Prove you\'ve got the ear.') }}</span>
        </h1>
        <p class="max-w-2xl text-white/70">{{ __('Every day, 10 excerpts to measure up against everyone. And to settle a debate with someone close, there\'s the duel. Every point counts toward your level.') }}</p>
        <p v-if="!canPlay" class="w-fit rounded-xl border border-joy-gold/30 bg-joy-gold/10 px-4 py-2 text-sm text-joy-gold">{{ __('Create your account to enter the arena: your scores, your streak and your wins stay on your profile.') }}</p>
      </header>

      <div class="grid gap-6 lg:grid-cols-2">
        <!-- Daily challenge -->
        <section class="hub-card hub-card--daily" aria-labelledby="hub-daily-title">
          <div class="flex items-center justify-between gap-3">
            <p class="arena-kicker">
              <LucideIcon name="calendar-days" icon-class="h-3.5 w-3.5" />
              {{ __('Resets at midnight') }}
            </p>
            <p class="inline-flex items-center gap-1.5 text-sm font-semibold tabular-nums text-white/70">
              <LucideIcon name="flame" icon-class="h-4 w-4" :class="streak > 0 ? 'text-joy-coral' : 'text-white/30'" />
              {{ __('Streak: :count d', { count: streak }) }}
            </p>
          </div>

          <h2 id="hub-daily-title" class="mt-6 text-3xl font-bold tracking-tight text-white">{{ __('Daily challenge') }}</h2>
          <p class="mt-2 text-white/70">{{ __('Same excerpts for everyone, one shot only. The crown goes to the sharpest ear.') }}</p>

          <template v-if="daily">
            <dl class="mt-6 grid grid-cols-2 gap-2">
              <div class="hub-stat">
                <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ daily.played ? __('Your score') : __('Games played') }}</dt>
                <dd class="mt-1 text-2xl font-bold tabular-nums text-white">{{ daily.played ? numberFormat.format(daily.score) : daily.players }}</dd>
              </div>
              <div class="hub-stat">
                <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ __('Ends in') }}</dt>
                <dd class="mt-1 text-2xl font-bold tabular-nums text-white">{{ dailyEndsIn }}</dd>
              </div>
            </dl>

            <div class="mt-6">
              <h3 class="mb-3 text-sm font-semibold text-white/80">{{ __("Leading the pack") }}</h3>
              <DailyLeaderboard :list="daily.leaderboard" :current-user-id="page.props.auth.user?.id" />
            </div>

            <Link v-if="!canPlay" :href="registerUrl" class="challenge-cta mt-6">
              <LucideIcon name="play" icon-class="h-5 w-5" />
              {{ __('Enter the arena') }}
            </Link>
            <Link v-else :href="route('challenges.daily')" class="challenge-cta mt-6">
              <LucideIcon :name="daily.played ? 'trophy' : 'play'" icon-class="h-5 w-5" />
              {{ daily.played ? __('See my results') : daily.in_progress ? __('Resume the challenge') : __("Take the challenge") }}
            </Link>
          </template>
          <p v-else class="mt-6 rounded-xl bg-white/5 px-4 py-6 text-center text-sm text-white/60">{{ __('The daily challenge is not available right now. Come back in a moment!') }}</p>
        </section>

        <!-- Duels -->
        <section class="hub-card hub-card--duel" aria-labelledby="hub-duel-title">
          <p class="arena-kicker w-fit">
            <LucideIcon name="swords" icon-class="h-3.5 w-3.5" />
            {{ __('1 vs 1') }}
          </p>

          <h2 id="hub-duel-title" class="mt-6 text-3xl font-bold tracking-tight text-white">{{ __('Duels') }}</h2>
          <p class="mt-2 text-white/70">{{ __('Play your 10 excerpts, send the link, and your rival tries to beat you on the same tracks, whenever it suits them.') }}</p>

          <dl class="mt-6 grid grid-cols-3 gap-2">
            <div class="hub-stat">
              <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ __('Wins') }}</dt>
              <dd class="mt-1 text-2xl font-bold tabular-nums text-joy-mint">{{ duelRecord.wins }}</dd>
            </div>
            <div class="hub-stat">
              <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ __('Draws') }}</dt>
              <dd class="mt-1 text-2xl font-bold tabular-nums text-joy-gold">{{ duelRecord.draws }}</dd>
            </div>
            <div class="hub-stat">
              <dt class="text-[0.68rem] font-semibold uppercase tracking-[0.14em] text-white/55">{{ __('Losses') }}</dt>
              <dd class="mt-1 text-2xl font-bold tabular-nums text-joy-coral">{{ duelRecord.losses }}</dd>
            </div>
          </dl>

          <Link v-if="!canPlay" :href="registerUrl" class="challenge-cta challenge-cta--duel mt-6">
            <LucideIcon name="swords" icon-class="h-5 w-5" />
            {{ __('Enter the arena') }}
          </Link>
          <Link v-else :href="route('duels.store')" method="post" as="button" class="challenge-cta challenge-cta--duel mt-6">
            <LucideIcon name="swords" icon-class="h-5 w-5" />
            {{ __('Challenge someone') }}
          </Link>

          <div class="mt-6">
            <h3 class="mb-3 text-sm font-semibold text-white/80">{{ totalDuels || duels.length ? __('My recent duels') : __('No duel yet. Who will you challenge first?') }}</h3>
            <ul v-if="duels.length" class="flex flex-col gap-1.5">
              <li v-for="duel in duels" :key="duel.code">
                <Link :href="duel.url" class="flex items-center gap-3 rounded-xl bg-white/[0.03] px-3 py-2 transition-colors hover:bg-white/[0.07] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-joy-violet/60">
                  <img v-if="duel.rival" :src="duel.rival.photo" alt="" class="h-8 w-8 shrink-0 rounded-full object-cover" loading="lazy" />
                  <span v-else class="grid h-8 w-8 shrink-0 place-items-center rounded-full border border-dashed border-white/25 text-xs text-white/50">?</span>
                  <span class="min-w-0 flex-1">
                    <span class="block truncate text-sm font-semibold text-white">{{ duel.rival ? __('vs :name', { name: duel.rival.name }) : __('Opponent to find') }}</span>
                    <span v-if="duel.me?.finished" class="block text-xs tabular-nums text-white/50">
                      {{ numberFormat.format(duel.me.score) }}<template v-if="duel.rival?.finished"> – {{ numberFormat.format(duel.rival.score) }}</template>
                    </span>
                  </span>
                  <span class="status-pill" :class="statusOf(duel).className">
                    <LucideIcon :name="statusOf(duel).icon" icon-class="h-3 w-3" />
                    {{ __(statusOf(duel).label) }}
                  </span>
                </Link>
              </li>
            </ul>
            <p v-else class="rounded-xl bg-white/[0.03] px-4 py-6 text-center text-sm text-white/60">{{ __('Start your first duel and send it to someone close.') }}</p>
          </div>
        </section>
      </div>

      <section class="rounded-3xl border border-white/10 bg-brand-deep p-5 sm:p-6" aria-labelledby="hub-xp-title">
        <h2 id="hub-xp-title" class="flex items-center gap-2 text-base font-semibold text-white">
          <LucideIcon name="sparkles" icon-class="h-4 w-4 text-joy-gold" />
          {{ __('What\'s at stake') }}
        </h2>
        <ul class="mt-3 grid gap-3 text-sm text-white/70 sm:grid-cols-3">
          <li>{{ __('Daily challenge: 1 XP every 25 points, and up to +30 XP if you keep your streak alive.') }}</li>
          <li>{{ __('Duel: 30 XP per win, 15 for a draw, 5 just for daring.') }}</li>
          <li>{{ __('Your streak and your duel record, proudly on display right here.') }}</li>
        </ul>
      </section>
    </div>
  </AppLayout>
</template>
