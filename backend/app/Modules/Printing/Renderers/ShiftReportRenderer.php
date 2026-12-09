<?php

namespace App\Modules\Printing\Renderers;

use Mike42\Escpos\PrintConnectors\MemoryPrintConnector;
use Mike42\Escpos\Printer;

/**
 * An X or Z report as ESC/POS bytes (spec §11, prototype paperReport), from the frozen figures in
 * shift_reports.data (Billing\Support\ShiftReportPaper). 48 characters a line on 80 mm paper, 32 on
 * 58 mm. The business name stands in for the logo, as on bills (F10).
 */
final class ShiftReportRenderer
{
    /** @param  array<string, mixed>  $paper  ShiftReportPaper::for() */
    public function render(array $paper, int $paperMm = 80): string
    {
        $width = $paperMm >= 80 ? 48 : 32;
        $connector = new MemoryPrintConnector;
        $p = new Printer($connector);
        $rule = str_repeat('-', $width)."\n";
        $row = fn (string $left, string $right): string => $this->row($left, $right, $width);
        $money = fn (string $amount): string => number_format((float) $amount, 2);
        /** @var array<string, mixed> $s */
        $s = $paper['summary'];
        $desk = $s['drawer'] === 'front_desk';

        $p->initialize();
        $p->setJustification(Printer::JUSTIFY_CENTER);
        /** @var array{name: string|null, show_logo: bool} $biz */
        $biz = $paper['business'];
        if ($biz['show_logo'] && $biz['name'] !== null) {
            $p->setTextSize(2, 2);
            $p->text(wordwrap($biz['name'], intdiv($width, 2), "\n", true)."\n");
            $p->setTextSize(1, 1);
        }
        $p->text($paper['title']."\n");
        $p->text($paper['number']."\n");
        $p->setJustification(Printer::JUSTIFY_LEFT);
        $p->text($rule);
        $p->text($row('Terminal', $paper['terminal']));
        $p->text($row($paper['staff_label'], $paper['staff']));
        $p->text($row('Opened', $paper['opened']));
        $p->text($row($paper['time_label'], $paper['time']));
        $p->text($row('Receipts', (string) $s['receipts']));

        $p->text($rule);
        $p->setEmphasis(true);
        $p->text("SALES BY PAYMENT\n");
        $p->setEmphasis(false);
        foreach ($s['sales']['by_method'] as $method) {
            $p->text($row($method['name'], $money($method['amount'])));
        }
        $p->setEmphasis(true);
        $p->text($row('TOTAL', $money($s['sales']['total'])));
        $p->setEmphasis(false);

        $p->text($rule);
        $p->text($row('Discounts', $money($s['discounts'])));
        $p->text($row("Voids ({$s['voids']['count']})", $money($s['voids']['amount'])));
        if ($paper['cash_rounding']) {
            $p->text($row('Rounding', $money($s['rounding'])));
        }

        $a = $s['advances'];
        $p->text($rule);
        $p->setEmphasis(true);
        $p->text(($desk ? 'ROOM ADVANCES' : 'TABLE ADVANCES')."\n");
        $p->setEmphasis(false);
        $p->text($row("Taken ({$a['count']})", $money($a['taken'])));
        if ($desk) {
            foreach ($a['by_method'] as $method) {
                if ((float) $method['amount'] !== 0.0) {
                    $p->text($row('  '.$method['name'], $money($method['amount'])));
                }
            }
        } else {
            $p->text($row('Used on bills', $money($a['used'])));
            $p->text($row('Refunded', $money($a['refunded'])));
            $p->text($row('Kept', $money($a['kept'])));
        }

        $p->text($rule);
        $p->text($row('Opening float', $money($s['opening_float'])));
        $p->text($row('Cash sales', $money($s['sales']['cash'])));
        $p->text($row('Cash advances, net', $money($a['cash_net'])));
        $p->text($row('Expected cash', $money($s['expected'])));
        if ($paper['counted'] !== null) {
            $difference = (float) $paper['difference'];
            $p->text($row('Counted cash', $money($paper['counted'])));
            $p->text($row('Difference', ($difference >= 0 ? '+' : '-').number_format(abs($difference), 2)));
        }
        if ($paper['approved_by'] !== null) {
            $p->text($rule);
            $p->text("Closed with approval of {$paper['approved_by']}\n");
        }
        $p->feed(2);
        $p->cut();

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
