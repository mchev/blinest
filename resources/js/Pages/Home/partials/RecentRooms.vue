<script setup>
import Room from './Room.vue'

defineProps({
  rooms: {
    type: Array,
    default: () => [],
  },
})
</script>

<template>
  <section v-if="rooms.length" aria-labelledby="home-recent-rooms-title" class="space-y-3">
    <h2 id="home-recent-rooms-title" class="game-section-kicker">{{ __('Pick up where you left off') }}</h2>
    <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-3 xl:grid-cols-4">
      <Room v-for="(room, index) in rooms" :key="`recent-${room.id}`" :room="room" variant="catalog" :class="{ 'max-md:hidden': index > 1, 'max-xl:hidden': index > 2 }" />
    </div>
  </section>
</template>
