<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue'
import LucideIcon from '@/Components/Icons/LucideIcon.vue'
import SocialIcon from '@/Components/SocialIcon.vue'
import { useTranslate } from '@/composables/useTranslate'

/** Invite friends to a room. Mounted when it opens: the parent toggles it with v-if. */
const props = defineProps({
  room: {
    type: Object,
    required: true,
  },
})

const emit = defineEmits(['close'])

const __ = useTranslate()
const titleId = useId()

const FEEDBACK_MS = 2500
const DISCORD_URL = 'https://discord.com/channels/@me'

const dialogRef = ref(null)
const linkInput = ref(null)
/** What was copied last: 'link', 'discord', 'error' or null. */
const feedback = ref(null)
let feedbackTimer = null
let pressedBackdrop = false

const message = computed(() => __('Come play :room with me on Blinest!', { room: props.room.name }))

/** Phones and tablets list every installed app, Discord and Messages included, in their own share sheet. */
const hasNativeShare = typeof navigator.share === 'function' && window.matchMedia('(pointer: coarse)').matches

const networks = computed(() => {
  const url = encodeURIComponent(props.room.url)
  const text = encodeURIComponent(message.value)
  const textAndUrl = encodeURIComponent(`${message.value} ${props.room.url}`)

  return [
    { icon: 'whatsapp', label: 'WhatsApp', color: 'bg-[#25d366]', href: `https://wa.me/?text=${textAndUrl}` },
    { icon: 'telegram', label: 'Telegram', color: 'bg-[#26a5e4]', href: `https://t.me/share/url?url=${url}&text=${text}` },
    { icon: 'bluesky', label: 'Bluesky', color: 'bg-[#1185fe]', href: `https://bsky.app/intent/compose?text=${textAndUrl}` },
    { icon: 'x', label: 'X', color: 'bg-black', href: `https://x.com/intent/post?text=${text}&url=${url}` },
    { icon: 'reddit', label: 'Reddit', color: 'bg-[#ff4500]', href: `https://www.reddit.com/submit?url=${url}&title=${text}` },
    { icon: 'facebook', label: 'Facebook', color: 'bg-[#0866ff]', href: `https://www.facebook.com/sharer/sharer.php?u=${url}` },
  ]
})

const mailHref = computed(() => `mailto:?subject=${encodeURIComponent(message.value)}&body=${encodeURIComponent(`${message.value}\n${props.room.url}`)}`)

const close = () => dialogRef.value?.close()

/** Only a press that starts on the backdrop closes: selecting the link and releasing outside must not. */
const onPointerDown = (event) => {
  pressedBackdrop = event.target === dialogRef.value
}

const onBackdropClick = () => {
  if (pressedBackdrop) {
    close()
  }
}

const copy = async (text, source) => {
  clearTimeout(feedbackTimer)

  try {
    await navigator.clipboard.writeText(text)
    feedback.value = source
  } catch {
    feedback.value = 'error'
    linkInput.value?.select()

    return
  }

  // The Discord hint stays: it holds the link to open Discord.
  if (source === 'link') {
    feedbackTimer = setTimeout(() => (feedback.value = null), FEEDBACK_MS)
  }
}

const shareNatively = async () => {
  try {
    await navigator.share({ title: props.room.name, text: message.value, url: props.room.url })
    close()
  } catch (error) {
    if (error?.name !== 'AbortError') {
      copy(props.room.url, 'link')
    }
  }
}

onMounted(() => dialogRef.value.showModal())
onBeforeUnmount(() => clearTimeout(feedbackTimer))
</script>

<template>
  <teleport to="body">
    <dialog ref="dialogRef" class="share-dialog" :aria-labelledby="titleId" @close="emit('close')" @pointerdown="onPointerDown" @click.self="onBackdropClick">
      <div class="flex flex-col gap-5 p-5 pb-[calc(env(safe-area-inset-bottom)+1.25rem)] sm:p-6">
        <header class="flex items-center gap-3">
          <img v-if="room.photo" :src="room.photo" alt="" class="h-12 w-12 shrink-0 rounded-xl object-cover ring-1 ring-white/10" />
          <div class="min-w-0 flex-1">
            <h2 :id="titleId" class="text-lg font-bold leading-tight text-white">{{ __('Invite friends') }}</h2>
            <p class="truncate text-sm text-white/70">{{ room.name }}</p>
          </div>
          <button type="button" class="-mr-2 flex h-11 w-11 shrink-0 items-center justify-center rounded-full text-white/70 transition hover:bg-white/10 hover:text-white" :aria-label="__('Close')" @click="close">
            <LucideIcon name="x" icon-class="h-5 w-5" />
          </button>
        </header>

        <button v-if="hasNativeShare" type="button" class="game-btn-play-live !min-h-[3rem] w-full gap-2" @click="shareNatively">
          <LucideIcon name="share" />
          {{ __('Send with an app') }}
        </button>

        <div class="flex items-center gap-1 rounded-xl border border-white/10 bg-brand-deep p-1 focus-within:border-white/30">
          <input ref="linkInput" type="text" readonly :value="room.url" :aria-label="__('Room link')" class="min-w-0 flex-1 truncate border-0 bg-transparent px-3 py-2 text-base text-white/80 focus:outline-none focus:ring-0 sm:text-sm" @focus="$event.target.select()" />
          <button type="button" autofocus class="inline-flex min-h-[2.75rem] shrink-0 items-center justify-center gap-2 rounded-lg px-4 text-sm font-semibold transition" :class="feedback === 'link' ? 'bg-joy-mint text-brand-midnight' : 'bg-white text-brand-midnight hover:bg-white/90'" @click="copy(room.url, 'link')">
            <LucideIcon :name="feedback === 'link' ? 'check' : 'copy'" />
            {{ feedback === 'link' ? __('Copied!') : __('Copy') }}
          </button>
        </div>

        <ul class="grid grid-cols-4 gap-x-1 gap-y-3">
          <li>
            <button type="button" class="share-target" @click="copy(`${message} ${room.url}`, 'discord')">
              <span class="share-target__icon bg-[#5865f2]"><SocialIcon name="discord" class="h-6 w-6" aria-hidden="true" /></span>
              Discord
            </button>
          </li>
          <li v-for="network in networks" :key="network.icon">
            <a class="share-target" :href="network.href" target="_blank" rel="noopener noreferrer">
              <span class="share-target__icon" :class="network.color"><SocialIcon :name="network.icon" class="h-6 w-6" aria-hidden="true" /></span>
              {{ network.label }}
            </a>
          </li>
          <li>
            <a class="share-target" :href="mailHref">
              <span class="share-target__icon bg-brand-deep-hover"><LucideIcon name="mail" icon-class="h-6 w-6" /></span>
              {{ __('Email') }}
            </a>
          </li>
        </ul>

        <div role="status" class="text-center text-sm text-white/80" :class="{ 'sr-only': feedback === null || feedback === 'link' }">
          <template v-if="feedback === 'link'">{{ __('Link copied!') }}</template>
          <template v-else-if="feedback === 'error'">{{ __('Copy failed, select the link manually.') }}</template>
          <template v-else-if="feedback === 'discord'">
            {{ __('Invitation copied! Paste it in Discord.') }}
            <a :href="DISCORD_URL" target="_blank" rel="noopener noreferrer" class="font-semibold text-white underline underline-offset-4 hover:text-white/80">{{ __('Open Discord') }}</a>
          </template>
        </div>
      </div>
    </dialog>
  </teleport>
</template>
