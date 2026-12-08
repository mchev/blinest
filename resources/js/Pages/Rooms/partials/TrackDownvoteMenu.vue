<script setup>
import { nextTick, ref } from 'vue'
import axios from 'axios'
import Dropdown from '@/Components/Dropdown.vue'
import Icon from '@/Components/Icon.vue'
import { applyTrackVotePayload } from '@/composables/useTrackVote'
import { DOWNVOTE_COMMENT_MAX_LENGTH, DOWNVOTE_REASONS } from '@/utils/downvoteReasons'

const props = defineProps({
  track: {
    type: Object,
    required: true,
  },
  roomId: {
    type: Number,
    required: true,
  },
  variant: {
    type: String,
    default: 'desktop',
  },
})

const submitting = ref(false)
const commentReason = ref(null)
const comment = ref('')
const commentInput = ref(null)
const error = ref(null)

const postDownvote = async (payload) => {
  if (!props.roomId || submitting.value) {
    return
  }

  submitting.value = true
  error.value = null

  try {
    const { data } = await axios.post(`/rooms/${props.roomId}/tracks/${props.track.id}/downvote`, payload)
    applyTrackVotePayload(props.track, data)
    resetComment()
  } catch (requestError) {
    error.value = requestError.response?.data?.message ?? null
    console.error('Error downvoting track:', requestError)
  } finally {
    submitting.value = false
  }
}

const handleTriggerClick = () => {
  if (props.track.user_voted_down) {
    postDownvote({})
  }
}

const handleReasonClick = async (reason) => {
  if (!reason.requiresComment) {
    postDownvote({ reason: reason.value })

    return
  }

  commentReason.value = reason.value
  await nextTick()
  commentInput.value?.focus()
}

const submitComment = () => {
  if (comment.value.trim()) {
    postDownvote({ reason: commentReason.value, comment: comment.value.trim() })
  }
}

const resetComment = () => {
  commentReason.value = null
  comment.value = ''
  error.value = null
}
</script>

<template>
  <Dropdown v-if="!track.user_voted_down" placement="top-end" :overlay="false" :auto-close="false" class="room-track-vote-dropdown" @closed="resetComment">
    <template #default>
      <button type="button" class="room-track-vote room-track-vote--down" :title="__('Downvote this track')" :aria-label="__('Downvote this track')" :aria-pressed="false" :aria-haspopup="true" :disabled="submitting">
        <span class="room-track-vote__icon" aria-hidden="true">
          <Icon name="thumb-down" class="h-3.5 w-3.5" />
        </span>
        <span class="room-track-vote__count">{{ track.downvotes }}</span>
      </button>
    </template>
    <template #dropdown>
      <div class="room-downvote-menu">
        <p class="room-downvote-menu__title">{{ __('Why are you downvoting?') }}</p>
        <form v-if="commentReason" class="space-y-2 p-3" @submit.prevent="submitComment">
          <label :for="`downvote-comment-${track.id}-${variant}`" class="block text-xs text-white/70">{{ __('Tell the moderators what is wrong') }}</label>
          <textarea :id="`downvote-comment-${track.id}-${variant}`" ref="commentInput" v-model="comment" rows="3" :maxlength="DOWNVOTE_COMMENT_MAX_LENGTH" class="form-textarea w-full resize-none px-2 text-sm" @keydown.enter.exact.prevent="submitComment" />
          <p v-if="error" class="text-xs text-red-300">{{ error }}</p>
          <div class="flex items-center justify-between gap-2">
            <button type="button" class="text-xs text-white/60 hover:text-white" @click="resetComment">{{ __('Back') }}</button>
            <button type="submit" class="btn-primary btn-sm" :disabled="submitting || !comment.trim()">{{ __('Send') }}</button>
          </div>
        </form>
        <ul v-else class="room-downvote-menu__list" role="menu">
          <li v-for="reason in DOWNVOTE_REASONS" :key="reason.value" role="none">
            <button type="button" class="room-downvote-menu__option" role="menuitem" :disabled="submitting" @click="handleReasonClick(reason)">
              {{ __(reason.label) }}
            </button>
          </li>
        </ul>
      </div>
    </template>
  </Dropdown>

  <button v-else type="button" class="room-track-vote room-track-vote--down room-track-vote--down-active" :title="__('Remove downvote')" :aria-label="__('Remove downvote')" :aria-pressed="true" :disabled="submitting" @click="handleTriggerClick">
    <span class="room-track-vote__icon" aria-hidden="true">
      <Icon name="thumb-down" class="h-3.5 w-3.5" />
    </span>
    <span class="room-track-vote__count">{{ track.downvotes }}</span>
  </button>
</template>
