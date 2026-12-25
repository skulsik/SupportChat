export type UserRole = 'customer' | 'support'
export type TicketStatus = 'open' | 'closed'

export interface User {
  id: number
  name: string
  email: string
  role: UserRole
}

export interface TicketUser {
  id: number
  name: string
}

export interface MessageUser extends TicketUser {
  role: UserRole
}

export interface TicketMessage {
  id: number
  ticket_id: number
  body: string
  client_message_id: string | null
  created_at: string
  user: MessageUser
}

export interface Ticket {
  id: number
  subject: string
  status: TicketStatus
  closed_at: string | null
  archived_at: string | null
  created_at: string
  updated_at: string
  messages_count?: number
  user?: TicketUser
  messages?: TicketMessage[]
}

export interface ApiResource<T> {
  data: T
}

export interface PaginationMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

export interface PaginatedCollection<T> {
  data: T[]
  links: {
    first: string | null
    last: string | null
    prev: string | null
    next: string | null
  }
  meta: PaginationMeta
}

export interface MessagePage {
  data: TicketMessage[]
  meta: {
    per_page: number
    has_more: boolean
    next_before_id: number | null
    next_after_id: number | null
  }
}
