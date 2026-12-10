/**
 * Lowercase and strip accents so "@eloise" finds "Éloïse".
 *
 * @param {string} value
 */
export function normalizeForSearch(value) {
  return String(value ?? '')
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()
}

const escapeRegExp = (value) => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')

/**
 * The "@query" being typed right before the caret, if any.
 *
 * @param {string} text
 * @param {number} caret
 * @returns {{ start: number, query: string } | null}
 */
export function findMentionQuery(text, caret) {
  const match = text.slice(0, caret).match(/(?:^|\s)@([^\s@]{0,24})$/u)

  if (!match) {
    return null
  }

  return { start: caret - match[1].length - 1, query: match[1] }
}

/**
 * Split a message body into plain text and "@name" segments for the users the server confirmed as mentioned.
 *
 * @param {string} body
 * @param {Array<{ id: number, name: string }>} mentions
 * @returns {Array<{ text: string, mention: { id: number, name: string } | null }>}
 */
export function splitBodyWithMentions(body, mentions) {
  const text = String(body ?? '')

  if (!Array.isArray(mentions) || mentions.length === 0 || !text.includes('@')) {
    return [{ text, mention: null }]
  }

  const byName = new Map(mentions.map((mention) => [mention.name.toLowerCase(), mention]))
  const names = [...byName.keys()].sort((a, b) => b.length - a.length).map(escapeRegExp)
  const pattern = new RegExp(`@(${names.join('|')})`, 'giu')
  const segments = []
  let cursor = 0

  for (const match of text.matchAll(pattern)) {
    if (match.index > cursor) {
      segments.push({ text: text.slice(cursor, match.index), mention: null })
    }

    segments.push({ text: match[0], mention: byName.get(match[1].toLowerCase()) ?? null })
    cursor = match.index + match[0].length
  }

  if (cursor < text.length) {
    segments.push({ text: text.slice(cursor), mention: null })
  }

  return segments
}

const timeFormatter = new Intl.DateTimeFormat(undefined, { hour: '2-digit', minute: '2-digit' })
const dateTimeFormatter = new Intl.DateTimeFormat(undefined, { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })

/**
 * Format in the viewer's own time zone; falls back to the server-formatted time.
 *
 * @param {{ created_at?: string, time?: string }} message
 */
export function formatMessageTime(message) {
  const date = message?.created_at ? new Date(message.created_at) : null

  if (!date || Number.isNaN(date.getTime())) {
    return message?.time ?? ''
  }

  return date.toDateString() === new Date().toDateString() ? timeFormatter.format(date) : dateTimeFormatter.format(date)
}

/**
 * Toggle the user's reaction locally, mirroring what the server will do, for an instant UI.
 *
 * @param {Array<{ emoji: string, count: number, users?: Array<{ id: number, name: string }> }>} reactions
 * @param {string} emoji
 * @param {{ id: number, name: string }} user
 */
export function toggleReactionLocally(reactions, emoji, user) {
  const next = (reactions ?? []).map((reaction) => ({ ...reaction, users: [...(reaction.users ?? [])] }))
  const reaction = next.find((item) => item.emoji === emoji)

  if (!reaction) {
    next.push({ emoji, count: 1, users: [{ id: user.id, name: user.name }] })

    return next
  }

  if (reaction.users.some((reactor) => reactor.id === user.id)) {
    reaction.users = reaction.users.filter((reactor) => reactor.id !== user.id)
    reaction.count = Math.max(0, reaction.count - 1)

    return next.filter((item) => item.count > 0)
  }

  reaction.users.push({ id: user.id, name: user.name })
  reaction.count += 1

  return next
}
