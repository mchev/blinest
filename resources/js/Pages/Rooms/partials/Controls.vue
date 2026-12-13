<script setup>
import { ref, onMounted } from 'vue'
import { router } from '@inertiajs/vue3'
import Card from '@/Components/Card.vue'
import Modal from '@/Components/Modal.vue'
import EditOptionsForm from './EditOptionsForm.vue'
import LoadingButton from '@/Components/LoadingButton.vue'
import Tooltip from '@/Components/Tooltip.vue'

const props = defineProps({
  channel: {
    type: String,
    required: true,
  },
  room: {
    type: Object,
    required: true,
  },
  round: {
    type: [Object, Boolean, null],
    default: null,
  },
})

const isPlaying = true
const startingRound = ref(false)
const endingRound = ref(false)
const showingOptionsModal = ref(false)

const stopRound = () => {
  if (!props.round) {
    alert("Erreur : le salon est en lecture mais aucune partie n'est en cours.")
    return
  }
  endingRound.value = true
  router.post(`/rounds/${props.round.id}/stop`, {
    preserveScroll: true,
    preserveState: false,
  })
}
const startRound = () => {
  startingRound.value = true
  router.post(`/rooms/${props.room.id}/start`, {
    preserveScroll: true,
    preserveState: false,
  })
}

onMounted(() => {
  Echo.join(props.channel)
    .listen('RoundStarted', () => {
      startingRound.value = false
      props.room.is_playing = true
    })
    .listen('RoundFinalizing', () => {
      endingRound.value = false
      props.room.is_playing = false
    })
    .listen('RoundFinished', (e) => {
      endingRound.value = false
      props.room.is_playing = false
    })
})
</script>
<template>
  <div class="room-actions__group">
    <Tooltip :text="__('Room options')">
      <button type="button" class="room-action-btn room-action-btn--icon" :aria-label="__('Room options')" @click="showingOptionsModal = true">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4 shrink-0" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M6 13.5V3.75m0 9.75a1.5 1.5 0 010 3m0-3a1.5 1.5 0 000 3m0 3.75V16.5m12-3V3.75m0 9.75a1.5 1.5 0 010 3m0-3a1.5 1.5 0 000 3m0 3.75V16.5m-6-9V3.75m0 3.75a1.5 1.5 0 010 3m0-3a1.5 1.5 0 000 3m0 9.75V10.5" />
        </svg>
      </button>
    </Tooltip>
    <template v-if="!room.is_autostart">
      <LoadingButton v-if="room.is_playing" :loading="endingRound" type="button" class="room-action-btn room-action-btn--danger" @click="stopRound">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4 shrink-0">
          <path fill-rule="evenodd" d="M4.5 7.5a3 3 0 013-3h9a3 3 0 013 3v9a3 3 0 01-3 3h-9a3 3 0 01-3-3v-9z" clip-rule="evenodd" />
        </svg>
        <span class="sr-only md:not-sr-only">{{ __('Stop round') }}</span>
      </LoadingButton>
      <LoadingButton v-else type="button" :loading="startingRound" class="room-action-btn room-action-btn--play" @click="startRound">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4 shrink-0">
          <path fill-rule="evenodd" d="M4.5 5.653c0-1.426 1.529-2.33 2.779-1.643l11.54 6.348c1.295.712 1.295 2.573 0 3.285L7.28 19.991c-1.25.687-2.779-.217-2.779-1.643V5.653z" clip-rule="evenodd" />
        </svg>
        <span class="sr-only md:not-sr-only">{{ __('Start round') }}</span>
      </LoadingButton>
    </template>
  </div>

  <Modal :show="showingOptionsModal" @close="showingOptionsModal = false">
    <Card class="p-4">
      <template #header
        ><span class="retro-title retro-title--accent">{{ __('Room options') }}</span></template
      >
      <EditOptionsForm :room="room" :modal="true" @close="showingOptionsModal = false" />
    </Card>
  </Modal>
</template>
