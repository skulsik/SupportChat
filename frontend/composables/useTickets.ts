import type {
  ApiResource,
  MessagePage,
  PaginatedCollection,
  Ticket,
  TicketMessage,
} from '~/types/api'

export function useTickets() {
  const api = useApi()

  async function getTickets(page = 1) {
    return api.request<PaginatedCollection<Ticket>>(
      `/api/tickets?page=${page}`,
    )
  }

  async function getTicket(id: number): Promise<Ticket> {
    const response = await api.request<ApiResource<Ticket>>(
      `/api/tickets/${id}`,
    )
    return response.data
  }

  async function getMessages(
    ticketId: number,
    beforeId?: number,
  ): Promise<MessagePage> {
    const query = beforeId ? `?before_id=${beforeId}` : ''
    return api.request<MessagePage>(
      `/api/tickets/${ticketId}/messages${query}`,
    )
  }

  async function getMessagesAfter(
    ticketId: number,
    afterId: number,
  ): Promise<MessagePage> {
    return api.request<MessagePage>(
      `/api/tickets/${ticketId}/messages?after_id=${afterId}`,
    )
  }

  async function createTicket(
    subject: string,
    message: string,
  ): Promise<Ticket> {
    const response = await api.request<ApiResource<Ticket>>('/api/tickets', {
      method: 'POST',
      body: {
        subject,
        message,
        client_message_id: crypto.randomUUID(),
      },
    })
    return response.data
  }

  async function sendMessage(
    ticketId: number,
    message: string,
  ): Promise<TicketMessage> {
    const response = await api.request<ApiResource<TicketMessage>>(
      `/api/tickets/${ticketId}/messages`,
      {
        method: 'POST',
        body: {
          message,
          client_message_id: crypto.randomUUID(),
        },
      },
    )
    return response.data
  }

  async function changeStatus(
    ticketId: number,
    action: 'close' | 'reopen' | 'archive' | 'restore',
  ): Promise<Ticket> {
    const response = await api.request<ApiResource<Ticket>>(
      `/api/tickets/${ticketId}/${action}`,
      { method: 'PATCH' },
    )
    return response.data
  }

  return {
    getTickets,
    getTicket,
    getMessages,
    getMessagesAfter,
    createTicket,
    sendMessage,
    changeStatus,
  }
}
