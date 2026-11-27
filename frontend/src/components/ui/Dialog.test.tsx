import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { Dialog } from './Dialog';

function Nested() {
  const [outer, setOuter] = useState(true);
  const [inner, setInner] = useState(true);
  return (
    <Dialog open={outer} title="الحلول" onClose={() => setOuter(false)}>
      <p>قائمة الحلول</p>
      <Dialog open={inner} title="تصحيح" onClose={() => setInner(false)}>
        <input aria-label="الدرجة" />
      </Dialog>
    </Dialog>
  );
}

describe('Dialog', () => {
  it('closes only the innermost dialog on Escape', async () => {
    render(<Nested />);
    expect(screen.getByRole('dialog', { name: 'تصحيح' })).toBeInTheDocument();

    await userEvent.keyboard('{Escape}');
    expect(screen.queryByRole('dialog', { name: 'تصحيح' })).not.toBeInTheDocument();
    expect(screen.getByRole('dialog', { name: 'الحلول' })).toBeInTheDocument();

    await userEvent.keyboard('{Escape}');
    expect(screen.queryByRole('dialog', { name: 'الحلول' })).not.toBeInTheDocument();
  });
});
