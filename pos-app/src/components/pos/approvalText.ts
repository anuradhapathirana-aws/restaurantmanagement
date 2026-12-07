/* Manager approval: the server's PIN check result and the prototype's texts (pinHTML, A.pin). */
export type PinCheck = { ok: true; approver: string } | { ok: false; error: 'wrong' | 'unreachable' }

export const APPROVAL_TEXT = {
  title: 'Manager approval needed',
  self: 'You are signed in as a manager, so you can approve this yourself.',
  hint: 'Ask a manager to enter their PIN.',
  wrong: 'That PIN is not right. Try again.',
  unreachable: "Can't reach the hotel server to check the manager PIN. Try again when it's back.",
} as const
