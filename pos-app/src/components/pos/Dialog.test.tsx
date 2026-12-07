import { fireEvent, render, screen } from '@testing-library/react'
import { describe, expect, it, vi } from 'vitest'
import { Button } from './Button'
import { Dialog } from './Dialog'

function open(onClose = vi.fn()) {
  render(
    <Dialog
      title="Customer details"
      sub="Name and phone for the order."
      onClose={onClose}
      footer={
        <>
          <Button onClick={onClose}>Cancel</Button>
          <Button variant="primary">Confirm</Button>
        </>
      }
    >
      body
    </Dialog>,
  )
  return onClose
}

const backdrop = () => document.querySelector('.backdrop') as HTMLElement

describe('Dialog (spec §0.4)', () => {
  it('has the prototype structure: title, subtitle, × and footer', () => {
    open()
    expect(screen.getByRole('dialog', { name: 'Customer details' })).toBeTruthy()
    expect(screen.getByText('Name and phone for the order.')).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Close' }).className).toBe('x')
    expect(document.querySelector('.modal > .m-foot')).toBeTruthy()
  })

  it('focuses the primary button when it opens', () => {
    open()
    expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Confirm' }))
  })

  it('closes on Esc and on ×', () => {
    const onClose = open()
    fireEvent.keyDown(document, { key: 'Escape' })
    fireEvent.click(screen.getByRole('button', { name: 'Close' }))
    expect(onClose).toHaveBeenCalledTimes(2)
  })

  it('closes on a backdrop tap only when the tap started on the backdrop', () => {
    const onClose = open()
    // A tap that starts on a button and slides off onto the backdrop.
    fireEvent.pointerDown(screen.getByRole('button', { name: 'Confirm' }))
    fireEvent.click(backdrop())
    expect(onClose).not.toHaveBeenCalled()

    fireEvent.pointerDown(backdrop())
    fireEvent.click(backdrop())
    expect(onClose).toHaveBeenCalledTimes(1)
  })

  it('keeps Tab inside the dialog', () => {
    open()
    const confirm = screen.getByRole('button', { name: 'Confirm' })
    fireEvent.keyDown(document, { key: 'Tab' })
    expect(document.activeElement).toBe(screen.getByRole('button', { name: 'Close' }))
    fireEvent.keyDown(document, { key: 'Tab', shiftKey: true })
    expect(document.activeElement).toBe(confirm)
  })
})
