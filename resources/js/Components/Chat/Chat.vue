<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { Link, usePage } from '@inertiajs/vue3'
import Message from './Message.vue'
import AlertModeratorsModal from './AlertModeratorsModal.vue'
import { replaceEmojis } from './emojis.js'
import { findMentionQuery, normalizeForSearch, toggleReactionLocally } from './chatText.js'
import { useRoomChat } from './useRoomChat.js'
import { useTranslate } from '@/composables/useTranslate'
import EmojiPicker from 'vue3-emoji-picker'
import 'vue3-emoji-picker/css'

const props = defineProps({
  room: {
    type: Object,
    required: true,
  },
  embedded: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['activity', 'mentioned'])

/** Must match StoreRoomMessageRequest::MAX_BODY_LENGTH. */
const MAX_BODY_LENGTH = 255
const MAX_MENTION_SUGGESTIONS = 6
const AT_LATEST_THRESHOLD_PX = 48

const page = usePage()
const translate = useTranslate()
const currentUser = computed(() => page.props.auth?.user ?? null)
const canChat = computed(() => Boolean(currentUser.value) && !currentUser.value.is_guest)

const canModerate = computed(() => {
  const userId = currentUser.value?.id

  if (!userId) {
    return false
  }

  return props.room.moderators.some((moderator) => moderator.id === userId) || (page.props.publicModerators ?? []).some((moderator) => moderator.id === userId)
})

// --- Messages (newest first: rendered reversed on desktop, top-down on the mobile HUD) ---

const messagesContainer = ref(null)
const isAtLatest = ref(true)
const unseenCount = ref(0)
const flashedMessageId = ref(null)
let flashTimer = null

const concernsCurrentUser = (message) => {
  const userId = currentUser.value?.id

  if (!userId || message.user?.id === userId) {
    return false
  }

  return (message.mentions ?? []).some((mention) => mention.id === userId) || message.reply_to?.user?.id === userId
}

// In both layouts the newest message sits at scrollTop 0.
const onMessagesScroll = () => {
  const container = messagesContainer.value

  if (!container) {
    return
  }

  isAtLatest.value = Math.abs(container.scrollTop) < AT_LATEST_THRESHOLD_PX

  if (isAtLatest.value) {
    unseenCount.value = 0
  }
}

const scrollToLatest = (behavior = 'auto') => {
  nextTick(() => {
    messagesContainer.value?.scrollTo({ top: 0, behavior })
    unseenCount.value = 0
  })
}

const jumpToMessage = (id) => {
  const element = messagesContainer.value?.querySelector(`#chat-message-${id}`)

  if (!element) {
    return
  }

  element.scrollIntoView({ block: 'center', behavior: 'smooth' })
  flashedMessageId.value = id
  clearTimeout(flashTimer)
  flashTimer = setTimeout(() => {
    flashedMessageId.value = null
  }, 1600)
}

const onMessageReceived = (message) => {
  if (message.user?.id === currentUser.value?.id) {
    scrollToLatest()

    return
  }

  if (isAtLatest.value) {
    scrollToLatest()
  } else {
    unseenCount.value++
  }

  emit('activity', message)

  if (concernsCurrentUser(message)) {
    emit('mentioned', message)
  }
}

const { messages, presentUsers, isConnectionLost, insertMessage, patchMessage } = useRoomChat(props.room, onMessageReceived)

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', onDocumentPointerDown)
  clearTimeout(flashTimer)
})

// --- Message actions (one open at a time, closed by a single document listener) ---

const revealedMessageId = ref(null)
const reactionPickerMessageId = ref(null)

const onDocumentPointerDown = (event) => {
  const openId = reactionPickerMessageId.value ?? revealedMessageId.value
  const openMessage = event.target.closest?.('[data-chat-message-id]')

  if (openId !== null && Number(openMessage?.dataset.chatMessageId) !== openId) {
    revealedMessageId.value = null
    reactionPickerMessageId.value = null
  }
}

watch([revealedMessageId, reactionPickerMessageId], ([revealed, picker]) => {
  if (revealed !== null || picker !== null) {
    document.addEventListener('pointerdown', onDocumentPointerDown)
  } else {
    document.removeEventListener('pointerdown', onDocumentPointerDown)
  }
})

