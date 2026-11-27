import { formatCount, formatDate, formatDateTime, formatMoney, formatPercent, formatTime, isoToLocalInput, localInputToIso, parseInstant, setSchoolTimeZone } from './format';

describe('formatMoney', () => {
  it('groups thousands and keeps two decimals without float conversion', () => {
    expect(formatMoney('1150.5', 'JOD')).toBe('1,150.50 JOD');
    expect(formatMoney('1150.50', 'JOD')).toBe('1,150.50 JOD');
    expect(formatMoney('0.00', 'JOD')).toBe('0.00 JOD');
    expect(formatMoney('-850.5', 'JOD')).toBe('-850.50 JOD');
    expect(formatMoney('123456789012.99', null)).toBe('123,456,789,012.99');
  });

  it('returns non-decimal text unchanged and empty for missing values', () => {
    expect(formatMoney('n/a', 'JOD')).toBe('n/a');
    expect(formatMoney(null, 'JOD')).toBe('');
  });
});

describe('instants', () => {
  beforeAll(() => setSchoolTimeZone('UTC'));

  it('parses raw PostgreSQL timestamps with short offsets', () => {
    const date = parseInstant('2026-11-24 14:31:30.184127+04');
    expect(date?.toISOString()).toBe('2026-11-24T10:31:30.184Z');
  });

  it('parses ISO-8601 instants and minute offsets', () => {
    expect(parseInstant('2026-12-20T10:00:00+00:00')?.toISOString()).toBe('2026-12-20T10:00:00.000Z');
    expect(parseInstant('2026-12-20 10:00:00+05:30')?.toISOString()).toBe('2026-12-20T04:30:00.000Z');
  });

  it('formats dates as YYYY-MM-DD and times as 24h HH:mm', () => {
    expect(formatDate('2026-09-08 21:15:00+00')).toBe('2026-09-08');
    expect(formatTime('2026-09-08 21:15:00+00')).toBe('21:15');
    expect(formatDate('2026-09-08')).toBe('2026-09-08');
  });

  it('rejects text that is not an instant', () => {
    expect(parseInstant('yesterday')).toBeNull();
    expect(formatDate('yesterday')).toBe('');
  });
});

describe('numbers', () => {
  it('uses Western digits', () => {
    expect(formatCount(1234)).toBe('1,234');
    expect(formatPercent('96.02')).toBe('96.0%');
    expect(formatPercent(null)).toBe('');
  });
});

describe('times in the institute zone', () => {
  afterAll(() => setSchoolTimeZone('UTC'));

  it('shows and enters times on the institute clock, whatever the device zone', () => {
    setSchoolTimeZone('Asia/Dubai');
    expect(formatDateTime('2026-11-27T20:34:00+00:00')).toBe('2026-11-28 00:34');
    expect(isoToLocalInput('2026-11-27T20:34:00+00:00')).toBe('2026-11-28T00:34');
    expect(localInputToIso('2026-11-28T00:34')).toBe('2026-11-27T20:34:00.000Z');

    setSchoolTimeZone('Asia/Amman');
    expect(isoToLocalInput('2026-11-27T20:34:00Z')).toBe('2026-11-27T23:34');
    expect(localInputToIso(isoToLocalInput('2026-11-27T20:34:00Z'))).toBe('2026-11-27T20:34:00.000Z');
  });

  it('handles a zone with daylight saving on both sides of the change', () => {
    setSchoolTimeZone('Europe/Berlin');
    expect(localInputToIso('2026-01-15T10:00')).toBe('2026-01-15T09:00:00.000Z');
    expect(localInputToIso('2026-07-15T10:00')).toBe('2026-07-15T08:00:00.000Z');
    expect(localInputToIso('')).toBeNull();
    expect(localInputToIso('not a date')).toBeNull();
  });
});
