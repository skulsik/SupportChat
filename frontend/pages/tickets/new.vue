<script setup lang="ts">
const api = useTickets()
const subject = ref('')
const message = ref('')
const error = ref('')
const submitting = ref(false)

async function submit() {
  error.value = ''
  if (subject.value.trim().length < 3 || message.value.trim().length < 3) {
    error.value = 'Заполните тему и сообщение (минимум 3 символа).'
    return
  }
  submitting.value = true
  try {
    const ticket = await api.createTicket(subject.value.trim(), message.value.trim())
    await navigateTo(`/tickets/${ticket.id}`)
  } catch (exception: any) {
    error.value = exception?.data?.message || exception?.data?.errors?.subject?.[0]
      || exception?.data?.errors?.message?.[0] || 'Не удалось создать обращение'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div class="page-container narrow-container">
    <NuxtLink to="/tickets" class="back-link">← Все обращения</NuxtLink>
    <header class="page-header compact-header">
      <div><div class="eyebrow">NEW REQUEST</div><h1>Новое обращение</h1><p>Опишите вопрос, и команда поддержки поможет вам.</p></div>
    </header>
    <form class="content-card ticket-form" @submit.prevent="submit">
      <div v-if="error" class="alert alert-error">{{ error }}</div>
      <label class="field-label">Тема обращения
        <input v-model="subject" maxlength="255" placeholder="Например: Не могу войти в аккаунт" required>
      </label>
      <label class="field-label">Опишите проблему
        <textarea v-model="message" rows="7" maxlength="10000" placeholder="Подробно опишите ваш вопрос..." required />
      </label>
      <div class="form-actions">
        <NuxtLink to="/tickets" class="button button-secondary">Отмена</NuxtLink>
        <button class="button button-primary" :disabled="submitting">{{ submitting ? 'Создаём...' : 'Создать обращение →' }}</button>
      </div>
    </form>
  </div>
</template>
