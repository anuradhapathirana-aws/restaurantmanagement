/*
 * Manager approval: the server's PIN check result and the prototype's texts (pinHTML, A.pin).
 * `id` is the approval the server wrote (F9), which the discount or void then carries.
 * 'refused': the server's own message (too many wrong PINs, the order changed meanwhile).
 */
export type PinCheck =
  | { ok: true; approver: string; id?: string }
  | { ok: false; error: 'wrong' | 'unreachable' }
  | { ok: false; error: 'refused'; message: string }

export const APPROVAL_TEXT = {
  title: 'Manager approval needed',
  self: 'You are signed in as a manager, so you can approve this yourself.',
  hint: 'Ask a manager to enter their PIN.',
  wrong: 'That PIN is not right. Try again.',
  unreachable: "Can't reach the hotel server to check the manager PIN. Try again when it's back.",
} as const
