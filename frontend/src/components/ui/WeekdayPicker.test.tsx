import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import type { Weekday } from '../../lib/api/types';
import { WeekdayPicker } from './WeekdayPicker';

function Harness({ onChange }: { onChange: (days: Weekday[]) => void }) {
  const [days, setDays] = useState<Weekday[]>(['tue']);
  return (
    <WeekdayPicker
      value={days}
      onChange={(next) => {
        setDays(next);
        onChange(next);
      }}
    />
  );
}

describe('WeekdayPicker', () => {
  it('toggles days and always returns them in week order', async () => {
    const onChange = vi.fn();
    render(<Harness onChange={onChange} />);
    expect(screen.getByRole('button', { name: 'الثلاثاء' })).toHaveAttribute('aria-pressed', 'true');

    await userEvent.click(screen.getByRole('button', { name: 'الأحد' }));
    expect(onChange).toHaveBeenLastCalledWith(['sun', 'tue']);

    await userEvent.click(screen.getByRole('button', { name: 'الثلاثاء' }));
    expect(onChange).toHaveBeenLastCalledWith(['sun']);
  });
});
