<script setup>
import { ref, watch, onBeforeUnmount } from 'vue'
import Player from './Player.vue'
import UserInput from './UserInput.vue'
import { usePlayerLevelTrack } from '@/composables/usePlayerLevelTrack'

const props = defineProps({
  room: {
    type: Object,
    required: true,
  },
  channel: {
    type: String,
    required: true,
  },
  initialTrack: {
    type: Object,
    default: null,
  },
  initialStartTime: {
    type: Number,
    default: 0,
  },
  initialRound: {
    type: Object,
    default: null,
  },
})

const currentTime = ref(0)
/** Id of the track whose audio actually started: answers open at that instant, the same for everyone. */
const startedTrackId = ref(null)

const playerLevelTrack = usePlayerLevelTrack()

/** Rooms with player levels: the player's assists are asked for once the track really started. */
watch(startedTrackId, (trackId) => {
  playerLevelTrack.loadForTrack(props.initialRound, trackId)
})

const onTrackEnded = () => playerLevelTrack.reset()

onBeforeUnmount(() => playerLevelTrack.reset())
</script>

<template>
  <div class="min-w-0 space-y-2">
    <Player :room="room" :channel="channel" :initial-track="initialTrack" :initial-start-time="initialStartTime" :initial-round="initialRound" @track:currentTime="currentTime = $event" @track:started="startedTrackId = $event?.id ?? null" @track:ended="onTrackEnded" @track:stopped="onTrackEnded" />
    <UserInput :channel="channel" :current-time="currentTime" :started-track-id="startedTrackId" :room="room" :initial-track="initialTrack" :initial-round="initialRound" />
  </div>
</template>
