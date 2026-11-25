import { useEffect, useState } from 'react';
import { useAuth } from '../app/auth';
import { api, type Page } from './api/client';
import type { EducationalStage, GradeLevel } from './api/types';

/** Map of grade-level id → Arabic name, loaded only when the user may read stages and grades. */
export function useGradeNames(enabled = true): Map<string, string> {
  const { can } = useAuth();
  const allowed = enabled && can('academic.stages.view') && can('academic.grades.view');
  const [names, setNames] = useState<Map<string, string>>(() => new Map());

  useEffect(() => {
    if (!allowed) return;
    const controller = new AbortController();
    (async () => {
      const stages = await api.get<Page<EducationalStage>>('/api/academic/stages', undefined, controller.signal);
      const grades = await Promise.all(
        stages.data.map((stage) => api.get<Page<GradeLevel>>(`/api/academic/stages/${stage.id}/grades`, undefined, controller.signal)),
      );
      const map = new Map<string, string>();
      for (const page of grades) for (const grade of page.data) map.set(String(grade.id), grade.name_ar);
      setNames(map);
    })().catch(() => undefined);
    return () => controller.abort();
  }, [allowed]);

  return names;
}
