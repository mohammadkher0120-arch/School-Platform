import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { FilesInput } from './FilesInput';

function Harness({ onReject, maxFiles = 3 }: { onReject: (message: string) => void; maxFiles?: number }) {
  const [files, setFiles] = useState<File[]>([]);
  return <FilesInput id="files" value={files} onChange={setFiles} extensions={['pdf', 'jpg']} maxKb={1} maxFiles={maxFiles} onReject={onReject} />;
}

const file = (name: string, bytes = 10) => new File(['x'.repeat(bytes)], name);

describe('FilesInput', () => {
  it('adds several files, removes one, and stops at the limit', async () => {
    const onReject = vi.fn();
    const { container } = render(<Harness onReject={onReject} maxFiles={2} />);
    const input = container.querySelector('input[type=file]') as HTMLInputElement;

    await userEvent.upload(input, [file('a.pdf'), file('b.jpg')]);
    expect(screen.getByText('a.pdf')).toBeInTheDocument();
    expect(screen.getByText('b.jpg')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /أضف ملفات/ })).not.toBeInTheDocument();

    await userEvent.click(screen.getByRole('button', { name: 'إزالة الملف a.pdf' }));
    expect(screen.queryByText('a.pdf')).not.toBeInTheDocument();
    expect(screen.getByRole('button', { name: /أضف ملفات أخرى/ })).toBeInTheDocument();
    expect(onReject).not.toHaveBeenCalled();
  });

  it('rejects a wrong type, an oversized file and too many files before anything is added', async () => {
    const onReject = vi.fn();
    const { container } = render(<Harness onReject={onReject} maxFiles={1} />);
    const input = container.querySelector('input[type=file]') as HTMLInputElement;

    await userEvent.upload(input, [file('big.pdf', 2048)], { applyAccept: false });
    expect(onReject).toHaveBeenLastCalledWith(expect.stringContaining('big.pdf'));
    await userEvent.upload(input, [file('a.pdf'), file('b.pdf')], { applyAccept: false });
    expect(onReject).toHaveBeenLastCalledWith(expect.stringContaining('ملف'));
    await userEvent.upload(input, [file('run.exe')], { applyAccept: false });
    expect(onReject).toHaveBeenLastCalledWith(expect.stringContaining('run.exe'));
    expect(screen.queryByText('a.pdf')).not.toBeInTheDocument();
  });
});
