import { api, downloadFile } from './client';
import { getData, patchData, postData, putData, uploadData, getPage, type FormPayload } from './endpoints';
import type {
  AttendanceRecord,
  AttendanceStatus,
  Correction,
  Exam,
  ExamMark,
  GroupSession,
  HomeworkAssignment,
  HomeworkState,
  HomeworkSubmission,
  MarkRosterLine,
  Material,
  MaterialType,
  SessionDetail,
  SubmissionRosterLine,
} from './types';

/** docs/api/03 — lecture materials. Files are uploaded as multipart and downloaded with the session. */
export interface MaterialUpload {
  type: MaterialType;
  title: string;
  description: string | null;
  sort_order: number | null;
  published_at: string | null;
  file: File | null;
  external_url: string | null;
}

function materialForm(input: MaterialUpload): FormData {
  const form = new FormData();
  form.append('type', input.type);
  form.append('title', input.title);
  if (input.description) form.append('description', input.description);
  if (input.sort_order !== null) form.append('sort_order', String(input.sort_order));
  if (input.published_at) form.append('published_at', input.published_at);
  if (input.type === 'link' && input.external_url) form.append('external_url', input.external_url);
  if (input.type !== 'link' && input.file) form.append('file', input.file);
  return form;
}

export const materialsApi = {
  list: (groupId: number, signal?: AbortSignal) => getData<Material[]>(`/api/groups/${groupId}/materials`, undefined, signal),
  create: (groupId: number, input: MaterialUpload) => uploadData<Material>(`/api/groups/${groupId}/materials`, materialForm(input)),
  update: (id: number, body: FormPayload) => patchData<Material>(`/api/materials/${id}`, body),
  remove: (id: number) => api.delete<void>(`/api/materials/${id}`),
  download: (path: string) => downloadFile(path),
};

/** docs/api/03 — homework, submissions and grading. */
export interface HomeworkInput {
  title: string;
  description: string;
  due_at: string;
  max_score: string | null;
  allow_late: boolean;
  attachment: File | null;
}

export const homeworkApi = {
  list: (groupId: number, signal?: AbortSignal) => getData<HomeworkAssignment[]>(`/api/groups/${groupId}/homework`, undefined, signal),
  show: (id: number, signal?: AbortSignal) => getData<HomeworkAssignment>(`/api/homework/${id}`, undefined, signal),
  create: (groupId: number, input: HomeworkInput) => {
    const form = new FormData();
    form.append('title', input.title);
    form.append('description', input.description);
    form.append('due_at', input.due_at);
    if (input.max_score) form.append('max_score', input.max_score);
    form.append('allow_late', input.allow_late ? '1' : '0');
    if (input.attachment) form.append('attachment', input.attachment);
    return uploadData<HomeworkAssignment>(`/api/groups/${groupId}/homework`, form);
  },
  update: (id: number, body: FormPayload) => patchData<HomeworkAssignment>(`/api/homework/${id}`, body),
  remove: (id: number) => api.delete<void>(`/api/homework/${id}`),
  submissions: (id: number, signal?: AbortSignal) => getData<SubmissionRosterLine[]>(`/api/homework/${id}/submissions`, undefined, signal),
  mySubmission: (id: number, signal?: AbortSignal) => getData<HomeworkSubmission | null>(`/api/homework/${id}/submission`, undefined, signal),
  submit: (id: number, body: string | null, attachment: File | null) => {
    if (!attachment) return putData<HomeworkSubmission>(`/api/homework/${id}/submission`, { body });
    const form = new FormData();
    if (body) form.append('body', body);
    form.append('attachment', attachment);
    return uploadData<HomeworkSubmission>(`/api/homework/${id}/submission`, form, 'PUT');
  },
  grade: (submissionId: number, body: { score: string | null; feedback: string | null }) =>
    postData<HomeworkSubmission>(`/api/submissions/${submissionId}/grade`, body),
  mine: (state: HomeworkState | undefined, afterId: string | null, signal?: AbortSignal) =>
    getPage<HomeworkAssignment>('/api/me/homework', afterId, { state }, signal),
  gradingQueue: (groupId: number | undefined, afterId: string | null, signal?: AbortSignal) =>
    getPage<HomeworkSubmission>('/api/teacher/homework/pending', afterId, { group_id: groupId }, signal),
  download: (path: string) => downloadFile(path),
};

/** docs/api/04 — sessions and attendance. */
export const attendanceApi = {
  sessions: (groupId: number, signal?: AbortSignal) => getData<GroupSession[]>(`/api/groups/${groupId}/sessions`, undefined, signal),
  createSession: (groupId: number, body: { session_date: string; topic: string | null }) => postData<GroupSession>(`/api/groups/${groupId}/sessions`, body),
  session: (id: number, signal?: AbortSignal) => getData<SessionDetail>(`/api/sessions/${id}`, undefined, signal),
  record: (id: number, records: Array<{ student_id: number; status: AttendanceStatus; note?: string | null }>) =>
    postData<SessionDetail>(`/api/sessions/${id}/attendance`, { records }),
  correct: (recordId: number, body: { status: AttendanceStatus; reason: string }) => patchData<AttendanceRecord>(`/api/attendance/${recordId}`, body),
  corrections: (recordId: number, signal?: AbortSignal) => getData<Correction[]>(`/api/attendance/${recordId}/corrections`, undefined, signal),
};

/** docs/api/04 — exams and marks. */
export interface MarkEntry {
  student_id: number;
  score: string | null;
  is_absent: boolean;
  note?: string | null;
}

export const examsApi = {
  list: (groupId: number, signal?: AbortSignal) => getData<Exam[]>(`/api/groups/${groupId}/exams`, undefined, signal),
  create: (groupId: number, body: FormPayload) => postData<Exam>(`/api/groups/${groupId}/exams`, body),
  update: (id: number, body: FormPayload) => patchData<Exam>(`/api/exams/${id}`, body),
  remove: (id: number) => api.delete<void>(`/api/exams/${id}`),
  marks: (id: number, signal?: AbortSignal) => getData<MarkRosterLine[]>(`/api/exams/${id}/marks`, undefined, signal),
  record: (id: number, marks: MarkEntry[]) => postData<MarkRosterLine[]>(`/api/exams/${id}/marks`, { marks }),
  correct: (markId: number, body: { score: string | null; is_absent: boolean; reason: string }) => patchData<ExamMark>(`/api/marks/${markId}`, body),
  corrections: (markId: number, signal?: AbortSignal) => getData<Correction[]>(`/api/marks/${markId}/corrections`, undefined, signal),
};
