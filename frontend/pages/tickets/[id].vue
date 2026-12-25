<script setup lang="ts">
import type { Ticket, TicketMessage } from '~/types/api'

const route = useRoute()
const auth = useAuth()
const api = useTickets()
const ticket = ref<Ticket | null>(null)
const messages = ref<TicketMessage[]>([])
const loading = ref(true)
const loadingOlder = ref(false)
const hasMore = ref(false)
const beforeId = ref<number | null>(null)
const sending = ref(false)
const changingStatus = ref(false)
const message = ref('')
const error = ref('')
const realtime = useRealtime()
let unsubscribeTicket: (() => void) | undefined
let unsubscribeConnection: (() => void) | undefined
const ticketId = computed(() => Number(route.params.id))
const isSupport = computed(() => auth.user.value?.role === 'support')
const canSend = computed(() => ticket.value?.status === 'open' && !ticket.value?.archived_at)

function appendMessage(item: TicketMessage) {
  if (messages.value.some(existing => existing.id === item.id)) return
  messages.value = [...messages.value, item].sort((a, b) => a.id - b.id)
}

async function loadTicket() {
  loading.value = true
  error.value = ''
  try {
    ticket.value = await api.getTicket(ticketId.value)
    const page = await api.getMessages(ticketId.value)
    messages.value = page.data
    hasMore.value = page.meta.has_more
    beforeId.value = page.meta.next_before_id
  } catch (exception: any) {
    error.value = exception?.data?.message || 'Не удалось загрузить обращение'
  } finally {
    loading.value = false
  }
}

async function loadOlder() {
  if (loadingOlder.value || !hasMore.value || !beforeId.value) return
  loadingOlder.value = true
  const container = document.querySelector('.messages-container')
  const oldHeight = container?.scrollHeight ?? 0
  const oldTop = container?.scrollTop ?? 0
  try {
    const page = await api.getMessages(ticketId.value, beforeId.value)
    messages.value = [...page.data, ...messages.value]
    hasMore.value = page.meta.has_more
    beforeId.value = page.meta.next_before_id
    await nextTick()
    if (container) container.scrollTop = container.scrollHeight - oldHeight + oldTop
  } catch {
    error.value = 'Не удалось загрузить предыдущие сообщения'
  } finally {
    loadingOlder.value = false
  }
}

async function refreshMessages() {
  if (document.visibilityState !== 'visible') return

  try {
    let afterId = messages.value.reduce(
      (latest, item) => Math.max(latest, item.id),
      0,
    )

    let hasMore = true

    while (hasMore) {
      const page = await api.getMessagesAfter(ticketId.value, afterId)

      for (const item of page.data) {
        appendMessage(item)
      }

      hasMore = page.meta.has_more

      if (hasMore) {
        const nextAfterId = page.meta.next_after_id

        if (nextAfterId === null || nextAfterId <= afterId) {
          throw new Error('Invalid message synchronization cursor.')
        }

        afterId = nextAfterId
      }
    }

    if (ticket.value) {
      ticket.value = await api.getTicket(ticketId.value)
    }
  } catch {
    // API остаётся источником истины; следующая синхронизация повторит запрос.
  }
}

async function sendMessage() {
  const body = message.value.trim()
  if (!body || !canSend.value || sending.value) return
  sending.value = true
  error.value = ''
  try {
    const created = await api.sendMessage(ticketId.value, body)
    appendMessage(created)
    message.value = ''
    await nextTick()
    scrollToBottom()
  } catch (exception: any) {
    error.value = exception?.data?.message || 'Не удалось отправить сообщение'
  } finally {
    sending.value = false
  }
}

async function changeStatus(action: 'close' | 'reopen' | 'archive') {
  if (!ticket.value) return
  const labels = { close: 'закрыть обращение', reopen: 'открыть обращение повторно', archive: 'архивировать обращение' }
  if (!confirm(`Вы действительно хотите ${labels[action]}?`)) return
  changingStatus.value = true
  error.value = ''
  try {
    ticket.value = await api.changeStatus(ticketId.value, action)
    if (action === 'archive') await navigateTo('/tickets')
  } catch (exception: any) {
    error.value = exception?.data?.message || 'Не удалось изменить обращение'
  } finally {
    changingStatus.value = false
  }
}

