<script setup>
import { computed, ref } from 'vue'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'
import ShareModal from '@/Components/ShareModal.vue'

/** Under the ranking while nobody else is there: the next ranks as free seats, and a way to invite friends. */
const props = defineProps({
  room: {
    type: Object,
    required: true,
  },
  playersCount: {
    type: Number,
    required: true,
  },
})

const SEATS = 3
const SEAT_OPACITY = ['opacity-80', 'opacity-50', 'opacity-25']

const showShareModal = ref(false)

const freeRanks = computed(() => Array.from({ length: Math.max(0, SEATS - props.playersCount) }, (_, index) => props.playersCount + index + 1))
</script>

<template>
  <div class="flex flex-col gap-4 pt-1">
    <div class="flex flex-col gap-1" aria-hidden="true">
      <div v-for="(rank, index) in freeRanks" :key="rank" class="flex items-center gap-3 px-2 py-1.5 sm:gap-4 sm:px-3" :class="SEAT_OPACITY[index]">
        <span class="flex h-8 w-8 shrink-0 items-center justify-center border border-dashed border-white/25 text-base font-bold text-white/50">{{ rank }}</span>
        <span class="h-8 w-8 shrink-0 rounded-full border md:h-11 md:w-11 border-dashed border-white/40"></span>
        <span class="h-2 rounded-full bg-white/10" :class="index % 2 ? 'w-20' : 'w-28'"></span>
      </div>
    </div>

    <div class="flex flex-col items-center gap-3 pb-2 text-center">
      <p class="text-sm text-white/70">{{ playersCount === 0 ? __('No players yet') : __('Waiting for other players…') }}</p>
      <button type="button" class="game-btn-secondary" @click="showShareModal = true">
        <LucideIcon name="share" />
        {{ __('Invite friends') }}
      </button>
    </div>

    <ShareModal v-if="showShareModal" :url="room.url" :show="showShareModal" @close="showShareModal = false" />
  </div>
</template>
