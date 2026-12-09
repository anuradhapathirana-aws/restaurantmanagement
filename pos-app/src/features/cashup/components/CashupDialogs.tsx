/*
 * The X report and Shift closed dialogs (spec §11; prototype xreport, zclose):
 * - "X report" / "A reading of the shift so far. The shift stays open." + Done;
 * - "Shift closed" / "Z report 42 printed. The next cashier opens a new shift." + Done, over the
 *   sign-in screen. Like the prototype (seq.z), the message gives the bare sequence: "Z report 42".
 */
import { Button, Dialog } from '@/components/pos'
import { useFormatters } from '@/features/orders/format'
import { showCashupDialog, useCashupDialog } from '../dialogs'
import { ReportSlip } from './ReportSlip'

/** "Z-0042" → "42". */
const zSequence = (number: string): string => number.replace(/^\D*0*(?=\d)/, '')

export function CashupDialogs() {
  const dialog = useCashupDialog((s) => s.dialog)
  const fmt = useFormatters()
  if (!dialog) return null
  const close = () => showCashupDialog(null)
  const title = dialog.kind === 'x' ? 'X report' : 'Shift closed'
  const sub =
    dialog.kind === 'x'
      ? 'A reading of the shift so far. The shift stays open.'
      : `Z report ${zSequence(dialog.paper.number)} printed. The next ${dialog.paper.staff_label.toLowerCase()} opens a new shift.`
  return (
    <Dialog
      title={title}
      sub={sub}
      onClose={close}
      footer={
        <Button variant="primary" onClick={close}>
          Done
        </Button>
      }
    >
      <div className="tickets">
        <ReportSlip paper={dialog.paper} fmt={fmt} />
      </div>
    </Dialog>
  )
}
