import { act, fireEvent, render, screen } from '@testing-library/react'
import { useState } from 'react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useOsk } from '@/stores/osk'
import { useTerminal } from '@/stores/terminal'
import { OnScreenKeyboard } from './OnScreenKeyboard'

function Form({ onEnter = () => {} }: { onEnter?: () => void }) {
  const [name, setName] = useState('')
  const [phone, setPhone] = useState('')
  return (
    <>
      <input type="text" aria-label="Guest name" value={name} onChange={(e) => setName(e.target.value)} />
      <input type="tel" placeholder="Phone" value={phone} onChange={(e) => setPhone(e.target.value)} />
      <input
        type="search"
        aria-label="Search the menu"
        data-osk-enter=""
        onKeyDown={(e) => e.key === 'Enter' && onEnter()}
      />
      <output data-testid="state">{`${name}|${phone}`}</output>
      <OnScreenKeyboard />
    </>
  )
}

const key = (k: string) => {
  const button = document.querySelector(`#osk [data-k="${k}"]`)
  if (!button) throw new Error(`no key ${k}`)
  act(() => {
    fireEvent.pointerDown(button)
  })
}
const osk = () => document.getElementById('osk') as HTMLElement

describe('on-screen keyboard (spec §0.4)', () => {
  beforeEach(() => {
    useTerminal.setState({ osk: true })
    useOsk.setState({ target: null })
  })

  it('opens on a text field with its name in the bar, and types into React state', () => {
    render(<Form />)
    act(() => screen.getByLabelText('Guest name').focus())
    expect(osk().hidden).toBe(false)
    expect(document.querySelector('.osk-bar .lbl')?.textContent).toBe('Guest name')
    expect(document.querySelector('.osk-bar .val')?.textContent).toBe('Start typing')

    key('shift')
    key('k')
    key('a')
    key('space')
    key('back')
    expect(screen.getByTestId('state').textContent).toBe('Ka|')
    expect(document.querySelector('.osk-bar .val')?.textContent).toBe('Ka')
    expect(document.activeElement).toBe(screen.getByLabelText('Guest name'))
  })

  it('uses the phone pad for tel fields', () => {
    render(<Form />)
    act(() => screen.getByPlaceholderText('Phone').focus())
    expect(document.querySelector('.osk-in')?.className).toContain('osk-tel')
    key('0')
    key('7')
    expect(screen.getByTestId('state').textContent).toBe('|07')
  })

  it('closes on Esc and on Done; Done in search acts as Enter', () => {
    const onEnter = vi.fn()
    render(<Form onEnter={onEnter} />)
    act(() => screen.getByLabelText('Guest name').focus())
    act(() => {
      fireEvent.keyDown(window, { key: 'Escape' })
    })
    expect(osk().hidden).toBe(true)

    act(() => screen.getByLabelText('Search the menu').focus())
    key('done')
    expect(onEnter).toHaveBeenCalledTimes(1)
    expect(osk().hidden).toBe(true)
  })

  it('stays closed when Keys is off', () => {
    useTerminal.setState({ osk: false })
    render(<Form />)
    act(() => screen.getByLabelText('Guest name').focus())
    expect(osk().hidden).toBe(true)
  })
})
