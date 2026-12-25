<script setup lang="ts">
definePageMeta({ layout: false })
const auth = useAuth()
const email = ref('')
const password = ref('')
const loading = ref(false)
const error = ref('')

async function submit() {
  loading.value = true
  error.value = ''
  try {
    await auth.login(email.value, password.value)
    await navigateTo('/tickets')
  } catch (exception: any) {
    error.value = exception?.data?.message || 'Не удалось войти. Проверьте данные.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="auth-page">
    <section class="auth-visual">
      <div class="auth-brand"><span class="brand-mark">S</span> SupportChat</div>
      <div class="auth-copy">
        <div class="eyebrow" style="color:#d8ddff">SUPPORT WORKSPACE</div>
        <h1>Общение с клиентами. Просто и эффективно.</h1>
        <p>Все обращения, сообщения и решения — в едином рабочем пространстве вашей команды.</p>
      </div>
      <div class="auth-foot">SupportChat · Customer experience platform</div>
    </section>
    <section class="auth-panel">
      <form class="auth-form" @submit.prevent="submit">
        <div class="eyebrow">С ВОЗВРАЩЕНИЕМ</div>
        <h2>Войти в систему</h2>
        <p>Введите данные своей учётной записи.</p>
        <div v-if="error" class="auth-error">{{ error }}</div>
        <label class="field-label">Электронная почта
          <input v-model="email" type="email" autocomplete="username" placeholder="name@example.com" required>
        </label>
        <label class="field-label">Пароль
          <input v-model="password" type="password" autocomplete="current-password" placeholder="Введите пароль" required>
        </label>
        <button class="button button-primary" :disabled="loading">{{ loading ? 'Входим...' : 'Войти в аккаунт →' }}</button>
      </form>
    </section>
  </div>
</template>
