/*
 * Prototype `avatar(s, cls)`: a round staff photo. The prototype puts a sample
 * illustration under the photo; the real POS shows the initials instead (f00.md), in the
 * `.avatar.lg` look, sized by `xl` / `xxl`. A photo that fails to load falls back too.
 */
import { useState } from 'react'
import { serverUrl } from '@/lib/api'

const initials = (name: string): string =>
  name
    .split(' ')
    .map((part) => part[0] ?? '')
    .join('')
    .slice(0, 2)

export function StaffAvatar({
  name,
  photoUrl,
  size,
}: {
  name: string
  photoUrl: string | null | undefined
  size: 'lg' | 'xl' | 'xxl'
}) {
  // Remember which link failed, so a new one (signature renewed, photo changed) is tried again.
  const [failed, setFailed] = useState<string | null>(null)
  const src = photoUrl ? serverUrl(photoUrl) : null

  if (src && src !== failed) {
    return (
      <span className={`avatar pic ${size}`}>
        <img src={src} alt="" loading="lazy" onError={() => setFailed(src)} />
      </span>
    )
  }
  return <span className={`avatar lg ${size}`}>{initials(name)}</span>
}
