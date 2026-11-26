import { useAuth } from '../../../app/auth';
import type { Group } from '../../../lib/api/types';

/**
 * Who the viewer is inside one group, mirroring the backend scope: the administrator and the group's own teacher run
 * it; a student only sees their own records.
 */
export function useGroupAccess(group: Group | null) {
  const { user, perspective, can } = useAuth();
  const runs = group !== null && (perspective === 'admin' || (perspective === 'teacher' && user?.teacher_id === group.teacher_id));
  return { runs, isStudent: perspective === 'student', can };
}
