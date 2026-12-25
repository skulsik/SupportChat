import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import type { TicketMessage } from '~/types/api'

interface TicketCreatedPayload {
  ticket_id: number
}

interface RealtimeConfig {
  key: string
  host: string
  port: number
  scheme: string
}

let echo: Echo<'reverb'> | null = null
let connecting: Promise<Echo<'reverb'>> | null = null

function getXsrfToken(): string | undefined {
  const cookie = document.cookie
    .split('; ')
    .find(item => item.startsWith('XSRF-TOKEN='))

  return cookie
    ? decodeURIComponent(cookie.substring('XSRF-TOKEN='.length))
    : undefined
}

export function useRealtime() {
  const config = useRuntimeConfig()
  const api = useApi()

  async function connect(): Promise<Echo<'reverb'>> {
    if (echo) {
      return echo
    }

    if (connecting) {
      return connecting
    }

    connecting = (async () => {
      const settings = await api.request<RealtimeConfig>(
        '/api/realtime/config',
      )

      ;(window as any).Pusher = Pusher

      echo = new Echo({
        broadcaster: 'reverb',
        key: settings.key,
        wsHost: settings.host,
        wsPort: settings.port,
        wssPort: settings.port,
        forceTLS: settings.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        channelAuthorization: {
          customHandler: async ({ socketId, channelName }, callback) => {
            try {
              const xsrfToken = getXsrfToken()

              const response = await fetch(
                  `${config.public.apiBase}/broadcasting/auth`,
                  {
                    method: 'POST',
                    credentials: 'include',
                    headers: {
                      Accept: 'application/json',
                      'Content-Type': 'application/x-www-form-urlencoded',
                      ...(xsrfToken
                          ? { 'X-XSRF-TOKEN': xsrfToken }
                          : {}),
                    },
                    body: new URLSearchParams({
                      socket_id: socketId,
                      channel_name: channelName,
                    }).toString(),
                  },
              )

              const data = await response.json()

              if (!response.ok) {
                throw new Error(
                    data.message || `Broadcast authorization failed: ${response.status}`,
                )
              }

              callback(null, data)
            } catch (error) {
              callback(error as Error, null)
            }
          },
        },
      })

      return echo
    })()

    try {
      return await connecting
    } finally {
      connecting = null
    }
  }

  async function subscribeToTicket(
    ticketId: number,
    callback: (message: TicketMessage) => void,
  ) {
    const instance = await connect()

    const channel = instance
      .private(`tickets.${ticketId}`)
      .listen('.message.created', callback)

    return () => {
      instance.leave(`tickets.${ticketId}`)
    }
  }

  async function subscribeToNewTickets(
    callback: (payload: TicketCreatedPayload) => void,
  ) {
    const instance = await connect()

    instance
      .private('support.tickets')
      .listen('.ticket.created', callback)

    return () => {
      instance.leave('support.tickets')
    }
  }

  async function onConnected(callback: () => void) {
    const instance = await connect()
    const connection = (instance.connector as any).pusher.connection

    const handler = () => callback()

    connection.bind('connected', handler)

    // Обрабатываем и уже установленное соединение.
    if (connection.state === 'connected') {
      callback()
    }

    return () => {
      connection.unbind('connected', handler)
    }
  }

  function disconnect() {
    echo?.disconnect()
    echo = null
  }

  return {
    connect,
    subscribeToTicket,
    subscribeToNewTickets,
    onConnected,
    disconnect,
  }
}
