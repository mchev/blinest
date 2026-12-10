<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { usePage } from '@inertiajs/vue3'
import UserAvatar from '@/Components/UserAvatar.vue'
import { userHasSupporterReactions } from '@/utils/donorPerks'
import Moderation from './Moderation.vue'
import { formatMessageTime, splitBodyWithMentions } from './chatText.js'

const props = defineProps({
  room: {
    type: Object,
    required: true,
  },
  message: {
    type: Object,
    required: true,
  },
  currentUser: {
    type: Object,
    default: null,
  },
  canModerate: {
    type: Boolean,
    default: false,
  },
  actionsRevealed: {
    type: Boolean,
    default: false,
  },
  reactionPickerOpen: {
    type: Boolean,
    default: false,
  },
  flashed: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['reply', 'mention', 'react', 'jump-to', 'toggle-actions', 'toggle-reaction-picker'])

const page = usePage()
const moderating = ref(false)
const reporting = ref(false)
const reported = ref(false)
const messageRef = ref(null)
const pickerOpensUpward = ref(false)

const standardEmojis = computed(() => page.props.chat_reactions?.standard ?? [])
const supporterEmojis = computed(() => page.props.chat_reactions?.supporter ?? [])
const canUseSupporterReactions = computed(() => userHasSupporterReactions(props.currentUser))

const canInteract = computed(() => Boolean(props.currentUser) && !props.currentUser.is_guest)
const isOwnMessage = computed(() => props.currentUser?.id === props.message.user.id)
const isFromModerator = computed(() => props.room.moderators.some((moderator) => moderator.id === props.message.user.id))
const isFromPublicModerator = computed(() => (page.props.publicModerators ?? []).some((moderator) => moderator.id === props.message.user.id))
const canReport = computed(() => canInteract.value && !isOwnMessage.value && !isFromPublicModerator.value)
const reportsCount = computed(() => Math.abs(props.message.reports || 0))

const segments = computed(() => splitBodyWithMentions(props.message.body, props.message.mentions))
// The server renders its own time zone: switch to the viewer's once hydrated, to avoid a hydration mismatch.
const isHydrated = ref(false)
onMounted(() => {
  isHydrated.value = true
})
const time = computed(() => (isHydrated.value ? formatMessageTime(props.message) : props.message.time))

const concernsCurrentUser = computed(() => {
  if (!props.currentUser || isOwnMessage.value) {
    return false
  }

  return (props.message.mentions ?? []).some((mention) => mention.id === props.currentUser.id) || props.message.reply_to?.user?.id === props.currentUser.id
})

const hasReacted = (reaction) => (reaction.users ?? []).some((reactor) => reactor.id === props.currentUser?.id)

const report = async () => {
  if (reporting.value || reported.value) {
    return
  }

  reporting.value = true

  try {
    await axios.post(route('rooms.message.report', { room: props.room.id, message: props.message.id }))
    reported.value = true
  } catch (error) {
    console.error('Failed to report message:', error)
  } finally {
    reporting.value = false
  }
}

const onAuthorClick = () => {
  if (props.canModerate) {
    moderating.value = true

    return
  }

  if (canInteract.value && !isOwnMessage.value) {
    emit('mention', props.message.user)
  }
}

const react = (emoji) => {
  if (!canInteract.value) {
    return
  }

  emit('react', emoji)
}

/**
 * Touch screens have no hover: tapping a message reveals its actions.
 */
const onMessageClick = (event) => {
  if (event.target.closest('button, a, input, textarea')) {
    return
  }

  emit('toggle-actions')
}

/**
 * Open the reaction picker upward when the message sits low in the scrollable list.
 */
watch(
  () => props.reactionPickerOpen,
  (isOpen) => {
    if (!isOpen) {
      return
    }

    nextTick(() => {
      const container = messageRef.value?.closest('.chat-messages')

      if (!messageRef.value || !container) {
        return
      }

      const messageRect = messageRef.value.getBoundingClientRect()
      const containerRect = container.getBoundingClientRect()

      pickerOpensUpward.value = containerRect.bottom - messageRect.bottom < 180 && messageRect.top - containerRect.top > 180
    })
  },
)
</script>

<template>
  <article
    :id="`chat-message-${message.id}`"
    ref="messageRef"
    :data-chat-message-id="message.id"
    class="chat-message group"
    :class="{
      'chat-message--concerns-me': concernsCurrentUser,
      'chat-message--flash': flashed,
    }"
    @click="onMessageClick"
  >
    <div v-if="canInteract" class="chat-message__actions group-hover:flex" :class="actionsRevealed || reactionPickerOpen ? 'flex' : 'hidden'">
      <button class="chat-icon-btn" type="button" :title="__('Reply')" :aria-label="__('Reply')" @click="emit('reply')">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="size-4">
          <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" />
        </svg>
      </button>
      <button v-if="!isOwnMessage" class="chat-icon-btn text-sm font-bold" type="button" :title="__('Mention')" :aria-label="__('Mention')" @click="emit('mention', message.user)">@</button>
      <button class="chat-icon-btn text-base" type="button" :title="__('React')" :aria-label="__('React')" :aria-expanded="reactionPickerOpen" @click="emit('toggle-reaction-picker')">😊</button>
      <button v-if="canReport" class="chat-icon-btn disabled:opacity-50" type="button" :disabled="reporting" :title="reported ? __('Reported') : __('Report this message')" :aria-label="reported ? __('Reported') : __('Report this message')" @click="report">
        <svg v-if="!reported" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-4 text-brand-primary">
          <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
        </svg>
        <svg v-else xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-4 text-brand-accent">
          <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
      </button>
    </div>

    <button v-if="message.reply_to" type="button" class="chat-reply-quote" :disabled="message.reply_to.deleted" @click="emit('jump-to', message.reply_to.id)">
      <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-3 shrink-0" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="m15 15 6-6m0 0-6-6m6 6H9a6 6 0 0 0 0 12h3" />
      </svg>
      <template v-if="message.reply_to.deleted">
        <span class="italic">{{ __('Original message deleted') }}</span>
      </template>
      <template v-else>
        <span class="shrink-0 font-semibold" :class="message.reply_to.user.id === currentUser?.id ? 'text-brand-secondary' : 'text-white/70'">{{ message.reply_to.user.name }}</span>
        <span class="truncate">{{ message.reply_to.body }}</span>
      </template>
    </button>

    <div class="flex items-start gap-3">
      <div class="relative shrink-0">
        <UserAvatar :user="message.user" :img-class="['h-10 w-10 rounded-full border-2 object-cover', isFromModerator ? 'border-brand-accent' : 'border-white/20'].join(' ')" crown-size="sm" />
        <div v-if="isFromModerator" class="absolute -bottom-1 -right-1 bg-brand-accent p-0.5" :title="__('Moderator')">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-3 w-3 text-white" viewBox="0 0 20 20" fill="currentColor">
            <path fill-rule="evenodd" d="M2.166 4.999A11.954 11.954 0 0010 1.944 11.954 11.954 0 0017.834 5c.11.65.166 1.32.166 2.001 0 5.225-3.34 9.67-8 11.317C5.34 16.67 2 12.225 2 7c0-.682.057-1.35.166-2.001zm11.541 3.708a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
          </svg>
        </div>
      </div>

      <div class="min-w-0 flex-1">
        <div class="mb-1 flex items-center justify-between">
          <div class="flex items-center gap-2 overflow-hidden">
            <button v-if="canModerate || (canInteract && !isOwnMessage)" type="button" class="truncate text-sm font-bold hover:underline" :class="isFromModerator ? 'text-brand-accent' : 'text-white'" :title="canModerate ? __('Moderation') : __('Mention')" @click="onAuthorClick">
              {{ message.user.name }}
            </button>
            <span v-else class="truncate text-sm font-bold" :class="isFromModerator ? 'text-brand-accent' : 'text-white'">
              {{ message.user.name }}
            </span>
            <span v-if="message.user.team" class="truncate border border-white/10 bg-brand-midnight px-1.5 py-0.5 text-xs text-white/60">
              {{ message.user.team.name }}
            </span>
          </div>
          <div class="flex items-center gap-1">
            <span v-if="reportsCount >= 1" class="ml-2 whitespace-nowrap text-xs text-brand-secondary" :title="__('Reports')"> {{ reportsCount }} {{ reportsCount === 1 ? __('Report') : __('Reports') }} </span>
            <time :datetime="message.created_at" class="ml-2 whitespace-nowrap text-xs text-white/40">{{ time }}</time>
          </div>
        </div>

        <p class="whitespace-pre-wrap break-words text-sm leading-relaxed text-white/90">
          <template v-for="(segment, index) in segments" :key="index">
            <span v-if="segment.mention" class="chat-mention" :class="{ 'chat-mention--me': segment.mention.id === currentUser?.id }">{{ segment.text }}</span>
            <template v-else>{{ segment.text }}</template>
          </template>
        </p>

        <div v-if="message.reactions?.length" class="mt-2 flex flex-wrap items-center gap-1">
          <div v-for="reaction in message.reactions" :key="reaction.emoji" class="group/emoji relative">
            <button type="button" class="chat-reaction" :class="{ 'chat-reaction--mine': hasReacted(reaction), 'chat-reaction--supporter': supporterEmojis.includes(reaction.emoji) }" :disabled="!canInteract" :aria-pressed="hasReacted(reaction)" @click="react(reaction.emoji)">
              <span>{{ reaction.emoji }}</span>
              <span class="text-xs font-medium">{{ reaction.count }}</span>
            </button>
            <span v-if="reaction.users?.length" class="pointer-events-none absolute bottom-full left-1/2 z-20 mb-2 -translate-x-1/2 whitespace-nowrap border border-white/10 bg-brand-deep px-2 py-1 text-xs text-white/80 opacity-0 shadow-lg transition-opacity group-hover/emoji:opacity-100">
              {{ reaction.users.map((reactor) => reactor.name).join(', ') }}
            </span>
          </div>
        </div>
      </div>
    </div>

    <div v-if="reactionPickerOpen" class="retro-dropdown-panel absolute right-2 z-40 flex flex-wrap gap-1 border border-white/10 bg-brand-deep p-2 shadow-lg" :class="pickerOpensUpward ? 'bottom-full mb-2' : 'top-full mt-2'">
      <button v-for="emoji in standardEmojis" :key="emoji" type="button" class="text-xl transition-transform hover:scale-125" @click="react(emoji)">
        {{ emoji }}
      </button>
      <template v-if="supporterEmojis.length">
        <div class="my-1 w-full border-t border-white/10" />
        <p class="w-full px-1 text-[10px] font-semibold uppercase tracking-wide" :class="canUseSupporterReactions ? 'text-amber-300/90' : 'text-white/35'">
          {{ __('Supporter reactions') }}
        </p>
        <button v-for="emoji in supporterEmojis" :key="`supporter-${emoji}`" type="button" class="text-xl transition-transform" :class="canUseSupporterReactions ? 'hover:scale-125' : 'cursor-not-allowed opacity-40'" :disabled="!canUseSupporterReactions" :title="canUseSupporterReactions ? undefined : __('Supporter reaction emoji locked')" @click="react(emoji)">
          {{ emoji }}
        </button>
      </template>
    </div>

    <Moderation v-if="moderating" :message="message" :room="room" @close="moderating = false" />
  </article>
</template>