const toggleActions = (message) => {
  revealedMessageId.value = revealedMessageId.value === message.id ? null : message.id
}

const toggleReactionPicker = (message) => {
  reactionPickerMessageId.value = reactionPickerMessageId.value === message.id ? null : message.id
}

const toggleReaction = async (message, emoji) => {
  const previous = message.reactions ?? []
  reactionPickerMessageId.value = null
  message.reactions = toggleReactionLocally(previous, emoji, currentUser.value)

  try {
    const { data } = await axios.post(`/api/messages/${message.id}/reactions`, { emoji })

    if (Array.isArray(data?.reactions)) {
      patchMessage(message.id, { reactions: data.reactions })
    }
  } catch {
    patchMessage(message.id, { reactions: previous })
  }
}

// --- Composer ---

const body = ref('')
const inputRef = ref(null)
const replyingTo = ref(null)
const pickedMentions = ref([])
const isSending = ref(false)
const sendError = ref('')
const showEmojiPicker = ref(false)
const remainingCharacters = computed(() => MAX_BODY_LENGTH - body.value.length)

// A reply to a message deleted meanwhile becomes a plain message.
watch(
  () => messages.value.some((message) => message.id === replyingTo.value?.id),
  (isReplyTargetStillThere) => {
    if (replyingTo.value && !isReplyTargetStillThere) {
      replyingTo.value = null
    }
  },
)

const focusInput = (caret = null) => {
  nextTick(() => {
    const input = inputRef.value

    if (!input) {
      return
    }

    input.focus()

    if (caret !== null) {
      input.setSelectionRange(caret, caret)
    }
  })
}

const insertAtCaret = (text) => {
  const input = inputRef.value
  const start = input?.selectionStart ?? body.value.length
  const end = input?.selectionEnd ?? body.value.length
  const needsSpaceBefore = start > 0 && !/\s$/.test(body.value.slice(0, start))
  const insertion = `${needsSpaceBefore ? ' ' : ''}${text}`

  body.value = `${body.value.slice(0, start)}${insertion}${body.value.slice(end)}`.slice(0, MAX_BODY_LENGTH)
  focusInput(Math.min(start + insertion.length, body.value.length))
}

const rememberMention = (user) => {
  if (!pickedMentions.value.some((mention) => mention.id === user.id)) {
    pickedMentions.value.push({ id: user.id, name: user.name })
  }
}

const mentionUser = (user) => {
  if (!canChat.value || user.id === currentUser.value?.id) {
    return
  }

  rememberMention(user)
  insertAtCaret(`@${user.name} `)
}

const startReply = (message) => {
  replyingTo.value = {
    id: message.id,
    body: message.body,
    user: { id: message.user.id, name: message.user.name },
  }
  revealedMessageId.value = null
  focusInput()
}

const describeSendError = (error) => {
  const response = error?.response

  if (!response) {
    return translate('Chat message network error')
  }

  if (response.status === 422) {
    const errors = response.data?.errors ?? {}

    return Object.values(errors).flat()[0] ?? translate('Chat message send failed')
  }

  if (response.status === 429) {
    return translate('Chat message flood')
  }

  if (response.status === 403) {
    return response.data?.message || translate('Chat message not allowed')
  }

  if (response.status === 419) {
    return translate('Chat session expired')
  }

  return translate('Chat message send failed')
}

const sendMessage = async () => {
  const text = replaceEmojis(body.value).trim()

  if (!text || isSending.value || !canChat.value) {
    return
  }

  if (text.length > MAX_BODY_LENGTH) {
    sendError.value = translate('Chat message too long', { max: MAX_BODY_LENGTH })

    return
  }

  const lowerText = text.toLowerCase()
  const mentionIds = pickedMentions.value.filter((mention) => lowerText.includes(`@${mention.name.toLowerCase()}`)).map((mention) => mention.id)

  isSending.value = true
  sendError.value = ''
  closeMentions()

  try {
    const { data } = await axios.post(route('rooms.message.store', { room: props.room.id }), {
      body: text,
      reply_to_id: replyingTo.value?.id ?? null,
      mentions: mentionIds,
    })

    body.value = ''
    replyingTo.value = null
    pickedMentions.value = []

    if (data?.message) {
      insertMessage(data.message)
    }

    scrollToLatest()
  } catch (error) {
    sendError.value = describeSendError(error)
  } finally {
    isSending.value = false
    focusInput()
  }
}

