import { countOf, formatPoints, NOUNS, pointsOf } from './arabicCount';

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
