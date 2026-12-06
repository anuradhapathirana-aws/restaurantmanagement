/*
 * Toasts (spec §0.4; prototype #toasts / toast()). They sit under open dialogs (z-index 45),
 * and only the action button catches taps. The queue rules live in stores/toast.ts.
 */
import { dismissToast, useToasts } from '@/stores/toast'

export function Toaster() {
  const toasts = useToasts((s) => s.toasts)
  return (
    <div id="toasts" aria-live="polite">
      {toasts.map((t) => (
        <div key={t.id} className="toast">
          <span>{t.message}</span>
          {t.action ? (
            <button
              type="button"
              onClick={() => {
                t.action?.run()
                dismissToast(t.id)
              }}
            >
              {t.action.label}
            </button>
          ) : null}
        </div>
      ))}
    </div>
  )
}
