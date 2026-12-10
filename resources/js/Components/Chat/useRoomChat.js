import { onBeforeUnmount, ref } from 'vue'

const KEPT_MESSAGES = 150

/** @type {Map<number, ReturnType<typeof createRoomChat>>} */
const roomChats = new Map()

const byNewestFirst = (a, b) => b.id - a.id

/**
 * One WebSocket subscription and one message list per room, shared by every mounted chat view
 * (the desktop panel and the mobile HUD can both be mounted): leaving the channel when one view
 * unmounts would silently cut the other one off.
 */
function createRoomChat(room) {
  const channelName = `chat-room.${room.id}`
  const messages = ref([...(room.latest_messages ?? [])].sort(byNewestFirst))
  const presentUsers = ref([])
  const isConnectionLost = ref(false)
  const receivers = new Set()
  let hasJoinedOnce = false
  let isResyncing = false

  const notify = (message) => receivers.forEach((receiver) => receiver(message))

  const insert = (message) => {
    if (!message?.id) {
      return false
    }

    const index = messages.value.findIndex((existing) => existing.id === message.id)

    if (index !== -1) {
      messages.value[index] = message

      return false
    }

    const insertAt = messages.value.findIndex((existing) => existing.id < message.id)
    messages.value.splice(insertAt === -1 ? messages.value.length : insertAt, 0, message)

    if (messages.value.length > KEPT_MESSAGES) {
      messages.value.length = KEPT_MESSAGES
    }

    return true
  }

  const patch = (id, changes) => {
    const message = messages.value.find((existing) => existing.id === id)

    if (message) {
      Object.assign(message, changes)
    }
  }

  const remove = (id) => {
    messages.value = messages.value.filter((message) => message.id !== id)

    messages.value.forEach((message) => {
      if (message.reply_to?.id === id) {
        message.reply_to = { id, deleted: true }
      }
    })
  }

  /**
   * Messages, deletions and reactions broadcast while the socket was down are lost: fetch the server state again.
   * Older messages the user may have scrolled back to are kept.
   */
  const resync = async () => {
    if (isResyncing) {
      return
    }

    isResyncing = true

    try {
      const { data } = await axios.get(route('rooms.messages.index', { room: room.id }))
      const fresh = Array.isArray(data?.messages) ? data.messages : []
      const oldestFreshId = fresh.length ? Math.min(...fresh.map((message) => message.id)) : Infinity
      const knownIds = new Set(messages.value.map((message) => message.id))

      messages.value = [...fresh, ...messages.value.filter((message) => message.id < oldestFreshId)].sort(byNewestFirst).slice(0, KEPT_MESSAGES)

      fresh
        .filter((message) => !knownIds.has(message.id))
        .sort((a, b) => a.id - b.id)
        .forEach(notify)
    } catch {
      // The next reconnection tries again.
    } finally {
      isResyncing = false
    }
  }

  const onConnectionStateChange = ({ previous, current }) => {
    if (current === 'connected') {
      isConnectionLost.value = false

      return
    }

    isConnectionLost.value = ['unavailable', 'failed', 'disconnected'].includes(current) || (previous === 'connected' && current === 'connecting')
  }

  const pusherConnection = () => window.Echo?.connector?.pusher?.connection ?? null

  const connect = () => {
    if (!window.Echo) {
      return
    }

    window.Echo.join(channelName)
      .here((users) => {
        presentUsers.value = users
        isConnectionLost.value = false

        // "here" fires again each time the channel is re-subscribed after a reconnection.
        if (hasJoinedOnce) {
          resync()
        }

        hasJoinedOnce = true
      })
      .joining((user) => {
        if (!presentUsers.value.some((present) => present.id === user.id)) {
          presentUsers.value.push(user)
        }
      })
      .leaving((user) => {
        presentUsers.value = presentUsers.value.filter((present) => present.id !== user.id)
      })
      .listen('NewMessage', ({ message }) => {
        if (insert(message)) {
          notify(message)
        }
      })
      .listen('MessageDeleted', ({ id }) => remove(id))
      .listen('MessageReported', ({ id, reports }) => patch(id, { reports }))
      .listen('MessageReactionUpdated', ({ messageId, reactions }) => patch(messageId, { reactions }))

    pusherConnection()?.bind('state_change', onConnectionStateChange)
  }

  const disconnect = () => {
    window.Echo?.leave(channelName)
    pusherConnection()?.unbind('state_change', onConnectionStateChange)
    receivers.clear()
  }

  return {
    consumers: 0,
    messages,
    presentUsers,
    isConnectionLost,
    receivers,
    insert,
    patch,
    connect,
    disconnect,
  }
}

/**
 * @param {{ id: number, latest_messages?: Array<object> }} room
 * @param {(message: object) => void} onReceive called for each message that arrives from someone (or a resync), oldest first
 */
export function useRoomChat(room, onReceive) {
  // Server-side rendering: no socket, and no module-level state shared between requests.
  if (typeof window === 'undefined') {
    const roomChat = createRoomChat(room)

    return {
      messages: roomChat.messages,
      presentUsers: roomChat.presentUsers,
      isConnectionLost: roomChat.isConnectionLost,
      insertMessage: roomChat.insert,
      patchMessage: roomChat.patch,
    }
  }

  let roomChat = roomChats.get(room.id)

  if (!roomChat) {
    roomChat = createRoomChat(room)
    roomChats.set(room.id, roomChat)
    roomChat.connect()
  }

  roomChat.consumers++
  roomChat.receivers.add(onReceive)

  onBeforeUnmount(() => {
    roomChat.receivers.delete(onReceive)
    roomChat.consumers--

    if (roomChat.consumers === 0) {
      roomChat.disconnect()
      roomChats.delete(room.id)
    }
  })

  return {
    messages: roomChat.messages,
    presentUsers: roomChat.presentUsers,
    isConnectionLost: roomChat.isConnectionLost,
    insertMessage: roomChat.insert,
    patchMessage: roomChat.patch,
  }
}
