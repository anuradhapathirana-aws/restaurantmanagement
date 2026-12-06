/* Fonts are self-hosted (spec §0.2): the POS must work on the hotel LAN with no internet. */
import '@fontsource/ibm-plex-sans/400.css'
import '@fontsource/ibm-plex-sans/500.css'
import '@fontsource/ibm-plex-sans/600.css'
import '@fontsource/ibm-plex-sans/700.css'
import '@fontsource/ibm-plex-mono/500.css'
import '@fontsource/ibm-plex-mono/600.css'
import './index.css'

import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { App } from './app/App'
import { forgetDevice, saveDevice } from './lib/device'
import { bootTerminal } from './stores/terminal'

if (import.meta.env.DEV) {
  /* Development only, until the "Connect this terminal" screen exists (lib/device.ts). */
  Object.assign(window, {
    posDev: {
      connect: (token: string, serverUrl = '') => {
        saveDevice({ token, serverUrl })
        location.reload()
      },
      forget: () => {
        forgetDevice()
        location.reload()
      },
    },
  })
}

void bootTerminal()

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <App />
  </StrictMode>,
)