// --- Mention autocomplete ---

const mentionQuery = ref(null)
const highlightedSuggestion = ref(0)

const mentionCandidates = computed(() => {
  const seen = new Set([currentUser.value?.id])

  return presentUsers.value.filter((user) => {
    if (seen.has(user.id)) {
      return false
    }

    seen.add(user.id)

    return true
  })
})

const mentionSuggestions = computed(() => {
  if (!mentionQuery.value) {
    return []
  }

  const query = normalizeForSearch(mentionQuery.value.query)

  return mentionCandidates.value
    .map((user) => ({ user, name: normalizeForSearch(user.name) }))
    .filter(({ name }) => name.includes(query))
    .sort((a, b) => Number(b.name.startsWith(query)) - Number(a.name.startsWith(query)) || a.name.localeCompare(b.name))
    .slice(0, MAX_MENTION_SUGGESTIONS)
    .map(({ user }) => user)
})

const isMentionListOpen = computed(() => mentionQuery.value !== null && mentionSuggestions.value.length > 0)

const closeMentions = () => {
  mentionQuery.value = null
  highlightedSuggestion.value = 0
}

const updateMentionQuery = () => {
  const input = inputRef.value

  if (!input) {
    return
  }

  const next = findMentionQuery(body.value, input.selectionStart ?? body.value.length)

  if (next?.query !== mentionQuery.value?.query) {
    highlightedSuggestion.value = 0
  }

  mentionQuery.value = next
}

const selectSuggestion = (user) => {
  if (!mentionQuery.value) {
    return
  }

  const caret = inputRef.value?.selectionStart ?? body.value.length
  const before = body.value.slice(0, mentionQuery.value.start)
  const after = body.value.slice(caret).replace(/^\s+/, '')
  const mention = `@${user.name} `

  body.value = `${before}${mention}${after}`.slice(0, MAX_BODY_LENGTH)
  rememberMention(user)
  closeMentions()
  focusInput(Math.min(before.length + mention.length, body.value.length))
}

const onInput = () => {
  sendError.value = ''
  showEmojiPicker.value = false
  updateMentionQuery()
}

const onKeydown = (event) => {
  if (event.isComposing) {
    return
  }

  if (isMentionListOpen.value) {
    const count = mentionSuggestions.value.length

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault()
      highlightedSuggestion.value = (highlightedSuggestion.value + (event.key === 'ArrowDown' ? 1 : count - 1)) % count

      return
    }

    if (event.key === 'Enter' || event.key === 'Tab') {
      event.preventDefault()
      selectSuggestion(mentionSuggestions.value[highlightedSuggestion.value])

      return
    }
  }

  if (event.key === 'Escape') {
    if (mentionQuery.value) {
      closeMentions()
    } else if (showEmojiPicker.value) {
      showEmojiPicker.value = false
    } else {
      replyingTo.value = null
    }
  }
}

const onInputClick = () => {
  showEmojiPicker.value = false
  updateMentionQuery()
}

const onSelectEmoji = (emoji) => {
  showEmojiPicker.value = false
  insertAtCaret(emoji.i)
}

// --- Moderator alert ---

const reported = ref(false)
const alertingModerators = ref(false)
</script>

