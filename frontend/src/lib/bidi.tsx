import { Fragment, type ReactNode } from 'react';

/*
 * Server texts mix Arabic with dates, codes and amounts («موعد التسليم 2026-12-01», «INV-2026-000016 — 10.00 JOD»).
 * Unisolated, the bidi algorithm reorders those runs in a right-to-left line (2026-12-01 reads as 01-12-2026), so each
 * such token is wrapped in an LTR-isolated <bdi>.
 */
const LTR_TOKEN = /([A-Z]{2,5}-\d{4}-\d+|\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2})?|\d+(?:[.,]\d+)*(?: [A-Z]{3}\b)?)/g;

export function isolateLtr(text: string | null | undefined): ReactNode {
  if (!text) return text ?? null;
  const parts = text.split(LTR_TOKEN);
  if (parts.length === 1) return text;
  return parts.map((part, index) =>
    index % 2 === 1 ? (
      <bdi key={index} dir="ltr">
        {part}
      </bdi>
    ) : (
      <Fragment key={index}>{part}</Fragment>
    ),
  );
}
