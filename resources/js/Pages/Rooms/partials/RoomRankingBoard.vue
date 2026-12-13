<script setup>
import { Link, usePage } from '@inertiajs/vue3'

const props = defineProps({
  /** { entries: [{ rank, user, total }], me: { rank, total } | null } */
  board: {
    type: Object,
    default: null,
  },
})

const currentUserId = usePage().props.auth.user?.id

const isMe = (entry) => entry.user?.id === currentUserId
const isInTop = () => props.board?.entries.some(isMe)
const formatTotal = (total) => Number(total).toLocaleString(document.documentElement.lang || undefined, { maximumFractionDigits: 2 })
</script>

<template>
  <div>
    <ol v-if="board?.entries.length" class="space-y-1.5">
      <li v-for="entry in board.entries" :key="entry.rank" class="flex items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm" :class="isMe(entry) ? 'bg-brand-primary/20 ring-1 ring-brand-primary/50' : 'bg-white/5'">
        <span class="w-5 shrink-0 text-center text-xs font-black" :class="entry.rank <= 3 ? 'text-brand-secondary' : 'text-white/50'">{{ entry.rank }}</span>
        <img :src="entry.user?.photo" alt="" class="h-7 w-7 shrink-0 rounded-full object-cover ring-1 ring-white/15" loading="lazy" />
        <Link v-if="entry.user" :href="route('user.profile', { user: entry.user.id })" class="min-w-0 flex-1 truncate font-medium text-white hover:text-white/80">{{ entry.user.name }}</Link>
        <span v-else class="min-w-0 flex-1 truncate text-white/60">{{ __('Deleted user') }}</span>
        <span class="shrink-0 text-xs font-bold text-white/90">{{ formatTotal(entry.total) }} {{ __('PTS') }}</span>
      </li>
    </ol>
    <p v-else class="rounded-lg bg-white/5 px-3 py-6 text-center text-sm text-white/50">{{ __('No score yet') }}</p>

    <p v-if="board?.me && !isInTop()" class="mt-2 flex items-center gap-2.5 rounded-lg border border-dashed border-brand-primary/50 px-2 py-1.5 text-sm">
      <span class="w-5 shrink-0 text-center text-xs font-black text-brand-primary">{{ board.me.rank ?? '–' }}</span>
      <span class="min-w-0 flex-1 truncate font-medium text-white">{{ __('You') }}</span>
      <span class="shrink-0 text-xs font-bold text-white/90">{{ formatTotal(board.me.total) }} {{ __('PTS') }}</span>
    </p>
  </div>
</template>
