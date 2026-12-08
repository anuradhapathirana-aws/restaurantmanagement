/*
 * [development only] /__gallery: every shared component (spec §0.4) in its prototype
 * states, next to the rail, at 1366×768. Used for the side-by-side check with the
 * prototype and by the Playwright tests (e2e/). Not part of production builds.
 * Sample texts are the prototype's own.
 */
import { useState } from 'react'
import {
  ApprovalDialog,
  Button,
  Dialog,
  EmptyState,
  Keypad,
  KEYPAD_LIMITS,
  NumpadDisplay,
  PaperLine,
  PaperMod,
  PaperRule,
  PaperSlip,
  pressKey,
  type PinCheck,
} from '@/components/pos'
import { toast } from '@/stores/toast'

type Use = keyof typeof KEYPAD_LIMITS
const USES: Array<{ use: Use; label: string; unit: string }> = [
  { use: 'code', label: 'Code', unit: 'code' },
  { use: 'quantity', label: 'Quantity', unit: 'pcs' },
  { use: 'percent', label: 'Discount %', unit: '%' },
  { use: 'money', label: 'Money', unit: 'LKR' },
]

/* The gallery's stand-in for the server's PIN check (F9): 1234 is right; "unreachable" simulates the server down. */
const fakeVerify =
  (unreachable: boolean) =>
  async (pin: string | null): Promise<PinCheck> =>
    unreachable
      ? { ok: false, error: 'unreachable' }
      : pin === null
        ? { ok: true, approver: 'Ruwan' }
        : pin === '1234'
          ? { ok: true, approver: 'Ruwan' }
          : { ok: false, error: 'wrong' }

type OpenDialog = null | 'normal' | 'wide' | 'xwide' | 'pin' | 'pin-down' | 'pin-self'

