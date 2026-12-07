/*
 * GET /api/terminal/config: everything the terminal caches before it shows a screen
 * (backend TerminalConfigResource). It is kept in the terminal database (lib/db.ts)
 * and in memory (stores/terminal.ts), and read synchronously: never fetched per tap.
 * Settings are flat dotted keys from configuration-plan §4, e.g. 'money.decimals'.
 */
import type { MoneyFormat, RoundingMode } from './money'

export type OrderTypeCode =
  'dine_in' | 'buffet' | 'takeaway' | 'pickup' | 'delivery' | 'pickme' | 'uber_eats' | 'room_service'

export type ModuleName = 'tables' | 'rooms' | 'aggregators' | 'kds' | 'inventory' | 'loyalty' | 'sync'

export type SettingValue = string | number | boolean | null | SettingValue[] | { [key: string]: SettingValue }

export interface TerminalConfig {
  terminal: {
    id: string
    code: string
    name: string
    kind: string
    bill_prefix: string
    ticket_prefix: string
    has_cash_drawer: boolean
  }
  outlet: {
    id: string
    code: string
    name: string
    order_types: Array<{ type: OrderTypeCode; label: string; service_charge_rate: string }>
  }
  installation: {
    edition: 'hotel' | 'restaurant' | 'lite'
    install_type: 'lan' | 'single_pc'
    modules: Partial<Record<ModuleName, boolean>>
  }
  branding: {
    name: string
    emblem_url: string | null
    logo_url: string | null
    /** The sign-in screen's photo (business.login_background, F1). */
    login_background_url: string | null
  }
  realtime: { key: string | null; host: string | null; port: number; scheme: string }
  settings: { version: number; values: Record<string, SettingValue> }
  catalog_versions: Record<string, number>
  server_time: string
}

/** Edition names as the prototype shows them ("POS Lite edition"). */
export const EDITION_LABEL: Record<TerminalConfig['installation']['edition'], string> = {
  hotel: 'Hotel',
  restaurant: 'Restaurant',
  lite: 'POS Lite',
}

/**
 * Typed reads of one settings snapshot. The server always sends every key a terminal
 * needs, with its default filled in, so a missing key is a programming error.
 */
export class Settings {
  readonly version: number
  private readonly values: Record<string, SettingValue>

  constructor(snapshot: TerminalConfig['settings']) {
    this.version = snapshot.version
    this.values = snapshot.values
  }

  get(key: string): SettingValue {
    if (!(key in this.values)) {
      throw new Error(`Setting "${key}" was not sent to this terminal`)
    }
    return this.values[key] ?? null
  }

  string(key: string): string {
    return String(this.get(key) ?? '')
  }

  int(key: string): number {
    return Number(this.get(key))
  }

  bool(key: string): boolean {
    return this.get(key) === true
  }

  /** locale.* and money.* as a MoneyFormat for lib/money.ts. */
  moneyFormat(): MoneyFormat {
    return {
      symbol: this.string('locale.currency_symbol'),
      symbolPosition: this.string('locale.symbol_position') === 'after' ? 'after' : 'before',
      thousandSeparator: this.string('locale.thousand_separator'),
      decimalSeparator: this.string('locale.decimal_separator'),
      decimals: this.int('money.decimals'),
      roundingMode: this.string('money.rounding_mode') as RoundingMode,
    }
  }
}
