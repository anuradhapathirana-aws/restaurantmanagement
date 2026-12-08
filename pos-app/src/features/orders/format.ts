/*
 * The prototype's number helpers (money, money2, num2, fmt0) over lib/money.ts, with the
 * locale.* and money.* settings: LKR 1,650 on tiles, LKR 12,084.38 for totals.
 */
import { useMemo } from 'react'
import { formatMoney, formatNumber, formatWhole, type MoneyFormat } from '@/lib/money'
import { useTerminal } from '@/stores/terminal'

export interface Formatters {
  /** LKR 1,650 */
  money: (v: string) => string
  /** LKR 12,084.38 */
  money2: (v: string) => string
  /** 12,084.38 */
  num2: (v: string) => string
  /** 1,650 */
  fmt0: (v: string) => string
}

const FALLBACK: MoneyFormat = {
  symbol: 'LKR',
  symbolPosition: 'before',
  thousandSeparator: ',',
  decimalSeparator: '.',
  decimals: 2,
  roundingMode: 'half_up',
}

export function formatters(f: MoneyFormat): Formatters {
  return {
    money: (v) => formatWhole(v, f),
    money2: (v) => formatMoney(v, f),
    num2: (v) => formatNumber(v, f),
    fmt0: (v) => formatNumber(v, f, 0),
  }
}

export function useFormatters(): Formatters {
  const settings = useTerminal((s) => s.settings)
  return useMemo(() => formatters(settings?.moneyFormat() ?? FALLBACK), [settings])
}

/** "10.00" → "10", "12.50" → "12.5": rates in labels such as "VAT 18%". */
export const rateLabel = (rate: string): string => rate.replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '')
