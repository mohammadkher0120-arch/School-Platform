import { api } from './client';
import { getData, postData } from './endpoints';
import type { ChatMessage, Conversation, MessagePage, UserAccount } from './types';

export type MessageCursor = { before_id: number } | { after_id: number } | null;

/** docs/api/05 — conversations and messages (polled; no push channel yet). */
export const chatApi = {
  inbox: (signal?: AbortSignal) => getData<Conversation[]>('/api/conversations', undefined, signal),
  /** Whom the caller may message directly (the pairing rule of docs/api/05), filtered by name or email. */
  contacts: (search: string | undefined, signal?: AbortSignal) => getData<UserAccount[]>('/api/conversations/contacts', { search }, signal),
  openDirect: (userId: number) => postData<Conversation>('/api/conversations/direct', { user_id: userId }),
  messages: (conversationId: number, cursor: MessageCursor, signal?: AbortSignal) =>
    api.get<MessagePage>(`/api/conversations/${conversationId}/messages`, cursor ?? undefined, signal),
  send: (conversationId: number, body: string) => postData<ChatMessage>(`/api/conversations/${conversationId}/messages`, { body }),
  markRead: (conversationId: number, messageId?: number) =>
    postData<{ conversation_id: number; last_read_message_id: number | null }>(`/api/conversations/${conversationId}/read`, messageId ? { message_id: messageId } : {}),
  remove: (messageId: number) => api.delete<void>(`/api/messages/${messageId}`),
};
