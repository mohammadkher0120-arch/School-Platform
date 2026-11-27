import { describe, expect, it } from 'vitest';
import { describeBalance, fromCents, isMoneyInput, isPositive, minMoney, sumMoney, toCents } from './money';

describe('money', () => {
  it('converts without floating point error', () => {
    expect(toCents('0.10')).toBe(10);
    expect(toCents('1150.5')).toBe(115050);
    expect(toCents('-50.00')).toBe(-5000);
    expect(fromCents(toCents('0.1') + toCents('0.2'))).toBe('0.30');
  });

  it('validates input amounts', () => {
    expect(isMoneyInput('250')).toBe(true);
    expect(isMoneyInput('250.75')).toBe(true);
    expect(isMoneyInput('250.755')).toBe(false);
    expect(isMoneyInput('-5')).toBe(false);
    expect(isMoneyInput('01')).toBe(false);
  });

  it('reads a negative balance as credit', () => {
    expect(describeBalance('-14.00')).toEqual({ label: 'رصيد دائن', amount: '14.00' });
    expect(describeBalance('150.00')).toEqual({ label: 'الرصيد المستحق', amount: '150.00' });
  });

  it('sums, compares and checks sign', () => {
    expect(sumMoney(['100', '20.50', 'x', ''])).toBe('120.50');
    expect(minMoney('50.00', '49.99')).toBe('49.99');
    expect(isPositive('0.00')).toBe(false);
    expect(isPositive('0.01')).toBe(true);
    expect(isPositive('abc')).toBe(false);
  });
});
