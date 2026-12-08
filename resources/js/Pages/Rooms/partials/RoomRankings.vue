<script setup>
import { Link, usePage } from '@inertiajs/vue3'
import Card from '@/Components/Card.vue'
import Icon from '@/Components/Icon.vue'

const props = defineProps({
  rankings: {
    type: Object,
    required: true,
  },
})

const currentUserId = usePage().props.auth.user?.id

const boards = [
  { key: 'week', title: 'This week' },
  { key: 'room', title: 'All time' },
]

const isMe = (entry) => entry.user?.id === currentUserId
const isInTop = (board) => props.rankings[board.key]?.entries.some(isMe)
const formatTotal = (total) => Number(total).toLocaleString(undefined, { maximumFractionDigits: 1 })
</script>

<template>
  <Card>
    <template #header>
      <h2 class="retro-title retro-title--secondary flex items-center gap-2 text-sm">
        <Icon name="trophy" class="h-4 w-4" aria-hidden="true" />
        {{ __('Rankings') }}
      </h2>
    </template>

    <div class="grid gap-6 md:grid-cols-2">
      <section v-for="board in boards" :key="board.key" class="min-w-0">
        <h3 class="mb-3 text-xs font-bold uppercase tracking-wide text-brand-secondary">{{ __(board.title) }}</h3>

        <ol v-if="rankings[board.key]?.entries.length" class="space-y-1.5">
          <li v-for="entry in rankings[board.key].entries" :key="entry.rank" class="flex items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm" :class="isMe(entry) ? 'bg-brand-primary/20 ring-1 ring-brand-primary/50' : 'bg-white/5'">
            <span class="w-5 shrink-0 text-center text-xs font-black" :class="entry.rank <= 3 ? 'text-brand-secondary' : 'text-white/50'">{{ entry.rank }}</span>
            <img :src="entry.user?.photo" alt="" class="h-7 w-7 shrink-0 rounded-full object-cover ring-1 ring-white/15" loading="lazy" />
            <Link v-if="entry.user" :href="route('user.profile', { user: entry.user.id })" class="min-w-0 flex-1 truncate font-medium text-white hover:text-white/80">{{ entry.user.name }}</Link>
            <span v-else class="min-w-0 flex-1 truncate text-white/60">{{ __('Deleted user') }}</span>
            <span class="shrink-0 text-xs font-bold text-white/90">{{ formatTotal(entry.total) }} {{ __('PTS') }}</span>
          </li>
        </ol>
        <p v-else class="rounded-lg bg-white/5 px-3 py-6 text-center text-sm text-white/50">{{ __('No score yet') }}</p>

        <p v-if="rankings[board.key]?.me && !isInTop(board)" class="mt-2 flex items-center gap-2.5 rounded-lg border border-dashed border-brand-primary/50 px-2 py-1.5 text-sm">
          <span class="w-5 shrink-0 text-center text-xs font-black text-brand-primary">{{ rankings[board.key].me.rank ?? '–' }}</span>
          <span class="min-w-0 flex-1 truncate font-medium text-white">{{ __('You') }}</span>
          <span class="shrink-0 text-xs font-bold text-white/90">{{ formatTotal(rankings[board.key].me.total) }} {{ __('PTS') }}</span>
        </p>
      </section>
    </div>
  </Card>
</template>
