<script setup lang="ts">
import type { Ticket } from '~/types/api'

const auth = useAuth()
const api = useTickets()
const tickets = ref<Ticket[]>([])
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)
const loading = ref(true)
const error = ref('')
const search = ref('')
const filter = ref<'all' | 'open' | 'closed'>('all')
const realtime = useRealtime()
let unsubscribeNewTickets: (() => void) | undefined
let unsubscribeConnection: (() => void) | undefined

const isSupport = computed(() => auth.user.value?.role === 'support')
const filteredTickets = computed(() => tickets.value.filter(ticket => {
  const statusMatch = filter.value === 'all' || ticket.status === filter.value
  const searchMatch = `${ticket.subject} ${ticket.user?.name ?? ''} #${ticket.id}`
    .toLowerCase().includes(search.value.toLowerCase())
  return statusMatch && searchMatch
}))

async function loadTickets(targetPage = page.value, silent = false) {
  if (!silent) {
    loading.value = true
    error.value = ''
  }
  try {
    const result = await api.getTickets(targetPage)
    tickets.value = result.data
    page.value = result.meta.current_page
    lastPage.value = result.meta.last_page
    total.value = result.meta.total
  } catch (exception: any) {
    if (!silent) error.value = exception?.data?.message || 'Не удалось загрузить обращения'
  } finally {
    if (!silent) loading.value = false
  }
}

function formatDate(value: string) {
  return new Intl.DateTimeFormat('ru-RU', {
    day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
  }).format(new Date(value))
}

onMounted(async () => {
  await loadTickets(1)
  try {
    if (isSupport.value) {
      unsubscribeNewTickets = await realtime.subscribeToNewTickets(() => loadTickets(page.value, true))
    }
    unsubscribeConnection = await realtime.onConnected(() => loadTickets(page.value, true))
  } catch (error) {
    console.error('Realtime connection failed:', error)
  }
})
onUnmounted(() => {
  unsubscribeNewTickets?.()
  unsubscribeConnection?.()
})
</script>

<template>
  <div class="page-container">
    <header class="page-header">
      <div>
        <div class="eyebrow">SUPPORT WORKSPACE</div>
        <h1>{{ isSupport ? 'Обращения клиентов' : 'Мои обращения' }}</h1>
        <p>{{ isSupport ? 'Управляйте запросами и помогайте клиентам.' : 'Все ваши обращения в одном месте.' }}</p>
      </div>
      <NuxtLink v-if="!isSupport" to="/tickets/new" class="button button-primary">
        ＋ Новое обращение
      </NuxtLink>
    </header>

    <div class="stats-grid">
      <div class="stat-card"><span>Обращений на странице</span><strong>{{ tickets.length }}</strong></div>
      <div class="stat-card"><span>Открытые</span><strong class="stat-blue">{{ tickets.filter(t => t.status === 'open').length }}</strong></div>
      <div class="stat-card"><span>Всего в системе</span><strong>{{ total }}</strong></div>
    </div>

    <section class="content-card">
      <div class="list-toolbar">
        <div class="filter-tabs">
          <button v-for="item in [{key:'all',label:'Все'},{key:'open',label:'Открытые'},{key:'closed',label:'Закрытые'}]"
            :key="item.key" class="filter-tab" :class="{active:filter===item.key}"
            @click="filter = item.key as typeof filter">{{ item.label }}</button>
        </div>
        <input v-model="search" class="search-input" placeholder="Поиск обращений...">
      </div>

      <div v-if="loading" class="state-message">Загружаем обращения...</div>
      <div v-else-if="error" class="state-message state-error">
        {{ error }} <button class="text-button" @click="loadTickets()">Повторить</button>
      </div>
      <div v-else-if="!filteredTickets.length" class="empty-state">
        <div class="empty-icon">▤</div>
        <h3>Обращений пока нет</h3>
        <p>{{ search ? 'По вашему запросу ничего не найдено.' : 'Создайте первое обращение или дождитесь нового запроса.' }}</p>
      </div>
      <div v-else class="ticket-list">
        <NuxtLink v-for="ticket in filteredTickets" :key="ticket.id"
          :to="`/tickets/${ticket.id}`" class="ticket-row">
          <div class="ticket-symbol">#</div>
          <div class="ticket-main">
            <div class="ticket-title"><strong>{{ ticket.subject }}</strong><span class="ticket-id">#{{ ticket.id }}</span></div>
            <div class="ticket-meta">
              <span v-if="isSupport && ticket.user">{{ ticket.user.name }}</span>
              <span>{{ ticket.messages_count ?? 0 }} сообщ.</span>
              <span>{{ formatDate(ticket.created_at) }}</span>
            </div>
          </div>
          <span class="status-badge" :class="`status-${ticket.status}`">{{ ticket.status === 'open' ? 'Открыто' : 'Закрыто' }}</span>
          <span class="ticket-arrow">→</span>
        </NuxtLink>
      </div>

      <footer v-if="lastPage > 1" class="pagination">
        <span>Страница {{ page }} из {{ lastPage }} · {{ total }} обращений</span>
        <div class="pagination-actions">
          <button :disabled="page <= 1 || loading" @click="loadTickets(page - 1)">← Назад</button>
          <button :disabled="page >= lastPage || loading" @click="loadTickets(page + 1)">Далее →</button>
        </div>
      </footer>
    </section>
  </div>
</template>
