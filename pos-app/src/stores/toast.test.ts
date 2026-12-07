import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { dismissToast, toast, useToasts } from './toast'

const messages = () => useToasts.getState().toasts.map((t) => t.message)

describe('toasts (spec §0.4)', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    useToasts.setState({ toasts: [] })
  })
  afterEach(() => {
    vi.useRealTimers()
  })

  it('shows at most two; the oldest goes', () => {
    toast('one')
    toast('two')
    toast('three')
    expect(messages()).toEqual(['two', 'three'])
  })

  it('disappears after 3.8 s', () => {
    toast('Saved')
    vi.advanceTimersByTime(3799)
    expect(messages()).toEqual(['Saved'])
    vi.advanceTimersByTime(1)
    expect(messages()).toEqual([])
  })

  it('stays 5.5 s when it has an action', () => {
    toast('Sent to the kitchen.', { label: 'View tickets', run: () => {} })
    vi.advanceTimersByTime(3800)
    expect(messages()).toHaveLength(1)
    vi.advanceTimersByTime(1700)
    expect(messages()).toEqual([])
  })

  it('can be dismissed', () => {
    const id = toast('x')
    dismissToast(id)
    expect(messages()).toEqual([])
  })
})