function scrollToBottom() {
  const container = document.querySelector('.messages-container')
  if (container) container.scrollTop = container.scrollHeight
}
function formatDate(value: string) {
  return new Intl.DateTimeFormat('ru-RU', {
    day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit',
  }).format(new Date(value))
}
function isOwnMessage(item: TicketMessage) {
  return item.user.id === auth.user.value?.id
}

onMounted(async () => {
  await loadTicket()
  await nextTick()
  scrollToBottom()
  try {
    unsubscribeTicket = await realtime.subscribeToTicket(ticketId.value, appendMessage)
    unsubscribeConnection = await realtime.onConnected(refreshMessages)
  } catch (exception) {
    console.error('Realtime connection failed:', exception)
  }
})
onUnmounted(() => {
  unsubscribeTicket?.()
  unsubscribeConnection?.()
})
</script>

<template>
  <div class="page-container chat-page">
    <NuxtLink to="/tickets" class="back-link">← Все обращения</NuxtLink>
    <div v-if="loading" class="state-message">Загружаем переписку...</div>
    <div v-else-if="error && !ticket" class="state-message state-error">{{ error }}</div>

    <template v-else-if="ticket">
      <header class="chat-header">
        <div class="chat-heading">
          <div class="eyebrow">ОБРАЩЕНИЕ #{{ ticket.id }}</div>
          <h1>{{ ticket.subject }}</h1>
          <div class="ticket-meta">
            <span v-if="ticket.user">Автор: {{ ticket.user.name }}</span>
            <span>{{ formatDate(ticket.created_at) }}</span>
            <span class="status-badge" :class="`status-${ticket.status}`">{{ ticket.status === 'open' ? 'Открыто' : 'Закрыто' }}</span>
          </div>
        </div>
        <div class="chat-actions">
          <button v-if="ticket.status === 'open'" class="button button-secondary" :disabled="changingStatus" @click="changeStatus('close')">Закрыть</button>
          <button v-else class="button button-secondary" :disabled="changingStatus" @click="changeStatus('reopen')">Открыть повторно</button>
          <button v-if="isSupport" class="button button-danger" :disabled="changingStatus" @click="changeStatus('archive')">Архивировать</button>
        </div>
      </header>

      <section class="content-card chat-card">
        <div class="messages-container">
          <div class="conversation-start"><span>ИСТОРИЯ ПЕРЕПИСКИ</span></div>
          <button v-if="hasMore" class="load-older" :disabled="loadingOlder" @click="loadOlder">
            {{ loadingOlder ? 'Загрузка...' : '↑ Загрузить предыдущие сообщения' }}
          </button>
          <div v-for="item in messages" :key="item.id" class="message-row" :class="{'message-own':isOwnMessage(item)}">
            <div class="message-avatar">{{ item.user.name.charAt(0).toUpperCase() }}</div>
            <div class="message-content">
              <div class="message-author">
                <strong>{{ item.user.name }}</strong>
                <span>{{ item.user.role === 'support' ? 'Поддержка' : 'Клиент' }}</span>
                <time>{{ formatDate(item.created_at) }}</time>
              </div>
              <div class="message-bubble">{{ item.body }}</div>
            </div>
          </div>
          <div v-if="!messages.length" class="empty-state"><p>Сообщений пока нет.</p></div>
        </div>

        <div v-if="canSend" class="message-composer">
          <div v-if="error" class="alert alert-error">{{ error }}</div>
          <form class="composer-form" @submit.prevent="sendMessage">
            <textarea v-model="message" rows="2" maxlength="10000" placeholder="Напишите сообщение..." @keydown.enter.exact.prevent="sendMessage" />
            <button class="button button-primary send-button" :disabled="sending || !message.trim()">
              {{ sending ? 'Отправка...' : 'Отправить' }} <span>↑</span>
            </button>
          </form>
          <div class="composer-hint">Enter — отправить · Shift + Enter — новая строка</div>
        </div>
        <div v-else class="closed-notice">Обращение закрыто. Чтобы продолжить общение, откройте его повторно.</div>
      </section>
    </template>
  </div>
</template>
