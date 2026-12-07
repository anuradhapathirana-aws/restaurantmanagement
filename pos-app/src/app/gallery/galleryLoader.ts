/* [development only] */
import { signIn, useSession } from '@/stores/session'

/* Sign in a development manager so the rail shows (gallery only). */
export function galleryLoader() {
  if (!useSession.getState().user) {
    signIn({
      id: 'dev-manager',
      name: 'Ruwan Silva',
      short: 'Ruwan',
      role: 'manager',
      permissions: ['pos.use', 'cashup.close', 'rooms.book', 'rooms.checkin', 'approvals.grant'],
    })
  }
  return null
}
