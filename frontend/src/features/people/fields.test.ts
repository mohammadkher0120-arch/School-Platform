import { ApiError } from '../../lib/api/client';
import { sendWithAccount } from './fields';

describe('sendWithAccount', () => {
  it('nests the login fields under account and leaves a profile without login untouched', async () => {
    const send = vi.fn().mockResolvedValue('ok');
    await sendWithAccount({ full_name: 'X', account_email: 'x@example.test', account_password: 'a-long-password' }, send);
    expect(send).toHaveBeenLastCalledWith({ full_name: 'X', account: { email: 'x@example.test', password: 'a-long-password' } });

    await sendWithAccount({ full_name: 'Y' }, send);
    expect(send).toHaveBeenLastCalledWith({ full_name: 'Y' });
  });

  it('maps account validation errors back onto the flat form fields', async () => {
    const send = vi.fn().mockRejectedValue(new ApiError(422, 'x', { 'account.password': ['The account.password field must be at least 12 characters.'] }));
    await expect(sendWithAccount({ account_email: 'x@example.test', account_password: 'short' }, send)).rejects.toMatchObject({
      fieldErrors: { account_password: ['The account.password field must be at least 12 characters.'] },
    });
  });
});
