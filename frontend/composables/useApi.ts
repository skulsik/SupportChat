export function useApi() {
  const config = useRuntimeConfig()

  function getXsrfToken(): string | undefined {
    if (!import.meta.client) {
      return undefined
    }

    const cookie = document.cookie
      .split('; ')
      .find((item) => item.startsWith('XSRF-TOKEN='))

    return cookie
      ? decodeURIComponent(cookie.substring('XSRF-TOKEN='.length))
      : undefined
  }

  async function request<T>(
    path: string,
    options: Parameters<typeof $fetch<T>>[1] = {},
  ): Promise<T> {
    const headers = new Headers(options.headers as HeadersInit | undefined)
    const xsrfToken = getXsrfToken()

    if (xsrfToken) {
      headers.set('X-XSRF-TOKEN', xsrfToken)
    }

    headers.set('Accept', 'application/json')

    return await $fetch<T>(path, {
      ...options,
      baseURL: config.public.apiBase,
      credentials: 'include',
      headers,
    })
  }

  async function csrf(): Promise<void> {
    await request('/sanctum/csrf-cookie')
  }

  return {
    request,
    csrf,
  }
}
