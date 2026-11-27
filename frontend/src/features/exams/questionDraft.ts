import type { QuestionInput } from '../../lib/api/learning';
import type { BankQuestion, ExamQuestion, QuestionKind } from '../../lib/api/types';

/** One question as it is being edited, in the exam editor or the bank. */
export interface DraftOption {
  body: string;
  correct: boolean;
}

export interface DraftQuestion {
  key: number;
  kind: QuestionKind;
  body: string;
  points: string;
  options: DraftOption[];
}

const POINTS = /^(?:0|[1-9]\d{0,3})(?:\.\d{1,2})?$/;
let nextKey = 1;

export const blankOptions = (): DraftOption[] => [
  { body: '', correct: true },
  { body: '', correct: false },
];

export function newQuestion(kind: QuestionKind = 'single'): DraftQuestion {
  return { key: nextKey++, kind, body: '', points: '1', options: kind === 'text' ? [] : blankOptions() };
}

export function fromExamQuestion(question: ExamQuestion): DraftQuestion {
  return { key: nextKey++, kind: question.kind, body: question.body, points: question.points, options: question.options.map((option) => ({ body: option.body, correct: option.is_correct })) };
}

export function fromBankQuestion(question: BankQuestion): DraftQuestion {
  return { key: nextKey++, kind: question.kind, body: question.body, points: question.points, options: question.options.map((option) => ({ body: option.body, correct: option.is_correct })) };
}

/** The question in the shape the API takes. */
export function toInput(question: DraftQuestion): QuestionInput {
  return {
    kind: question.kind,
    body: question.body.trim(),
    points: question.points,
    ...(question.kind === 'text' ? {} : { options: question.options.map((option) => ({ body: option.body.trim(), is_correct: option.correct })) }),
  };
}

/** Switching the kind keeps what still fits: a single choice keeps only the first correct option. */
export function withKind(question: DraftQuestion, kind: QuestionKind): DraftQuestion {
  if (kind === 'text') return { ...question, kind, options: [] };
  if (question.options.length < 2) return { ...question, kind, options: blankOptions() };
  const firstCorrect = Math.max(0, question.options.findIndex((option) => option.correct));
  return { ...question, kind, options: question.options.map((option, index) => ({ ...option, correct: kind === 'single' ? index === firstCorrect : option.correct })) };
}

/** Validates one question the way the server does; messages are keyed `<prefix>body`, `<prefix>points`, `<prefix>options`. */
export function problemsOf(question: DraftQuestion, prefix: string): Record<string, string> {
  const problems: Record<string, string> = {};
  if (!question.body.trim()) problems[`${prefix}body`] = 'اكتب نص السؤال.';
  if (!POINTS.test(question.points) || Number(question.points) <= 0) problems[`${prefix}points`] = 'أدخل درجة أكبر من صفر.';
  if (question.kind !== 'text') {
    const correct = question.options.filter((option) => option.correct).length;
    if (question.options.length < 2) problems[`${prefix}options`] = 'أضف خيارين على الأقل.';
    else if (question.options.some((option) => !option.body.trim())) problems[`${prefix}options`] = 'اكتب نص كل خيار أو احذفه.';
    else if (question.kind === 'single' && correct !== 1) problems[`${prefix}options`] = 'حدّد إجابة صحيحة واحدة.';
    else if (question.kind === 'multiple' && correct < 1) problems[`${prefix}options`] = 'حدّد إجابة صحيحة واحدة على الأقل.';
  }
  return problems;
}
