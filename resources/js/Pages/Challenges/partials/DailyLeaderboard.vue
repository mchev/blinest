<script setup>
import LucideIcon from '@/Components/Icons/LucideIcon.vue'

defineProps({
  list: { type: Array, default: () => [] },
  currentUserId: { type: Number, default: null },
})

const numberFormat = new Intl.NumberFormat(typeof document !== 'undefined' ? document.documentElement.lang || undefined : undefined)

function medalClass(rank) {
  if (rank === 1) return 'bg-joy-gold text-brand-midnight'
  if (rank === 2) return 'bg-white/80 text-brand-midnight'
  if (rank === 3) return 'bg-joy-coral text-brand-midnight'

  return 'bg-white/10 text-white/70'
}
</script>

<template>
  <ol v-if="list.length" class="flex flex-col gap-1.5">
    <li v-for="player in list" :key="player.user_id" class="flex items-center gap-3 rounded-xl px-3 py-2" :class="player.user_id === currentUserId ? 'bg-joy-mint/10 ring-1 ring-joy-mint/40' : 'bg-white/[0.03]'">
      <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg text-xs font-bold tabular-nums" :class="medalClass(player.rank)">
        <LucideIcon v-if="player.rank === 1" name="crown" icon-class="h-3.5 w-3.5" />
        <template v-else>{{ player.rank }}</template>
        <span v-if="player.rank === 1" class="sr-only">1</span>
      </span>
      <img :src="player.photo" alt="" class="h-8 w-8 shrink-0 rounded-full object-cover" loading="lazy" />
      <span class="min-w-0 flex-1 truncate text-sm font-semibold text-white">
        {{ player.name }}
        <span v-if="player.user_id === currentUserId" class="text-xs font-normal text-joy-mint">({{ __('you') }})</span>
      </span>
      <span class="text-xs tabular-nums text-white/50">{{ player.correct_count }}/10</span>
      <span class="w-16 text-right text-sm font-bold tabular-nums text-white">{{ numberFormat.format(player.score) }}</span>
    </li>
  </ol>
  <p v-else class="rounded-xl bg-white/[0.03] px-4 py-6 text-center text-sm text-white/60">{{ __('The throne is empty. Go take it.') }}</p>
</template>
