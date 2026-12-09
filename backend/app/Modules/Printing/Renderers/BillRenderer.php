<?php

namespace App\Modules\Printing\Renderers;

use Mike42\Escpos\PrintConnectors\MemoryPrintConnector;
use Mike42\Escpos\Printer;

/**
 * A bill or receipt as ESC/POS bytes (spec §10, prototype paperBill), from the fields
 * Billing\Support\BillPaper gives. 48 characters a line on 80 mm paper, 32 on 58 mm. The
 * business name stands in for the logo (a printed image needs the printer's own logo slot).
 */
final class BillRenderer
{
    /**
     * @param  array<string, mixed>  $paper  BillPaper::for()
     */
    public function render(array $paper, int $paperMm = 80, int $copies = 1): string
    {
        $width = $paperMm >= 80 ? 48 : 32;
        $connector = new MemoryPrintConnector;
        $p = new Printer($connector);
        $rule = str_repeat('-', $width)."\n";
        $row = fn (string $left, string $right): string => $this->row($left, $right, $width);
        $money = fn (string $amount): string => number_format((float) $amount, 2);
        /** @var array{name: string|null, legal_name: string|null, address: string|null, phone: string|null, tax_reg_no: string|null, header_lines: list<string>, show_logo: bool} $biz */
        $biz = $paper['business'];

        for ($copy = 0; $copy < max(1, $copies); $copy++) {
            $this->business($p, $biz, $width);
            $p->text($rule);
            $p->text($row($paper['heading'], $paper['time']));
            $p->text($paper['label'].($paper['guests'] > 0 ? ", guests: {$paper['guests']}" : '')."\n");
            $p->text("Cashier: {$paper['staff']}, {$paper['terminal']}\n");
            $p->text($rule);
            foreach ($paper['lines'] as $line) {
                $p->text($row("{$line['quantity']} x {$line['name']}", $money($line['amount'])));
                if ($line['options'] !== []) {
                    $p->text(wordwrap('  '.implode(', ', $line['options']), $width, "\n  ", true)."\n");
                }
                if ($line['discount_amount'] !== null) {
                    $p->text($row("  Discount {$line['discount_percent']}%", '-'.$money($line['discount_amount'])));
                }
            }
            $p->text($rule);
            $p->text($row('Subtotal', $money($paper['subtotal'])));
            if ($paper['item_discounts'] !== null) {
                $p->text($row('Item discounts', '-'.$money($paper['item_discounts'])));
            }
            if ($paper['order_discount'] !== null) {
                $p->text($row($paper['order_discount']['label'], '-'.$money($paper['order_discount']['amount'])));
            }
            if ($paper['service'] !== null) {
                $p->text($row($paper['service']['label'], $money($paper['service']['amount'])));
            }
            foreach ($paper['taxes'] as $tax) {
                $p->text($row($tax['label'], $money($tax['amount'])));
            }
            $p->setEmphasis(true);
            $p->setTextSize(1, 2);
            $p->text($row('TOTAL LKR', $money($paper['total'])));
            $p->setTextSize(1, 1);
            $p->setEmphasis(false);
            if ($paper['advance'] !== null) {
                $p->text($row("Advance paid {$paper['advance']['number']}", '-'.$money($paper['advance']['amount'])));
                $p->setEmphasis(true);
                $p->setTextSize(1, 2);
                $p->text($row('BALANCE LKR', $money((string) $paper['balance'])));
                $p->setTextSize(1, 1);
                $p->setEmphasis(false);
                if (($paper['advance']['returned'] ?? null) !== null) {
                    $p->text($row('Advance returned', $money($paper['advance']['returned'])));
                }
            }
            if ($paper['rounding'] !== null) {
                $p->text($row('Rounding', $money($paper['rounding'])));
            }
            if ($paper['part'] !== null) {
                $p->text($rule);
                $p->setEmphasis(true);
                $p->text($row("{$paper['part']['label']} pays", $money($paper['part']['amount'])));
                $p->setEmphasis(false);
            }
            if ($paper['tenders'] !== []) {
                $p->text($rule);
                foreach ($paper['tenders'] as $tender) {
                    $p->text($row($tender['name'], $money($tender['amount'])));
                }
                if ($paper['change'] !== null) {
                    $p->text($row('Change', $money($paper['change'])));
                }
            }
            $p->text($rule);
            $p->setJustification(Printer::JUSTIFY_CENTER);
            if ($paper['footer'] !== null && $paper['footer'] !== '') {
                $p->text(wordwrap($paper['footer'], $width, "\n", true)."\n");
            }
            $p->feed(2);
            $p->cut();
        }

        $bytes = $connector->getData();
        $p->close();

        return $bytes;
    }

