/*
 * Locale helpers (constitution §1): Western digits, dates YYYY-MM-DD, times HH:mm (24 h), money "1,150.50 JOD".
 * The school time zone is applied when the school profile is readable; otherwise the browser's zone is used.
 */

const ZONE_KEY = 'nasaq.school-time-zone';

function validZone(timeZone: string | null | undefined): string | undefined {
  if (!timeZone) return undefined;
  try {
    new Intl.DateTimeFormat('en-CA', { timeZone });
    return timeZone;
  } catch {
    return undefined;
  }
}

function rememberedZone(): string | undefined {
  try {
    return validZone(localStorage.getItem(ZONE_KEY));
  } catch {
    return undefined;
  }
}

// The last known school zone is reused at start-up so times do not render in the browser zone first.
let schoolTimeZone: string | undefined = typeof localStorage === 'undefined' ? undefined : rememberedZone();

export function setSchoolTimeZone(timeZone: string | null | undefined): void {
  const zone = validZone(timeZone);
  if (!zone) return;
  schoolTimeZone = zone;
  try {
    localStorage.setItem(ZONE_KEY, zone);
  } catch {
    /* storage blocked */
  }
}

/**
 * Parses both instant forms the API returns: ISO-8601 (`2026-12-20T10:00:00+00:00`) and raw PostgreSQL strings
 * (`2026-11-24 14:31:30.184127+04`, `+05:30`). Returns null when the text is not an instant.
 */
export function parseInstant(value: string | null | undefined): Date | null {
  if (!value) return null;
  const match = /^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}(?::\d{2})?)(\.\d+)?(Z|[+-]\d{2}(?::?\d{2})?)?$/.exec(value.trim());
  if (!match) return null;
  const [, date = '', time = '', fraction = '', zoneRaw = 'Z'] = match;
  let zone = zoneRaw;
  if (/^[+-]\d{2}$/.test(zone)) zone = `${zone}:00`;
  else if (/^[+-]\d{4}$/.test(zone)) zone = `${zone.slice(0, 3)}:${zone.slice(3)}`;
  const millis = fraction ? fraction.slice(0, 4).padEnd(4, '0') : '';
  const parsed = new Date(`${date}T${time.length === 5 ? `${time}:00` : time}${millis}${zone}`);
  return Number.isNaN(parsed.getTime()) ? null : parsed;
}

function parts(date: Date): Record<string, string> {
  const formatter = new Intl.DateTimeFormat('en-CA', {
    timeZone: schoolTimeZone,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
  });
  const result: Record<string, string> = {};
  for (const part of formatter.formatToParts(date)) result[part.type] = part.value;
  return result;
}

/** `YYYY-MM-DD`. Plain calendar dates are returned unchanged. */
export function formatDate(value: string | null | undefined): string {
  if (!value) return '';
  if (/^\d{4}-\d{2}-\d{2}$/.test(value)) return value;
  const date = parseInstant(value);
  if (!date) return '';
  const p = parts(date);
  return `${p.year}-${p.month}-${p.day}`;
}

/** `HH:mm`, 24 h. */
export function formatTime(value: string | null | undefined): string {
  const date = parseInstant(value);
  if (!date) return '';
  const p = parts(date);
  return `${p.hour}:${p.minute}`;
}

/** Today's calendar date in the school zone. */
export function todayIso(now: Date = new Date()): string {
  const p = parts(now);
  return `${p.year}-${p.month}-${p.day}`;
}

/** The minute of the day (0–1439) on the school clock. */
export function minuteOfDay(now: Date = new Date()): number {
  const p = parts(now);
  return Number(p.hour) * 60 + Number(p.minute);
}

/** `HH:mm` or `HH:mm:ss` → minute of the day. */
export function clockMinutes(time: string): number {
  const [hours = '0', minutes = '0'] = time.split(':');
  return Number(hours) * 60 + Number(minutes);
}

