import { CircleCheck, CircleDot, CircleX } from 'lucide-react';
import type { AttemptQuestion } from '../../lib/api/types';
import { QUESTION_KIND } from '../../lib/labels';
import { StatusChip } from '../../components/ui/Display';
import page from '../../components/layout/Page.module.css';
import { cx } from '../../lib/cx';
import styles from './Exams.module.css';
import { pointsOf, formatPoints } from '../../lib/arabicCount';

/**
 * One question with the student's answer. Choices show the student's pick in words (never by colour alone) and, when
 * known, which options were correct.
 */
export function AnswerReview({ question, index, viewer = 'teacher' }: { question: AttemptQuestion; index: number; viewer?: 'teacher' | 'student' }) {
  const chosenLabel = viewer === 'student' ? 'اختيارك' : 'اختيار الطالب';
  const chosen = new Set(question.answer.option_ids);
  const known = question.options.some((option) => option.is_correct !== null);

  return (
    <div className={page.stack}>
      <div className={page.sectionHeader}>
        <h3 className={styles.questionHead}>
          <span className={styles.questionNumber} aria-hidden="true">
            <bdi dir="ltr">{index + 1}</bdi>
          </span>
          <span className="visually-hidden">السؤال {index + 1}</span>
          <span className={styles.questionMeta}>
            {QUESTION_KIND[question.kind]}، {pointsOf(question.points)}
          </span>
        </h3>
        {question.answer.is_correct === true ? <StatusChip tone="success" label="إجابة صحيحة" /> : question.answer.is_correct === false ? <StatusChip tone="error" label="إجابة خاطئة" /> : null}
      </div>
      <p className={cx(page.preserved, styles.questionBody)}>{question.body}</p>
      {question.kind === 'text' ? (
        question.answer.text ? <p className={cx(page.preserved, styles.questionCard)}>{question.answer.text}</p> : <p className={page.muted}>{viewer === 'student' ? 'لم تكتب إجابة.' : 'لم يكتب الطالب إجابة.'}</p>
      ) : (
        <ul className={styles.options} aria-label={`خيارات السؤال ${index + 1}`}>
          {question.options.map((option) => (
            <li key={option.id} className={cx(styles.choice, styles.choiceStatic, chosen.has(option.id) && styles.choiceChosen, known && option.is_correct && styles.choiceCorrect, known && chosen.has(option.id) && !option.is_correct && styles.choiceWrong)}>
              {chosen.has(option.id) ? <CircleDot size={18} strokeWidth={1.75} aria-hidden="true" /> : <span aria-hidden="true" className={styles.choiceSpacer} />}
              <span className={styles.choiceText}>{option.body}</span>
              {chosen.has(option.id) ? <span className={styles.verdict}>{chosenLabel}</span> : null}
              {known && option.is_correct ? (
                <span className={styles.verdict}>
                  <CircleCheck size={16} strokeWidth={1.75} aria-hidden="true" /> الإجابة الصحيحة
                </span>
              ) : known && chosen.has(option.id) ? (
                <span className={styles.verdict}>
                  <CircleX size={16} strokeWidth={1.75} aria-hidden="true" /> غير صحيحة
                </span>
              ) : null}
            </li>
          ))}
        </ul>
      )}
      {question.answer.points !== null ? (
        <p>
          الدرجة: <bdi dir="ltr">{`${formatPoints(question.answer.points)} / ${formatPoints(question.points)}`}</bdi>
        </p>
      ) : null}
      {question.answer.feedback ? <p className={page.muted}>ملاحظة المدرّس: {question.answer.feedback}</p> : null}
    </div>
  );
}
