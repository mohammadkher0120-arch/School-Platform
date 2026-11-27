import { getData, getPage, postData, type FormPayload } from './endpoints';
import type { AccountSummary, Invoice, InvoiceStatus, LedgerEntry, OwnFinance, Payment, PaymentMethod } from './types';

export interface InvoiceFilters {
  student_id?: number;
  status?: InvoiceStatus;
}

export interface InvoiceInput {
  enrollment_id?: number;
  student_id?: number;
  lines?: Array<{ description: string; amount: string }>;
  due_date?: string | null;
  notes?: string | null;
}

export interface Allocation {
  invoice_id: number;
  amount: string;
}

export interface PaymentInput {
  student_id: number;
  amount: string;
  method: PaymentMethod;
  reference?: string | null;
  notes?: string | null;
  paid_on?: string | null;
  allocations?: Allocation[];
  auto_allocate?: boolean;
}

/** docs/api/05 — invoices, payments, refunds and the student ledger. */
export const financeApi = {
  invoices: (filters: InvoiceFilters, afterId: string | null, signal?: AbortSignal) => getPage<Invoice>('/api/invoices', afterId, { ...filters }, signal),
  invoice: (id: number, signal?: AbortSignal) => getData<Invoice>(`/api/invoices/${id}`, undefined, signal),
  createInvoice: (body: InvoiceInput) => postData<Invoice>('/api/invoices', body),
  voidInvoice: (id: number, reason: string) => postData<Invoice>(`/api/invoices/${id}/void`, { reason }),
  payments: (studentId: number | undefined, afterId: string | null, signal?: AbortSignal) =>
    getPage<Payment>('/api/payments', afterId, { student_id: studentId }, signal),
  recordPayment: (body: PaymentInput | FormPayload) => postData<Payment>('/api/payments', body),
  allocate: (id: number, body: { allocations: Allocation[] } | { auto_allocate: true }) => postData<Payment>(`/api/payments/${id}/allocate`, body),
  refund: (id: number, body: { amount: string; reason: string; invoice_id?: number | null }) => postData<Payment>(`/api/payments/${id}/refund`, body),
  statement: (studentId: number, afterId: string | null, signal?: AbortSignal) =>
    getPage<LedgerEntry, { summary: AccountSummary }>(`/api/students/${studentId}/statement`, afterId, {}, signal),
  mine: (signal?: AbortSignal) => getData<OwnFinance>('/api/me/finance', undefined, signal),
};
