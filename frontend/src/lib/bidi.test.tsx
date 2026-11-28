import { render } from '@testing-library/react';
import { isolateLtr } from './bidi';

describe('isolateLtr', () => {
  it('wraps dates, codes and amounts in LTR bdi elements and leaves the Arabic as it is', () => {
    const { container } = render(<p>{isolateLtr('واجب الأزمنة — موعد التسليم 2026-12-01، الفاتورة INV-2026-000016 — 10.00 JOD')}</p>);
    expect([...container.querySelectorAll('bdi[dir="ltr"]')].map((node) => node.textContent)).toEqual(['2026-12-01', 'INV-2026-000016', '10.00 JOD']);
    expect(container.textContent).toBe('واجب الأزمنة — موعد التسليم 2026-12-01، الفاتورة INV-2026-000016 — 10.00 JOD');
  });

  it('returns plain text untouched', () => {
    expect(isolateLtr('إعلان جديد')).toBe('إعلان جديد');
    expect(isolateLtr(null)).toBeNull();
  });
});
