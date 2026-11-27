/** Calendar arithmetic on `YYYY-MM-DD` dates (no time zone involved: a date is a day on the institute's calendar). */

function toUtc(date: string): number {
  const [year, month, day] = date.split('-').map(Number) as [number, number, number];
  return Date.UTC(year, month - 1, day);
}

function fromUtc(value: number): string {
  return new Date(value).toISOString().slice(0, 10);
}

export function addDays(date: string, days: number): string {
  return fromUtc(toUtc(date) + days * 86400000);
}

/** The Saturday that starts the week of the date (weeks run Saturday to Friday). */
export function weekStart(date: string): string {
  const weekday = new Date(toUtc(date)).getUTCDay(); // Sunday = 0 … Saturday = 6
  return addDays(date, -((weekday + 1) % 7));
}
