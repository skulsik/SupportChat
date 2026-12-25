import type { User, ApiResource } from '~/types/api'

export function useAuth() {
  const api = useApi()

  const user = useState<User | null>('auth.user', () => null)
  const initialized = useState<boolean>('auth.initialized', () => false)
  const loading = useState<boolean>('auth.loading', () => false)

  async function loadUser(force = false): Promise<User | null> {
    if (initialized.value && !force) {
      return user.value
    }

    loading.value = true

    try {
      const response = await api.request<ApiResource<{ user: User }>>('/api/user')
      user.value = response.data.user
    } catch (exception: any) {
      const status = exception?.response?.status
        ?? exception?.statusCode
        ?? exception?.status

      // Сбрасываем пользователя только при подтверждённой потере сессии.
      // Временные ошибки сети и сервера не должны завершать локальную сессию.
      if (status === 401) {
        user.value = null
      } else if (!user.value) {
        throw exception
      }
    } finally {
      initialized.value = true
      loading.value = false
    }

    return user.value
  }

  async function login(email: string, password: string): Promise<User> {
    await api.csrf()

    await api.request('/api/login', {
      method: 'POST',
      body: { email, password },
    })

    initialized.value = false

    const authenticatedUser = await loadUser(true)

    if (!authenticatedUser) {
      throw new Error('Не удалось получить данные пользователя')
    }

    return authenticatedUser
  }

  async function logout(): Promise<void> {
    try {
      await api.request('/api/logout', {
        method: 'POST',
      })
    } finally {
      user.value = null
      initialized.value = true
      await navigateTo('/login')
    }
  }

  return {
    user,
    initialized,
    loading,
    loadUser,
    login,
    logout,
  }
}
