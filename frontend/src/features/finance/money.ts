/*
 * Money arithmetic on the API's two-decimal strings, in integer cents (never floats). Amounts stay below 10^12, so
 * cents stay well inside the safe integer range.
 */

const AMOUNT = /^(-?)(\d+)(?:\.(\d{1,2}))?$/;
/** What a money field accepts: up to 12 digits and 2 decimals, no sign. */
const INPUT = /^(?:0|[1-9]\d{0,11})(?:\.\d{1,2})?$/;

export function isMoneyInput(value: string): boolean {
  return INPUT.test(value.trim());
}

/** Cents of a money string; NaN when it is not one. */
export function toCents(value: string | null | undefined): number {
  const match = AMOUNT.exec((value ?? '').trim());
  if (!match) return Number.NaN;
  const [, sign, whole = '0', fraction = ''] = match;
  const cents = Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
  return sign ? -cents : cents;
}

export function fromCents(cents: number): string {
  const sign = cents < 0 ? '-' : '';
  const absolute = Math.abs(Math.round(cents));
  return `${sign}${Math.floor(absolute / 100)}.${String(absolute % 100).padStart(2, '0')}`;
}

/** Sum of the valid amounts; invalid entries count as zero. */
export function sumMoney(values: readonly string[]): string {
  return fromCents(values.reduce((total, value) => total + (isMoneyInput(value) ? toCents(value) : 0), 0));
}

export function isPositive(value: string | null | undefined): boolean {
  const cents = toCents(value);
  return Number.isFinite(cents) && cents > 0;
}

/**
 * How a student balance reads: a positive one is owed («الرصيد المستحق»), a negative one is credit held by the institute,
 * shown without the minus sign.
 */
export function describeBalance(balance: string): { label: string; amount: string } {
  const cents = toCents(balance);
  if (Number.isFinite(cents) && cents < 0) return { label: 'رصيد دائن', amount: fromCents(-cents) };
  return { label: 'الرصيد المستحق', amount: balance };
}

/** The smaller of two money strings. */
export function minMoney(a: string, b: string): string {
  return toCents(a) <= toCents(b) ? a : b;
}
