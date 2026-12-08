import { act, fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { ApprovalDialog } from './ApprovalDialog'
import type { PinCheck } from './approvalText'

const REASONS = ['Customer changed mind', 'Wrong item entered', 'Out of stock']

function setup(selfApprover: string | null = null, check: PinCheck = { ok: false, error: 'wrong' }) {
  const verify = vi.fn(async () => check)
  const onApproved = vi.fn()
  render(
    <ApprovalDialog
      reasons={REASONS}
      selfApprover={selfApprover}
      verify={verify}
      onApproved={onApproved}
      onClose={() => {}}
    />,
  )
  return { verify, onApproved }
}

async function typePin(pin: string) {
  for (const digit of pin) {
    await act(async () => {
      fireEvent.click(screen.getByRole('button', { name: digit }))
    })
  }
}

const dots = () => document.querySelectorAll('.pin-dots i.on').length

describe('manager approval (spec §0.4)', () => {
  it('asks for a manager PIN with reason chips', () => {
    setup()
    expect(screen.getByRole('dialog', { name: 'Manager approval needed' })).toBeTruthy()
    expect(screen.getByText('Ask a manager to enter their PIN.')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Customer changed mind' }).className).toContain('on')
    expect(screen.queryByText(/Demo PIN/)).toBeNull()
  })

  it('a wrong PIN shows the message and clears the dots', async () => {
    const { verify } = setup()
    fireEvent.click(screen.getByRole('button', { name: 'Out of stock' }))
    await typePin('12')
    expect(dots()).toBe(2)
    await typePin('99')
    expect(verify).toHaveBeenCalledWith('1299', 'Out of stock')
    expect(screen.getByRole('alert').textContent).toBe('That PIN is not right. Try again.')
    expect(dots()).toBe(0)
  })

  it('says when the server cannot check the PIN', async () => {
    setup(null, { ok: false, error: 'unreachable' })
    await typePin('1234')
    expect(screen.getByRole('alert').textContent).toBe(
      "Can't reach the hotel server to check the manager PIN. Try again when it's back.",
    )
  })

  it('approves with the right PIN', async () => {
    const { onApproved } = setup(null, { ok: true, approver: 'Ruwan (manager)' })
    await typePin('1234')
    expect(onApproved).toHaveBeenCalledWith('Ruwan (manager)', 'Customer changed mind', undefined)
  })

  it('keeps every digit of fast taps and checks the PIN once', async () => {
    const { verify } = setup()
    await act(async () => {
      // All in one frame, before React re-renders: each tap must see the digits before it.
      for (const digit of '12345') fireEvent.click(screen.getByRole('button', { name: digit }))
    })
    expect(verify).toHaveBeenCalledTimes(1)
    expect(verify).toHaveBeenCalledWith('1234', 'Customer changed mind')
  })

  it('lets a signed-in manager approve without a PIN; the server still records it', async () => {
    const { onApproved, verify } = setup('Ruwan', { ok: true, approver: 'Ruwan', id: 'A1' })
    expect(screen.getByText('You are signed in as a manager, so you can approve this yourself.')).toBeTruthy()
    expect(document.querySelector('.keypad')).toBeNull()
    await act(async () => {
      fireEvent.click(screen.getByRole('button', { name: 'Approve as Ruwan' }))
    })
    expect(verify).toHaveBeenCalledWith(null, 'Customer changed mind')
    expect(onApproved).toHaveBeenCalledWith('Ruwan', 'Customer changed mind', 'A1')
  })

  it("shows the server's own refusal", async () => {
    setup(null, { ok: false, error: 'refused', message: 'Too many wrong PINs. Try again in 15 minutes.' })
    await typePin('1234')
    expect(screen.getByRole('alert').textContent).toBe('Too many wrong PINs. Try again in 15 minutes.')
  })
})
