import { countOf, formatPoints, NOUNS, pointsOf, timeLeft } from './arabicCount';

describe('countOf', () => {
  it('agrees the noun with the number', () => {
    expect(countOf(0, NOUNS.question)).toBe('0 سؤال');
    expect(countOf(1, NOUNS.question)).toBe('سؤال واحد');
    expect(countOf(2, NOUNS.question)).toBe('سؤالان');
    expect(countOf(3, NOUNS.question)).toBe('3 أسئلة');
    expect(countOf(10, NOUNS.student)).toBe('10 طلاب');
    expect(countOf(11, NOUNS.student)).toBe('11 طالباً');
    expect(countOf(30, NOUNS.minute)).toBe('30 دقيقة');
    expect(countOf(103, NOUNS.file)).toBe('103 ملفات');
    expect(countOf(1000, NOUNS.permission)).toBe('1,000 صلاحية');
  });
});

describe('points', () => {
  it('drops needless decimals and words the points', () => {
    expect(formatPoints('3.00')).toBe('3');
    expect(formatPoints('2.50')).toBe('2.5');
    expect(pointsOf('3.00')).toBe('3 درجات');
    expect(pointsOf('1.00')).toBe('درجة واحدة');
    expect(pointsOf('2')).toBe('درجتان');
    expect(pointsOf('2.50')).toBe('2.5 درجة');
    expect(pointsOf('20.00')).toBe('20 درجة');
  });
});

describe('timeLeft', () => {
  const now = new Date('2026-11-28T10:00:00Z');
  it('counts days when more than a day is left', () => {
    expect(timeLeft(new Date('2026-12-01T10:00:00Z'), now)).toEqual({ text: 'ينتهي بعد 3 أيام', urgent: false });
  });
  it('turns urgent in the last day, in hours then minutes', () => {
    expect(timeLeft(new Date('2026-11-28T12:30:00Z'), now)).toEqual({ text: 'ينتهي خلال ساعتين', urgent: true });
    expect(timeLeft(new Date('2026-11-28T10:20:00Z'), now)).toEqual({ text: 'ينتهي خلال 20 دقيقة', urgent: true });
  });
  it('says when the deadline has passed', () => {
    expect(timeLeft(new Date('2026-11-28T09:00:00Z'), now)).toEqual({ text: 'انتهى الموعد', urgent: true });
  });
});