<template>
  <div class="chat-panel" :class="{ 'chat-panel--embedded': embedded }">
    <div class="chat-header" :class="{ 'chat-header--embedded': embedded }">
      <span v-if="!embedded" class="text-[10px] font-bold uppercase tracking-[0.2em] text-brand-accent">{{ __('Chat') }}</span>
      <span v-if="presentUsers.length" class="chat-presence" :title="__('Players in the chat')">
        <span class="chat-presence__dot" :class="{ 'chat-presence__dot--offline': isConnectionLost }" aria-hidden="true" />
        {{ presentUsers.length }}
      </span>
      <template v-if="!reported">
        <button v-if="!embedded" type="button" class="room-action-btn !py-1.5 !text-[10px]" :title="__('Report a problem on the chat')" @click="alertingModerators = true">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
          </svg>
          <span class="hidden lg:inline">{{ __('Alert moderators') }}</span>
        </button>
        <button v-else type="button" class="chat-icon-btn !h-7 !w-7" :title="__('Report a problem on the chat')" :aria-label="__('Report a problem on the chat')" @click="alertingModerators = true">
          <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
          </svg>
        </button>
      </template>
      <div v-else class="flex items-center text-brand-accent" :class="embedded ? 'text-[10px]' : 'text-xs'">
        <svg xmlns="http://www.w3.org/2000/svg" class="mr-1 h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
        </svg>
        {{ __('Alert sent') }}
      </div>
      <a :href="route('docs.faq')" title="FAQ" target="_blank" rel="noopener noreferrer" class="chat-icon-btn !h-7 !w-7">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" :class="embedded ? 'h-3.5 w-3.5' : 'h-4 w-4'">
          <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z" />
        </svg>
      </a>
    </div>

    <div v-if="isConnectionLost" class="chat-connection-banner" role="status">{{ __('Reconnecting…') }}</div>

    <div class="chat-messages-wrap">
      <div ref="messagesContainer" class="chat-messages flex h-full gap-1 overflow-y-auto px-2 py-2" :class="embedded ? 'flex-col' : 'flex-col-reverse'" role="log" :aria-label="__('Chat')" @scroll.passive="onMessagesScroll">
        <Message v-for="message in messages" :key="message.id" :message="message" :room="room" :current-user="currentUser" :can-moderate="canModerate" :actions-revealed="revealedMessageId === message.id" :reaction-picker-open="reactionPickerMessageId === message.id" :flashed="flashedMessageId === message.id" @reply="startReply(message)" @mention="mentionUser" @react="(emoji) => toggleReaction(message, emoji)" @jump-to="jumpToMessage" @toggle-actions="toggleActions(message)" @toggle-reaction-picker="toggleReactionPicker(message)" />
        <p v-if="!messages.length" class="m-auto px-4 text-center text-xs text-white/40">{{ __('No messages yet') }}</p>
      </div>

      <button v-if="unseenCount > 0" type="button" class="chat-unseen-pill" :class="embedded ? 'top-2' : 'bottom-2'" @click="scrollToLatest('smooth')">
        {{ unseenCount === 1 ? __('1 new message') : __(':count new messages', { count: unseenCount }) }}
      </button>
    </div>

    <div v-if="currentUser?.is_guest" class="chat-composer flex w-full">
      <div class="chat-guest-banner text-center">
        <Link :href="route('guest.to-register')" class="font-medium text-brand-accent underline hover:text-brand-accent-hover">{{ __('Register') }}</Link>{{ __(' or ') }}<Link :href="route('guest.to-login')" class="font-medium text-brand-accent underline hover:text-brand-accent-hover">{{ __('Login') }}</Link
        >{{ __('to chat with other players') }}
      </div>
    </div>

    <div v-else-if="canChat" class="chat-composer relative flex w-full flex-col gap-1.5">
      <div v-if="replyingTo" class="chat-reply-bar">
        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-3.5 shrink-0 text-brand-accent" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3" />
        </svg>
        <span class="min-w-0 flex-1 truncate">
          {{ __('Replying to :name', { name: replyingTo.user.name }) }}
          <span class="text-white/45">· {{ replyingTo.body }}</span>
        </span>
        <button type="button" class="chat-reply-bar__close" :title="__('Cancel reply')" :aria-label="__('Cancel reply')" @click="replyingTo = null">✕</button>
      </div>

      <form class="relative flex w-full gap-2 text-sm" :aria-label="__('Chat')" @submit.prevent="sendMessage">
        <div class="chat-input-wrap">
          <input ref="inputRef" v-model="body" type="text" autocomplete="off" enterkeyhint="send" class="form-input w-full border-0 bg-transparent pl-4 pr-12 text-base placeholder-white/60 focus:border-transparent focus:outline-none focus:ring-0 focus:ring-offset-0 focus:placeholder-white/70" :class="embedded ? 'py-2' : 'py-3'" :placeholder="replyingTo ? __('Write your reply...') : __('Type your message... (@ to mention)')" :maxlength="MAX_BODY_LENGTH" :aria-label="__('Type your message...')" role="combobox" aria-autocomplete="list" aria-controls="chat-mention-list" :aria-expanded="isMentionListOpen" :aria-activedescendant="isMentionListOpen ? `chat-mention-${mentionSuggestions[highlightedSuggestion]?.id}` : undefined" @input="onInput" @keydown="onKeydown" @click="onInputClick" @blur="closeMentions" />
          <span v-if="remainingCharacters <= 40" class="pointer-events-none absolute right-10 text-[10px] tabular-nums" :class="remainingCharacters <= 10 ? 'text-brand-primary' : 'text-white/40'" aria-live="polite">{{ remainingCharacters }}</span>
          <button type="button" class="absolute right-2 p-1.5 text-white/50 transition-colors duration-200 hover:text-brand-accent focus:outline-none" :aria-label="__('Emoji')" :aria-expanded="showEmojiPicker" aria-controls="chat-emoji-picker" @click="showEmojiPicker = !showEmojiPicker">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-5">
              <path stroke-linecap="round" stroke-linejoin="round" d="M15.182 15.182a4.5 4.5 0 0 1-6.364 0M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0ZM9.75 9.75c0 .414-.168.75-.375.75S9 10.164 9 9.75 9.168 9 9.375 9s.375.336.375.75Zm-.375 0h.008v.015h-.008V9.75Zm5.625 0c0 .414-.168.75-.375.75s-.375-.336-.375-.75.168-.75.375-.75.375.336.375.75Zm-.375 0h.008v.015h-.008V9.75Z" />
            </svg>
          </button>
        </div>
        <button type="submit" class="chat-send-btn" :disabled="!body.trim() || isSending" :aria-busy="isSending" :aria-label="__('Send')">
          <svg v-if="isSending" class="size-5 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
          </svg>
          <svg v-else xmlns="http://www.w3.org/2000/svg" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3.714 3.048a.498.498 0 0 0-.683.627l2.843 7.627a2 2 0 0 1 0 1.396l-2.842 7.627a.498.498 0 0 0 .682.627l18-8.5a.5.5 0 0 0 0-.904z" />
            <path d="M6 12h16" />
          </svg>
        </button>

        <ul v-if="isMentionListOpen" id="chat-mention-list" class="chat-mention-list" :class="embedded ? 'top-full mt-1' : 'bottom-full mb-1'" role="listbox" :aria-label="__('Mention')">
          <li v-for="(user, index) in mentionSuggestions" :id="`chat-mention-${user.id}`" :key="user.id" role="option" :aria-selected="index === highlightedSuggestion" class="chat-mention-list__item" :class="{ 'chat-mention-list__item--active': index === highlightedSuggestion }" @mousedown.prevent="selectSuggestion(user)" @mouseenter="highlightedSuggestion = index">
            <img v-if="user.photo" :src="user.photo" alt="" class="h-6 w-6 shrink-0 rounded-full object-cover" />
            <span class="truncate">{{ user.name }}</span>
          </li>
        </ul>
      </form>

      <p v-if="sendError" class="px-1 text-xs text-brand-primary" role="alert">{{ sendError }}</p>

      <EmojiPicker
        v-if="showEmojiPicker"
        id="chat-emoji-picker"
        :native="true"
        class="retro-dropdown-panel absolute right-2 z-50 border border-white/10 bg-brand-deep shadow-xl"
        :class="embedded ? 'top-full mt-1' : 'bottom-full'"
        role="dialog"
        :aria-label="__('Emoji')"
        :group-names="{
          smileys_people: 'Smileys & Personnes',
          animals_nature: 'Animaux & Nature',
          food_drink: 'Nourriture & Boissons',
          activities: 'Activités',
          travel_places: 'Voyages & Lieux',
          objects: 'Objets',
          symbols: 'Symboles',
          flags: 'Drapeaux',
          recent: 'Récents',
        }"
        :static-texts="{
          placeholder: 'Rechercher un emoji',
          skinTone: 'Teint de peau',
        }"
        @select="onSelectEmoji"
      />
    </div>
  </div>
  <AlertModeratorsModal :room="room" :show="alertingModerators" @reported="reported = true" @close="alertingModerators = false" />
</template>
