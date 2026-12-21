<script setup>
import { computed, ref } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'
import { useCountdown } from '@/composables/useCountdown'

const props = defineProps({
  teaser: { type: Object, required: true },
})

const page = usePage()
const numberFormat = new Intl.NumberFormat(page.props.locale)

const { label: dailyEndsIn } = useCountdown(() => props.teaser.daily.resets_at)

const user = computed(() => page.props.auth?.user ?? null)

/** Visitors without an account are sent to sign up: challenges need one. */
const signUpUrl = computed(() => (user.value?.is_guest ? route('guest.to-register') : route('register')))

const dailyUrl = computed(() => {
  if (!props.teaser.can_play) {
    return signUpUrl.value
  }

  return props.teaser.daily.available ? route('challenges.daily') : route('challenges.index')
})

const duelUrl = computed(() => (props.teaser.can_play ? route('challenges.index') : signUpUrl.value))

/** A streak is lost at midnight when today's challenge is not played: the card says so while there is still time. */
const isStreakAtRisk = computed(() => props.teaser.can_play && props.teaser.streak > 0 && props.teaser.daily.available && !props.teaser.daily.played)

const savingReminder = ref(false)

/** Turns the daily reminder email on or off, then reloads the teaser that says which it is. */
function toggleReminder() {
  savingReminder.value = true

  const options = {
    preserveScroll: true,
    only: ['challenge_teaser', 'flash'],
    onFinish: () => {
      savingReminder.value = false
    },
  }

  if (props.teaser.reminder_enabled) {
    router.delete(route('challenges.daily.reminder.destroy'), options)
  } else {
    router.post(route('challenges.daily.reminder.store'), {}, options)
  }
}

const dailyPlayersLabel = computed(() => {
  const players = props.teaser.daily.players ?? 0

  if (players < 1) {
    return null
  }

  return (page.props.language?.[':count players today'] ?? ':count players today').replace(':count', numberFormat.format(players))
})
</script>

<template>
  <section aria-labelledby="challenge-modes-title" class="space-y-2">
    <div class="grid gap-3 sm:grid-cols-2">
      <h2 id="challenge-modes-title" class="sr-only">{{ __('Game modes') }}</h2>

      <Link :href="dailyUrl" class="mode-card mode-card--daily group" :class="{ 'mode-card--urgent': isStreakAtRisk }">
        <span class="mode-card__icon" aria-hidden="true">
          <LucideIcon name="calendar-days" icon-class="h-6 w-6" />
        </span>
        <span class="min-w-0 flex-1">
          <span class="flex items-center gap-2">
            <span class="text-base font-bold text-white">{{ __('Daily challenge') }}</span>
            <span v-if="teaser.streak > 0" class="mode-card__pill" :class="{ 'mode-card__pill--alert': isStreakAtRisk }">
              <LucideIcon name="flame" icon-class="h-3 w-3" />
              {{ __(':count d', { count: teaser.streak }) }}
            </span>
          </span>
          <span v-if="teaser.daily.played" class="mt-0.5 block text-sm leading-snug text-white/70">
            {{ __('Your score: :score', { score: numberFormat.format(teaser.daily.score) }) }} · {{ __('next one in') }} <span class="tabular-nums">{{ dailyEndsIn }}</span>
          </span>
          <span v-else-if="isStreakAtRisk" class="mt-0.5 block text-sm leading-snug text-white/70">
            {{ __('Your :count-day streak ends in', { count: teaser.streak }) }} <span class="font-semibold tabular-nums text-white">{{ dailyEndsIn }}</span>
          </span>
          <span v-else class="mt-0.5 block text-sm leading-snug text-white/70">
            {{ __('Ends in') }} <span class="font-semibold tabular-nums text-white">{{ dailyEndsIn }}</span> · {{ dailyPlayersLabel ?? __('one try') }}
          </span>
          <span v-if="!teaser.can_play" class="mt-0.5 block text-xs leading-snug text-white/60">{{ __('Free account needed to play') }}</span>
        </span>
        <span class="mode-card__cta">
          {{ !teaser.can_play ? __('Sign up') : teaser.daily.played ? __('See') : __('Play') }}
          <LucideIcon name="arrow-right" icon-class="h-4 w-4 motion-safe:transition-transform motion-safe:group-hover:translate-x-0.5" />
        </span>
      </Link>

      <Link :href="duelUrl" class="mode-card mode-card--duel group">
        <span class="mode-card__icon" aria-hidden="true">
          <LucideIcon name="swords" icon-class="h-6 w-6" />
        </span>
        <span class="min-w-0 flex-1">
          <span class="flex items-center gap-2">
            <span class="text-base font-bold text-white">{{ __('1 vs 1 duel') }}</span>
            <span v-if="teaser.duels_waiting > 0" class="mode-card__pill mode-card__pill--alert">{{ __('Your turn: :count', { count: teaser.duels_waiting }) }}</span>
          </span>
          <span class="mt-0.5 block text-sm leading-snug text-white/70">{{ __('Same excerpts, play whenever you like') }}</span>
        </span>
        <span class="mode-card__cta">
          {{ !teaser.can_play ? __('Sign up') : teaser.duels_waiting > 0 ? __('Play') : __('Challenge') }}
          <LucideIcon name="arrow-right" icon-class="h-4 w-4 motion-safe:transition-transform motion-safe:group-hover:translate-x-0.5" />
        </span>
      </Link>
    </div>

    <button v-if="teaser.can_play" type="button" class="mode-reminder-toggle" :aria-pressed="teaser.reminder_enabled" :disabled="savingReminder" @click="toggleReminder">
      <LucideIcon :name="teaser.reminder_enabled ? 'check' : 'clock'" icon-class="h-3.5 w-3.5 shrink-0" />
      {{ teaser.reminder_enabled ? __('Daily email reminder on · turn off') : __('Remind me of the daily challenge by email') }}
    </button>
  </section>
</template>
