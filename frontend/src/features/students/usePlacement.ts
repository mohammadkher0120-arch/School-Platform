import { useAuth } from '../../app/auth';
import { useShellData } from '../../app/shell-data';
import { useGradeNames } from '../../lib/useGradeNames';
import { useResource } from '../../lib/useKeyset';
import { fetchCurrentPlacement } from './api';

/** Current class of a student for profile headers; null while unknown, unavailable or not enrolled. */
export function usePlacement(studentId: string | null): string | null {
  const { can } = useAuth();
  const { calendar } = useShellData();
  const grades = useGradeNames();
  const currentYearId = calendar.find(({ year }) => year.is_current)?.year.id ?? null;
  const placement = useResource(
    (signal) => (studentId ? fetchCurrentPlacement(studentId, currentYearId, can, (id) => grades.get(id), signal) : Promise.resolve(null)),
    `placement-${studentId}-${currentYearId}-${grades.size}`,
  );
  return placement.data ?? null;
}
