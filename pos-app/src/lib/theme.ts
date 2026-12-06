/*
 * The setting device.theme (system / light / dark). "system" follows the device's
 * prefers-color-scheme; light and dark force it with <html data-theme> (tokens.css).
 */
export type Theme = 'system' | 'light' | 'dark'

export function applyTheme(theme: Theme, root: HTMLElement = document.documentElement): void {
  if (theme === 'light' || theme === 'dark') {
    root.dataset.theme = theme
  } else {
    delete root.dataset.theme
  }
}