    /**
     * An advance receipt (spec §8, prototype paperAdvance): ADVANCE RECEIPT, its number, the
     * booking's rows, ADVANCE LKR, Paid by, the refund note and who took it.
     *
     * @param  array{number: string, business: array{name: string|null, legal_name: string|null, address: string|null, phone: string|null, tax_reg_no: string|null, header_lines: list<string>, show_logo: bool},
     *               rows: list<array{0: string, 1: string}>, amount: string, method: string, note: string, taken: string}  $paper  AdvancePaper::for()
     */
    public function advance(array $paper, int $paperMm = 80, int $copies = 1): string
    {
        $width = $paperMm >= 80 ? 48 : 32;
        $connector = new MemoryPrintConnector;
        $p = new Printer($connector);
        $rule = str_repeat('-', $width)."\n";

        for ($copy = 0; $copy < max(1, $copies); $copy++) {
            $this->business($p, $paper['business'], $width);
            $p->setJustification(Printer::JUSTIFY_CENTER);
            $p->text("ADVANCE RECEIPT\n");
            $p->setEmphasis(true);
            $p->setTextSize(1, 2);
            $p->text($paper['number']."\n");
            $p->setTextSize(1, 1);
            $p->setEmphasis(false);
            $p->setJustification(Printer::JUSTIFY_LEFT);
            $p->text($rule);
            foreach ($paper['rows'] as [$label, $value]) {
                $p->text($this->row($label, $value, $width));
            }
            $p->text($rule);
            $p->setEmphasis(true);
            $p->setTextSize(1, 2);
            $p->text($this->row('ADVANCE LKR', number_format((float) $paper['amount'], 2), $width));
            $p->setTextSize(1, 1);
            $p->setEmphasis(false);
            $p->text($this->row('Paid by', $paper['method'], $width));
            $p->text($rule);
            $p->text(wordwrap($paper['note'], $width, "\n", true)."\n");
            $p->text($paper['taken']."\n");
            $p->feed(2);
            $p->cut();
        }

        $bytes = $connector->getData();
        $p->close();

        return $bytes;
    }

    /**
     * The top of every slip: the business name for the logo, address, phone, header lines, VAT no.
     *
     * @param  array{name: string|null, legal_name: string|null, address: string|null, phone: string|null, tax_reg_no: string|null, header_lines: list<string>, show_logo: bool}  $biz
     */
    private function business(Printer $p, array $biz, int $width): void
    {
        $p->initialize();
        $p->setJustification(Printer::JUSTIFY_CENTER);
        if ($biz['show_logo'] && $biz['name'] !== null) {
            $p->setTextSize(2, 2);
            $p->text(wordwrap($biz['name'], intdiv($width, 2), "\n", true)."\n");
            $p->setTextSize(1, 1);
        }
        foreach (array_filter([$biz['legal_name'], $biz['address'], $biz['phone'] !== null ? "Tel: {$biz['phone']}" : null, ...$biz['header_lines'], $biz['tax_reg_no'] !== null ? "VAT reg. no. {$biz['tax_reg_no']}" : null]) as $line) {
            $p->text(wordwrap((string) $line, $width, "\n", true)."\n");
        }
        $p->setJustification(Printer::JUSTIFY_LEFT);
    }

    /** The cash drawer's pulse (pin 2), nothing printed. */
    public function drawer(): string
    {
        $connector = new MemoryPrintConnector;
        $p = new Printer($connector);
        $p->initialize();
        $p->pulse();
        $bytes = $connector->getData();
        $p->close();

        return $bytes;
    }

    /** Label left, amount right; a long label wraps above the amount. */
    private function row(string $left, string $right, int $width): string
    {
        $room = $width - strlen($right) - 1;
        if (strlen($left) <= $room) {
            return str_pad($left, $room).' '.$right."\n";
        }

        return wordwrap($left, $width, "\n", true)."\n".str_pad($right, $width, ' ', STR_PAD_LEFT)."\n";
    }
}
