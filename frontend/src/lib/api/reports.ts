import { downloadFile } from './client';
import { getData } from './endpoints';
import type { Certificate, Transcript } from './types';

/** docs/api/02 — transcripts, the group spreadsheets (CSV for Excel) and completion certificates. */
export const reportsApi = {
  transcript: (studentId: number, signal?: AbortSignal) => getData<Transcript>(`/api/students/${studentId}/transcript`, undefined, signal),
  attendanceSheet: (groupId: number) => downloadFile(`/api/groups/${groupId}/reports/attendance`),
  gradesSheet: (groupId: number) => downloadFile(`/api/groups/${groupId}/reports/grades`),
  certificate: (enrollmentId: number, signal?: AbortSignal) => getData<Certificate>(`/api/enrollments/${enrollmentId}/certificate`, undefined, signal),
};
