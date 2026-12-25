<script setup lang="ts">
const auth = useAuth()
const route = useRoute()

async function logout() {
  await auth.logout()
}
</script>

<template>
  <div class="app-shell">
    <aside class="sidebar">
      <NuxtLink to="/tickets" class="brand">
        <span class="brand-mark">S</span>
        <span>
          <span class="brand-name">SupportChat</span>
          <span class="brand-caption">Customer workspace</span>
        </span>
      </NuxtLink>

      <nav>
        <div class="nav-label">WORKSPACE</div>
        <NuxtLink
          to="/tickets"
          class="nav-link"
          :class="{ active: route.path.startsWith('/tickets') }"
        >
          <span class="nav-icon">▤</span>
          Обращения
        </NuxtLink>
      </nav>

      <div class="sidebar-bottom">
        <div class="profile-card">
          <div class="avatar">{{ auth.user.value?.name?.charAt(0).toUpperCase() }}</div>
          <div>
            <div class="profile-name">{{ auth.user.value?.name }}</div>
            <div class="profile-role">
              {{ auth.user.value?.role === 'support' ? 'Служба поддержки' : 'Клиент' }}
            </div>
          </div>
          <button class="logout-button" title="Выйти" @click="logout">↗</button>
        </div>
      </div>
    </aside>

    <main class="main-area">
      <header class="topbar">
        <div class="breadcrumb">SupportChat <span>/</span> Workspace</div>
        <div class="topbar-right"><span><i class="online-dot" /> Система активна</span></div>
      </header>
      <slot />
    </main>
  </div>
</template>
