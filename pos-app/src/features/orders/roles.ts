/* Role names as the prototype shows them in reasons such as "Waiters can't do this" (spec §0.7). */
const ROLE_LABEL: Record<string, string> = {
  admin: 'Admin',
  manager: 'Manager',
  cashier: 'Cashier',
  waiter: 'Waiter',
  reception: 'Receptionist',
  kitchen: 'Kitchen',
  bar: 'Bar',
}

export const roleLabel = (role: string): string => ROLE_LABEL[role] ?? role
