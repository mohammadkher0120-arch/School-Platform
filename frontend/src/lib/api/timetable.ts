import { getData } from './endpoints';
import type { Timetable } from './types';

/** docs/api/01 — seven days of the account's groups. */
export const timetableApi = {
  week: (from: string, signal?: AbortSignal) => getData<Timetable>('/api/timetable', { from }, signal),
};
