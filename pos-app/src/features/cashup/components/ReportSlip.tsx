/*
 * The X or Z report (spec §11; prototype paperReport), as the server printed it (ShiftReportPaper):
 * logo, title, number, terminal and staff, SALES BY PAYMENT, discounts and voids, TABLE (or ROOM)
 * ADVANCES, the cash lines, and "Closed with approval of …" on a Z.
 */
import { PaperLine, PaperRow, PaperRule, PaperSlip } from '@/components/pos'
import { compare, isZero, subtract } from '@/lib/money'
import type { Formatters } from '@/features/orders/format'
import type { ReportPaper } from '../types'

export function ReportSlip({ paper, fmt }: { paper: ReportPaper; fmt: Formatters }) {
  const s = paper.summary
  const a = s.advances
  const desk = s.drawer === 'front_desk'
  const signed = (v: string) => (compare(v, 0) < 0 ? `-${fmt.num2(subtract('0', v))}` : `+${fmt.num2(v)}`)
  return (
    <PaperSlip logo={paper.business.show_logo}>
      <PaperLine>{paper.title}</PaperLine>
      <PaperLine>{paper.number}</PaperLine>
      <PaperRule />
      <PaperRow label="Terminal" value={paper.terminal} />
      <PaperRow label={paper.staff_label} value={paper.staff} />
      <PaperRow label="Opened" value={paper.opened} />
      <PaperRow label={paper.time_label} value={paper.time} />
      <PaperRow label="Receipts" value={s.receipts} />
      <PaperRule />
      <div>
        <b>SALES BY PAYMENT</b>
      </div>
      {s.sales.by_method.map((m) => (
        <PaperRow key={m.code} label={m.name} value={fmt.num2(m.amount)} />
      ))}
      <PaperRow label={<b>TOTAL</b>} value={<b>{fmt.num2(s.sales.total)}</b>} />
      <PaperRule />
      <PaperRow label="Discounts" value={fmt.num2(s.discounts)} />
      <PaperRow label={`Voids (${s.voids.count})`} value={fmt.num2(s.voids.amount)} />
      {paper.cash_rounding ? <PaperRow label="Rounding" value={fmt.num2(s.rounding)} /> : null}
      <PaperRule />
      <div>
        <b>{desk ? 'ROOM ADVANCES' : 'TABLE ADVANCES'}</b>
      </div>
      <PaperRow label={`Taken (${a.count})`} value={fmt.num2(a.taken)} />
      {desk ? (
        a.by_method
          .filter((m) => !isZero(m.amount))
          .map((m) => <PaperRow key={m.code} label={`  ${m.name}`} value={fmt.num2(m.amount)} />)
      ) : (
        <>
          <PaperRow label="Used on bills" value={fmt.num2(a.used)} />
          <PaperRow label="Refunded" value={fmt.num2(a.refunded)} />
          <PaperRow label="Kept" value={fmt.num2(a.kept)} />
        </>
      )}
      <PaperRule />
      <PaperRow label="Opening float" value={fmt.num2(s.opening_float)} />
      <PaperRow label="Cash sales" value={fmt.num2(s.sales.cash)} />
      <PaperRow label="Cash advances, net" value={fmt.num2(a.cash_net)} />
      <PaperRow label="Expected cash" value={fmt.num2(s.expected)} />
      {paper.counted !== null && paper.difference !== null ? (
        <>
          <PaperRow label="Counted cash" value={fmt.num2(paper.counted)} />
          <PaperRow label="Difference" value={signed(paper.difference)} />
        </>
      ) : null}
      {paper.approved_by ? (
        <>
          <PaperRule />
          <div>Closed with approval of {paper.approved_by}</div>
        </>
      ) : null}
    </PaperSlip>
  )
}
