import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { Check } from 'lucide-react';
import type { StudentSummary } from '../../lib/api/types';
import { cx } from '../../lib/cx';
import { useDebouncedSearch } from '../../lib/useDebouncedSearch';
import { toFormValues, useEntityForm } from '../../components/forms/entityForm';
import { FormFields } from '../../components/forms/FormFields';
import { Button } from '../../components/ui/Button';
import { Dialog } from '../../components/ui/Dialog';
import { Alert, Skeleton } from '../../components/ui/Display';
import { FormField } from '../../components/ui/FormField';
import { SearchInput } from '../../components/ui/Input';
import { useToast } from '../../components/ui/Toast';
import { fetchStudents } from '../students/api';
import { guardiansApi, LINK_FIELDS } from './guardians';
import styles from './LinkStudentDialog.module.css';

/** Link a student to a guardian: search active students by name or number, then set the relationship flags. */
export function LinkStudentDialog({ open, guardianId, onClose, onSaved }: { open: boolean; guardianId: string; onClose: () => void; onSaved: () => void }) {
  const toast = useToast();
  const { search, setSearch, query, clear } = useDebouncedSearch();
  const [results, setResults] = useState<StudentSummary[] | null>(null);
  const [searchFailed, setSearchFailed] = useState(false);
  const [selected, setSelected] = useState<StudentSummary | null>(null);
  const [selectError, setSelectError] = useState<string | null>(null);
  const initial = useMemo(() => toFormValues(LINK_FIELDS, { relationship_type: 'father' }), []);
  const form = useEntityForm(LINK_FIELDS, initial, 'create');
  const { reset } = form;

  useEffect(() => {
    if (!open) return;
    clear();
    setSelected(null);
    setSelectError(null);
    reset(initial);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  useEffect(() => {
    if (!open || !query) {
      setResults(null);
      return;
    }
    const controller = new AbortController();
    setSearchFailed(false);
    setResults(null);
    fetchStudents({ q: query, status: 'active', archived: 'exclude' }, null, controller.signal)
      .then((page) => setResults(page.data.slice(0, 8)))
      .catch(() => !controller.signal.aborted && setSearchFailed(true));
    return () => controller.abort();
  }, [open, query]);

  const onSubmit = async (event: FormEvent) => {
    event.preventDefault();
    if (!selected) {
      setSelectError('اختر الطالب المراد ربطه.');
      return;
    }
    const saved = await form.submit((payload) => guardiansApi.linkStudent(guardianId, { student_id: selected.id, ...payload }));
    if (!saved) return;
    toast.show('success', 'رُبط الطالب بولي الأمر.');
    onSaved();
  };

  return (
    <Dialog
      open={open}
      title="اربط طالباً"
      description="ابحث عن الطالب بالاسم أو الرقم، ثم حدّد صلة القرابة وصلاحيات ولي الأمر."
      size="complex"
      busy={form.saving}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose} disabled={form.saving}>
            إلغاء
          </Button>
          <Button type="submit" form="link-student-form" loading={form.saving}>
            اربط الطالب
          </Button>
        </>
      }
    >
      <form id="link-student-form" className={styles.form} onSubmit={onSubmit} noValidate>
        {form.formError ? (
          <Alert tone="error" live="assertive">
            {form.formError}
          </Alert>
        ) : null}
        <FormField label="الطالب" required error={selectError}>
          {(control) => (
            <div className={styles.picker}>
              {selected ? (
                <div className={styles.selected}>
                  <span>
                    {selected.name_ar} — <bdi dir="ltr">{selected.student_number}</bdi>
                  </span>
                  <Button variant="ghost" onClick={() => setSelected(null)}>
                    تغيير
                  </Button>
                </div>
              ) : (
                <>
                  <SearchInput {...control} value={search} onValueChange={setSearch} placeholder="ابحث باسم الطالب أو رقمه" maxLength={100} />
                  {query ? (
                    <div className={styles.results} role="listbox" aria-label="نتائج البحث عن الطلاب">
                      {searchFailed ? (
                        <p className={styles.note}>تعذّر البحث. أعد المحاولة.</p>
                      ) : results === null ? (
                        <div className={styles.note}>
                          <Skeleton width="60%" />
                        </div>
                      ) : results.length === 0 ? (
                        <p className={styles.note}>لم نجد طالباً نشطاً مطابقاً.</p>
                      ) : (
                        results.map((student) => (
                          <button
                            key={student.id}
                            type="button"
                            role="option"
                            aria-selected={false}
                            className={cx(styles.result)}
                            onClick={() => {
                              setSelected(student);
                              setSelectError(null);
                            }}
                          >
                            <span>{student.name_ar}</span>
                            <bdi dir="ltr" className={styles.number}>
                              {student.student_number}
                            </bdi>
                            <Check size={16} strokeWidth={1.75} aria-hidden="true" className={styles.pick} />
                          </button>
                        ))
                      )}
                    </div>
                  ) : null}
                </>
              )}
            </div>
          )}
        </FormField>
        <FormFields fields={LINK_FIELDS} form={form} mode="create" />
      </form>
    </Dialog>
  );
}
