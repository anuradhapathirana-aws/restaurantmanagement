/* A table style's top-view outline, lightly filled (prototype TABLE_SHAPES, shapeIcon). */
import type { ReactNode } from 'react'
import { shapeOf } from '../floor'
import type { TableShape } from '../types'

const OUTLINES: Record<ReturnType<typeof shapeOf>['outline'], ReactNode> = {
  rect: <rect x="3.5" y="7" width="17" height="10" rx="1.5" />,
  round: <circle cx="12" cy="12" r="7.5" />,
  u: <path d="M4 5h5v8a3 3 0 0 0 6 0V5h5v8a8 8 0 0 1-16 0z" />,
  t: <path d="M3 5h18v5h-6v9H9v-9H3z" />,
  i: <rect x="2" y="9.5" width="20" height="5" rx="1" />,
}

export function ShapeIcon({ shape }: { shape: TableShape }) {
  return (
    <span className="tshape-ic" aria-hidden="true">
      <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        strokeWidth={1.9}
        strokeLinecap="round"
        strokeLinejoin="round"
        aria-hidden="true"
      >
        <g fill="currentColor" fillOpacity=".18">
          {OUTLINES[shapeOf(shape).outline]}
        </g>
      </svg>
    </span>
  )
}
