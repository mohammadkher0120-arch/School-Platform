import { addDays, weekStart } from './weeks';

describe('weeks', () => {
  it('starts every week on Saturday', () => {
    expect(weekStart('2026-12-05')).toBe('2026-12-05'); // Saturday
    expect(weekStart('2026-12-06')).toBe('2026-12-05'); // Sunday
    expect(weekStart('2026-12-11')).toBe('2026-12-05'); // Friday
    expect(weekStart('2026-12-12')).toBe('2026-12-12');
  });

  it('crosses months and years', () => {
    expect(addDays('2026-12-28', 7)).toBe('2027-01-04');
    expect(addDays('2026-03-01', -1)).toBe('2026-02-28');
  });
});
