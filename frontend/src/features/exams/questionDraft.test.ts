import { fromBankQuestion, newQuestion, problemsOf, toInput, withKind } from './questionDraft';

describe('question drafts', () => {
  it('validates like the server', () => {
    const blank = newQuestion('single');
    expect(Object.keys(problemsOf(blank, 'q.')).sort()).toEqual(['q.body', 'q.options']);
    const ready = { ...blank, body: '2 + 2 =', options: [{ body: '4', correct: true }, { body: '5', correct: false }] };
    expect(problemsOf(ready, '')).toEqual({});
    expect(problemsOf({ ...ready, options: [{ body: '4', correct: true }, { body: '5', correct: true }] }, '')).toEqual({ options: 'حدّد إجابة صحيحة واحدة.' });
    expect(problemsOf({ ...ready, kind: 'multiple', options: [{ body: '4', correct: false }, { body: '5', correct: false }] }, '')).toEqual({ options: 'حدّد إجابة صحيحة واحدة على الأقل.' });
    expect(problemsOf({ ...ready, points: '0' }, '')).toEqual({ points: 'أدخل درجة أكبر من صفر.' });
  });

  it('keeps what fits when the kind changes, and converts for the API', () => {
    const multiple = { ...newQuestion('multiple'), body: 'Q', options: [{ body: 'a', correct: false }, { body: 'b', correct: true }, { body: 'c', correct: true }] };
    expect(withKind(multiple, 'single').options.map((option) => option.correct)).toEqual([false, true, false]);
    expect(withKind(multiple, 'text').options).toEqual([]);
    expect(toInput(withKind(multiple, 'text'))).toEqual({ kind: 'text', body: 'Q', points: '1' });
    const fromBank = fromBankQuestion({ id: 1, course: { id: 1, code: 'C', name: 'C' }, kind: 'single', body: 'x', points: '2.00', options: [{ body: 'y', is_correct: true }], created_by: { id: 1, name: 'n' }, can_edit: true, created_at: null });
    expect(toInput(fromBank)).toEqual({ kind: 'single', body: 'x', points: '2.00', options: [{ body: 'y', is_correct: true }] });
  });
});
