/*
 * Optional modules and the edition, from the installation profile (spec §0.8). Set by the
 * IT company, never by the client. A screen of a module that is off is hidden, not greyed.
 */
import { EDITION_LABEL, type ModuleName, type TerminalConfig } from './settings'

export function isModuleOn(config: TerminalConfig | null, module: ModuleName): boolean {
  return config?.installation.modules[module] === true
}

export function editionLabel(config: TerminalConfig | null): string {
  return config ? EDITION_LABEL[config.installation.edition] : ''
}
