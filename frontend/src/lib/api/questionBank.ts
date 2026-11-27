import { api } from './client';
import { getPage, postData, putData } from './endpoints';
import type { QuestionInput } from './learning';
import type { BankQuestion, QuestionKind } from './types';

export interface BankFilters {
  course_id?: number;
  kind?: QuestionKind;
  search?: string;
}

export type BankQuestionInput = QuestionInput & { course_id: number };

/** docs/api/04 — the question bank of each course. */
export const questionBankApi = {
  page: (filters: BankFilters, afterId: string | null, signal?: AbortSignal) => getPage<BankQuestion>('/api/question-bank', afterId, { ...filters }, signal),
  create: (body: BankQuestionInput) => postData<BankQuestion>('/api/question-bank', body),
  update: (id: number, body: BankQuestionInput) => putData<BankQuestion>(`/api/question-bank/${id}`, body),
  remove: (id: number) => api.delete<void>(`/api/question-bank/${id}`),
};