/** «السبت، 28 تشرين الثاني 2026» for a calendar date (Levantine month names, Western digits). */
export function formatLongDate(isoDate: string): string {
  const [year, month, day] = isoDate.split('-').map(Number);
  if (!year || !month || !day) return isoDate;
  return new Intl.DateTimeFormat('ar-JO-u-nu-latn', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(
    new Date(Date.UTC(year, month - 1, day)),
  );
}

/** «صباح الخير» before noon on the school clock, «مساء الخير» after. */
export function greetingFor(now: Date = new Date()): string {
  return minuteOfDay(now) < 12 * 60 ? 'صباح الخير' : 'مساء الخير';
}

/**
 * Formats a 2-decimal money string without converting it to a float: "1150.5" → "1,150.50 JOD".
 * Returns the original text when it is not a decimal string.
 */
export function formatMoney(amount: string | null | undefined, currency: string | null | undefined): string {
  if (amount === null || amount === undefined || amount === '') return '';
  const match = /^(-?)(\d+)(?:\.(\d{1,2}))?$/.exec(amount.trim());
  if (!match) return amount;
  const [, sign, whole = '0', fraction = ''] = match;
  const grouped = whole.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  const text = `${sign}${grouped}.${fraction.padEnd(2, '0')}`;
  return currency ? `${text} ${currency}` : text;
}

/** Integer with thousands separators and Western digits. */
export function formatCount(value: number): string {
  return new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }).format(value);
}

/** "95.00" → "95.0%" (one decimal, as the reference shows 96.0%). */
export function formatPercent(value: string | null | undefined): string {
  if (value === null || value === undefined || value === '') return '';
  const number = Number(value);
  if (!Number.isFinite(number)) return '';
  return `${number.toFixed(1)}%`;
}

/** First letter of a display name, for the CSS avatar. */
export function initialOf(name: string | null | undefined): string {
  const trimmed = (name ?? '').trim();
  return trimmed ? Array.from(trimmed)[0]! : '';
}

/** Isolates a left-to-right value (date, number, code) inside an Arabic sentence in plain-text contexts (hints, titles). */
export function ltr(value: string | number): string {
  return `⁦${value}⁩`;
}

/** How far the school zone's wall clock is ahead of UTC at an instant, in milliseconds. */
function zoneOffset(instant: number): number {
  const p = parts(new Date(instant));
  const wall = Date.UTC(Number(p.year), Number(p.month) - 1, Number(p.day), Number(p.hour), Number(p.minute));
  return wall - Math.floor(instant / 60000) * 60000;
}

/**
 * `2026-12-01T18:00` from a `datetime-local` input, read as a wall-clock time in the school zone → ISO 8601 in UTC, as
 * the API requires. Null when empty or invalid.
 */
export function localInputToIso(value: string): string | null {
  const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(value);
  if (!match) return null;
  const [, year, month, day, hour, minute] = match.map(Number) as [number, number, number, number, number, number];
  const wall = Date.UTC(year, month - 1, day, hour, minute);
  if (Number.isNaN(wall)) return null;
  // The offset at the guessed instant, then once more at the result for a wall time near a daylight-saving change.
  let instant = wall - zoneOffset(wall);
  instant = wall - zoneOffset(instant);
  return new Date(instant).toISOString();
}

/** An API timestamp → the `YYYY-MM-DDTHH:mm` value of a `datetime-local` input, in the school zone. */
export function isoToLocalInput(value: string | null | undefined): string {
  const date = parseInstant(value);
  if (!date) return '';
  const p = parts(date);
  return `${p.year}-${p.month}-${p.day}T${p.hour}:${p.minute}`;
}

/** `YYYY-MM-DD HH:mm` for an instant. */
export function formatDateTime(value: string | null | undefined): string {
  const date = formatDate(value);
  const time = formatTime(value);
  return date && time ? `${date} ${time}` : date;
}

/** File size in Arabic-friendly units with Western digits: «2.4 MB». */
export function formatFileSize(bytes: number | null | undefined): string {
  if (bytes === null || bytes === undefined) return '';
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}
