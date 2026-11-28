import { formatCount } from './format';

/**
 * A counted noun in its Arabic forms: «سؤال واحد», «سؤالان», «3 أسئلة», «11 سؤالاً», «100 سؤال».
 */
export interface CountedNoun {
  /** Exactly one, e.g. «سؤال واحد». */
  one: string;
  /** Exactly two, e.g. «سؤالان». */
  two: string;
  /** Plural after 3–10, e.g. «أسئلة». */
  few: string;
  /** Accusative singular after 11–99, e.g. «سؤالاً». */
  many: string;
  /** Singular after 0, 100, 1000…, e.g. «سؤال». */
  single: string;
  /** Exactly two after a preposition (genitive), e.g. «في سؤالين». */
  twoGenitive?: string;
}

export const NOUNS = {
  question: { one: 'سؤال واحد', two: 'سؤالان', few: 'أسئلة', many: 'سؤالاً', single: 'سؤال', twoGenitive: 'سؤالين' },
  attempt: { one: 'محاولة واحدة', two: 'محاولتان', few: 'محاولات', many: 'محاولة', single: 'محاولة' },
  minute: { one: 'دقيقة واحدة', two: 'دقيقتان', few: 'دقائق', many: 'دقيقة', single: 'دقيقة', twoGenitive: 'دقيقتين' },
  mark: { one: 'درجة واحدة', two: 'درجتان', few: 'درجات', many: 'درجة', single: 'درجة' },
  student: { one: 'طالب واحد', two: 'طالبان', few: 'طلاب', many: 'طالباً', single: 'طالب' },
  file: { one: 'ملف واحد', two: 'ملفان', few: 'ملفات', many: 'ملفاً', single: 'ملف' },
  permission: { one: 'صلاحية واحدة', two: 'صلاحيتان', few: 'صلاحيات', many: 'صلاحية', single: 'صلاحية' },
  submission: { one: 'حل واحد', two: 'حلّان', few: 'حلول', many: 'حلاً', single: 'حل' },
  hour: { one: 'ساعة واحدة', two: 'ساعتان', few: 'ساعات', many: 'ساعة', single: 'ساعة', twoGenitive: 'ساعتين' },
  day: { one: 'يوم واحد', two: 'يومان', few: 'أيام', many: 'يوماً', single: 'يوم', twoGenitive: 'يومين' },
  session: { one: 'جلسة واحدة', two: 'جلستان', few: 'جلسات', many: 'جلسة', single: 'جلسة' },
  exam: { one: 'امتحان واحد', two: 'امتحانان', few: 'امتحانات', many: 'امتحاناً', single: 'امتحان' },
  homework: { one: 'وظيفة واحدة', two: 'وظيفتان', few: 'وظائف', many: 'وظيفة', single: 'وظيفة' },
  invoice: { one: 'فاتورة واحدة', two: 'فاتورتان', few: 'فواتير', many: 'فاتورة', single: 'فاتورة' },
  group: { one: 'مجموعة واحدة', two: 'مجموعتان', few: 'مجموعات', many: 'مجموعة', single: 'مجموعة' },
} satisfies Record<string, CountedNoun>;

/** After a preposition: as countOf, but the dual in the genitive («في سؤالين», «خلال ساعتين»). */
export function countOfAfterPreposition(count: number, noun: CountedNoun): string {
  return count === 2 && noun.twoGenitive ? noun.twoGenitive : countOf(count, noun);
}

/** «3 أسئلة», «سؤال واحد», «11 سؤالاً» — the number in Western digits with the agreeing form of the noun. */
export function countOf(count: number, noun: CountedNoun): string {
  if (count === 1) return noun.one;
  if (count === 2) return noun.two;
  const lastTwo = count % 100;
  if (lastTwo >= 3 && lastTwo <= 10) return `${formatCount(count)} ${noun.few}`;
  if (lastTwo >= 11) return `${formatCount(count)} ${noun.many}`;
  return `${formatCount(count)} ${noun.single}`;
}

/** Points without needless decimals: «3.00» → «3», «2.50» → «2.5». */
export function formatPoints(points: string | number | null | undefined): string {
  if (points === null || points === undefined || points === '') return '';
  const value = Number(points);
  if (!Number.isFinite(value)) return String(points);
  return String(Math.round(value * 100) / 100);
}

/** «3 درجات», «درجتان», «2.5 درجة» — a question's or exam's points as words. */
export function pointsOf(points: string | number | null | undefined): string {
  const text = formatPoints(points);
  const value = Number(text);
  return Number.isInteger(value) ? countOf(value, NOUNS.mark) : `${text} درجة`;
}

/** «9.5 / 10», or «9.5» without a maximum: a score as people read it. */
export function formatScore(score: string | number | null | undefined, max?: string | number | null): string {
  if (score === null || score === undefined || score === '') return '—';
  return max === null || max === undefined || max === '' ? formatPoints(score) : `${formatPoints(score)} / ${formatPoints(max)}`;
}

/**
 * How long until a deadline, in words: «ينتهي خلال ساعتين», «ينتهي بعد 3 أيام», «انتهى الموعد». `urgent` is true in
 * the last 24 hours (and after the deadline).
 */
export function timeLeft(deadline: Date, now: Date = new Date()): { text: string; urgent: boolean } {
  // After a preposition the dual is genitive: «خلال ساعتين», «بعد يومين».
  const after = (count: number, noun: CountedNoun) => countOfAfterPreposition(count, noun);
  const minutes = Math.floor((deadline.getTime() - now.getTime()) / 60_000);
  if (minutes <= 0) return { text: 'انتهى الموعد', urgent: true };
  if (minutes < 60) return { text: `ينتهي خلال ${after(minutes, NOUNS.minute)}`, urgent: true };
  const hours = Math.floor(minutes / 60);
  if (hours < 24) return { text: `ينتهي خلال ${after(hours, NOUNS.hour)}`, urgent: true };
  return { text: `ينتهي بعد ${after(Math.floor(hours / 24), NOUNS.day)}`, urgent: false };
}