export function Gallery() {
  const [use, setUse] = useState<Use>('quantity')
  const [buf, setBuf] = useState('')
  const [open, setOpen] = useState<OpenDialog>(null)
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  const [search, setSearch] = useState('')
  const [log, setLog] = useState('')
  const current = USES.find((u) => u.use === use) ?? USES[0]!
  const close = () => setOpen(null)

  return (
    <div
      data-gallery=""
      className="grid min-h-0 flex-1 grid-cols-[300px_300px_minmax(0,1fr)] gap-[6px] max-[999px]:grid-cols-1"
    >
      <section className="pane" style={{ display: 'flex', flexDirection: 'column', gap: 10, padding: 12 }}>
        <h2>Keypad</h2>
        <div className="chips" role="group" aria-label="Keypad use">
          {USES.map((u) => (
            <button
              key={u.use}
              type="button"
              className={`optchip sm${u.use === use ? ' on' : ''}`}
              onClick={() => {
                setUse(u.use)
                setBuf('')
              }}
            >
              {u.label}
            </button>
          ))}
        </div>
        <NumpadDisplay value={buf} unit={current.unit} />
        <Keypad
          variant={use === 'money' ? 'money' : 'digits'}
          onKey={(k) => setBuf((b) => pressKey(b, k, KEYPAD_LIMITS[use]))}
        />
        <h2>Text fields</h2>
        <label className="field">
          Guest name
          <input
            type="text"
            value={name}
            onChange={(e) => setName(e.target.value)}
            placeholder="e.g. Perera"
          />
        </label>
        <label className="field">
          Phone
          <input
            type="tel"
            value={phone}
            onChange={(e) => setPhone(e.target.value)}
            placeholder="077 123 4567"
          />
        </label>
        <label className="field">
          Search
          <input
            type="search"
            data-osk-enter=""
            aria-label="Search the menu"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === 'Enter') setLog(`Enter in search: ${search}`)
            }}
          />
        </label>
        <p className="hint left" data-log="">
          {log}
        </p>
      </section>

      <section className="pane" style={{ display: 'flex', flexDirection: 'column', gap: 8, padding: 12 }}>
        <h2>Dialogs</h2>
        <Button onClick={() => setOpen('normal')}>Open a dialog</Button>
        <Button onClick={() => setOpen('wide')}>Open a wide dialog</Button>
        <Button onClick={() => setOpen('xwide')}>Open an extra-wide dialog</Button>
        <Button onClick={() => setOpen('pin')}>Manager approval (PIN)</Button>
        <Button onClick={() => setOpen('pin-down')}>Manager approval, server down</Button>
        <Button onClick={() => setOpen('pin-self')}>Manager approval, signed in as manager</Button>
        <h2>Toasts</h2>
        <Button onClick={() => toast('Sent to the kitchen and the bar.')}>Show a toast</Button>
        <Button
          onClick={() => toast('Removed Chicken Kottu.', { label: 'Undo', run: () => setLog('Undo tapped') })}
        >
          Toast with an action
        </Button>
        <h2>Buttons</h2>
        <div style={{ display: 'flex', gap: 6, flexWrap: 'wrap' }}>
          <Button variant="primary">Send</Button>
          <Button variant="go">Pay</Button>
          <Button variant="danger">Void</Button>
          <Button size="sm">Small</Button>
          <Button variant="primary" disabledReason="Needs the hotel server">
            Disabled
          </Button>
        </div>
      </section>

      <section className="pane flex min-h-0 flex-wrap items-start gap-3 p-3">
        <div>
          <h2 style={{ marginBottom: 8 }}>Printed paper</h2>
          <PaperSlip printedTo="Printed on Kitchen printer, 192.168.1.51">
            <PaperLine>KITCHEN ORDER TICKET</PaperLine>
            <PaperLine big>KOT-0038</PaperLine>
            <PaperRule />
            <div>Table T2 (Indoor)</div>
            <div>Dine-in, guests: 4</div>
            <div>Order A-0119, POS-01, Ruwan</div>
            <PaperRule />
            <div>
              <b>2 x Chicken Kottu</b>
            </div>
            <PaperMod>- Cheese &amp; chicken</PaperMod>
            <PaperMod>- Hot</PaperMod>
            <div>
              <b>1 x Devilled Chicken</b>
            </div>
            <PaperMod>* no onion</PaperMod>
            <PaperRule />
            <PaperLine>3 item(s)</PaperLine>
          </PaperSlip>
        </div>
        <div className="flex min-w-0 flex-[1_1_240px] flex-col gap-2">
          <h2>Empty states</h2>
          <div className="pane">
            <EmptyState message="Tap a dish, or use 123 to add one by its code." />
          </div>
          <div className="pane">
            <EmptyState
              message="No dish matches “xyz”. Try part of the name or the 3-digit code."
              action={{ label: 'Clear search', run: () => setLog('Clear search tapped') }}
            />
          </div>
        </div>
      </section>

      {open === 'normal' || open === 'wide' || open === 'xwide' ? (
        <Dialog
          title="Customer details"
          sub="Name and phone for the order."
          size={open}
          onClose={close}
          footer={
            <>
              <Button onClick={close}>Cancel</Button>
              <span className="spacer" />
              <Button
                variant="primary"
                onClick={() => {
                  setLog(`Confirmed: ${name}`)
                  close()
                }}
              >
                Confirm
              </Button>
            </>
          }
        >
          <label className="field">
            Guest name
            <input
              type="text"
              value={name}
              onChange={(e) => setName(e.target.value)}
              placeholder="e.g. Perera"
            />
          </label>
        </Dialog>
      ) : null}

      {open === 'pin' || open === 'pin-down' || open === 'pin-self' ? (
        <ApprovalDialog
          sub="“Chicken Kottu” was already sent on KOT-0037. Voiding it prints a VOID ticket at the kitchen."
          reasons={['Customer changed mind', 'Wrong item entered', 'Out of stock']}
          selfApprover={open === 'pin-self' ? 'Ruwan' : null}
          verify={fakeVerify(open === 'pin-down')}
          onApproved={(by, reason) => {
            setLog(`Approved by ${by}: ${reason}`)
            close()
          }}
          onClose={close}
        />
      ) : null}
    </div>
  )
}
