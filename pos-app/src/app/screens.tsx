/*
 * Placeholders for the screens each later feature builds (feature map, prototype-spec.md).
 * Each one is replaced by its feature's real screen.
 */

export function Placeholder({ title, feature }: { title: string; feature: string }) {
  return (
    <section className="pane empty" style={{ flex: 1, justifyContent: 'center' }} data-placeholder={feature}>
      <h1>{title}</h1>
      <p>This screen is built in {feature}.</p>
    </section>
  )
}

/*
 * The terminal can't show screens: not paired yet, or no cached config and no server.
 * The real "Connect this terminal" screen is prototype first (designed before F1).
 */
export function NotConnected({ reason }: { reason: 'unpaired' | 'unreachable' }) {
  return (
    <div className="app locked">
      <main>
        <section className="empty" style={{ flex: 1, justifyContent: 'center' }}>
          <h1>
            {reason === 'unpaired'
              ? 'This terminal is not connected. Pair it again in Admin → Terminals.'
              : "Can't reach the hotel server."}
          </h1>
          {import.meta.env.DEV ? (
            <p>
              Development: run <code>php artisan pos:terminal:token POS-01</code>, then in the console{' '}
              <code>posDev.connect('&lt;token&gt;')</code>.
            </p>
          ) : null}
        </section>
      </main>
    </div>
  )
}
