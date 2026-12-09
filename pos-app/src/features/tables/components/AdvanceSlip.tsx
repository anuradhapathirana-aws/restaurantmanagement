/*
 * The advance receipt (spec §8; prototype paperAdvance), as the server printed it (AdvancePaper):
 * logo, ADVANCE RECEIPT, ADV-000231, the booking, ADVANCE LKR, Paid by, the refund note, Taken by.
 */
import { PaperLine, PaperRow, PaperRule, PaperSlip } from '@/components/pos'
import type { Formatters } from '@/features/orders/format'
import type { AdvancePaperData } from '../reserve'

export function AdvanceSlip({ paper, fmt }: { paper: AdvancePaperData; fmt: Formatters }) {
  return (
    <PaperSlip logo={paper.business.show_logo}>
      <PaperLine>ADVANCE RECEIPT</PaperLine>
      <PaperLine big>{paper.number}</PaperLine>
      <PaperRule />
      {paper.rows.map(([label, value]) => (
        <PaperRow key={label} label={label} value={value} />
      ))}
      <PaperRule />
      <PaperRow label="ADVANCE LKR" value={fmt.num2(paper.amount)} big />
      <PaperRow label="Paid by" value={paper.method} />
      <PaperRule />
      <div>{paper.note}</div>
      <div>{paper.taken}</div>
    </PaperSlip>
  )
}
