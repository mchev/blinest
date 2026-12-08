<script setup>
import { computed } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'
import { useCountdown } from '@/composables/useCountdown'

const props = defineProps({
  teaser: { type: Object, required: true },
})

const page = usePage()
const numberFormat = new Intl.NumberFormat(page.props.locale)

const { label: dailyEndsIn } = useCountdown(() => props.teaser.daily.resets_at)

const dailyUrl = computed(() => (props.teaser.can_play && props.teaser.daily.available ? route('challenges.daily') : route('challenges.index')))
</script>

<template>
  <section aria-labelledby="challenge-modes-title" class="grid gap-3 sm:grid-cols-2">
    <h2 id="challenge-modes-title" class="sr-only">{{ __('Game modes') }}</h2>

    <Link :href="dailyUrl" class="mode-card mode-card--daily group">
      <span class="mode-card__icon" aria-hidden="true">
        <LucideIcon name="calendar-days" icon-class="h-6 w-6" />
      </span>
      <span class="min-w-0 flex-1">
        <span class="flex items-center gap-2">
          <span class="text-base font-bold text-white">{{ __('Daily challenge') }}</span>
          <span v-if="teaser.streak > 0" class="mode-card__pill">
            <LucideIcon name="flame" icon-class="h-3 w-3" />
            {{ __(':count d', { count: teaser.streak }) }}
          </span>
        </span>
        <span v-if="teaser.daily.played" class="mt-0.5 block text-sm leading-snug text-white/70">
          {{ __('Your score: :score', { score: numberFormat.format(teaser.daily.score) }) }} · {{ __('next one in') }} <span class="tabular-nums">{{ dailyEndsIn }}</span>
        </span>
        <span v-else class="mt-0.5 block text-sm leading-snug text-white/70">
          {{ __('Ends in') }} <span class="font-semibold tabular-nums text-white">{{ dailyEndsIn }}</span> · {{ __('one try') }}
        </span>
      </span>
      <span class="mode-card__cta">
        {{ teaser.daily.played ? __('See') : __('Play') }}
        <LucideIcon name="arrow-right" icon-class="h-4 w-4 motion-safe:transition-transform motion-safe:group-hover:translate-x-0.5" />
      </span>
    </Link>

    <Link :href="route('challenges.index')" class="mode-card mode-card--duel group">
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
        {{ teaser.duels_waiting > 0 ? __('Play') : __('Challenge') }}
        <LucideIcon name="arrow-right" icon-class="h-4 w-4 motion-safe:transition-transform motion-safe:group-hover:translate-x-0.5" />
      </span>
    </Link>
  </section>
</template>
