<?php

namespace App\Modules\Printing\Renderers;

use Mike42\Escpos\PrintConnectors\MemoryPrintConnector;
use Mike42\Escpos\Printer;

/**
 * A KOT/BOT slip as ESC/POS bytes (spec §5, prototype paperTicket), from the fields
 * Kitchen\Support\TicketPaper gives. 48 characters a line on 80 mm paper, 32 on 58 mm.
 */
final class KitchenTicketRenderer
{
    /**
     * @param  array{number: string, title: string, is_void: bool, is_copy: bool, label: string, section: string|null, type_label: string, guests: int,
     *               order_number: string, terminal: string, staff: string, date: string, time: string,
     *               lines: list<array{quantity: int, name: string, options: list<string>, note: string|null}>, order_note: string|null, item_count: int}  $paper
     */
    public function render(array $paper, int $paperMm = 80, int $copies = 1): string
    {
        $width = $paperMm >= 80 ? 48 : 32;
        $connector = new MemoryPrintConnector;
        $p = new Printer($connector);

        for ($copy = 0; $copy < max(1, $copies); $copy++) {
            $p->initialize();
            $p->setJustification(Printer::JUSTIFY_CENTER);
            $p->text($paper['title']."\n");
            $p->setTextSize(2, 2);
            $p->text($paper['number']."\n");
            $p->setTextSize(1, 1);
            $p->setEmphasis(true);
            if ($paper['is_void']) {
                $p->text("*** VOID ***\n");
            }
            if ($paper['is_copy']) {
                $p->text("COPY\n");
            }
            $p->setEmphasis(false);
            $p->setJustification(Printer::JUSTIFY_LEFT);
            $p->text(str_repeat('-', $width)."\n");
            $p->text($paper['label'].($paper['section'] !== null ? " ({$paper['section']})" : '')."\n");
            $p->text($paper['type_label'].($paper['guests'] > 0 ? ", guests: {$paper['guests']}" : '')."\n");
            $p->text("Order {$paper['order_number']}, {$paper['terminal']}, {$paper['staff']}\n");
            $p->text("{$paper['date']} {$paper['time']}\n");
            $p->text(str_repeat('-', $width)."\n");
            foreach ($paper['lines'] as $line) {
                $p->setEmphasis(true);
                $p->setTextSize(1, 2);
                $p->text(wordwrap("{$line['quantity']} x {$line['name']}", $width, "\n", true)."\n");
                $p->setTextSize(1, 1);
                $p->setEmphasis(false);
                foreach ($line['options'] as $option) {
                    $p->text(wordwrap("  - {$option}", $width, "\n    ", true)."\n");
                }
                if ($line['note'] !== null && $line['note'] !== '') {
                    $p->text(wordwrap("  * {$line['note']}", $width, "\n    ", true)."\n");
                }
            }
            if ($paper['order_note'] !== null && $paper['order_note'] !== '') {
                $p->text(str_repeat('-', $width)."\n");
                $p->setEmphasis(true);
                $p->text('NOTE: ');
                $p->setEmphasis(false);
                $p->text(wordwrap($paper['order_note'], $width - 6, "\n", true)."\n");
            }
            $p->text(str_repeat('-', $width)."\n");
            $p->setJustification(Printer::JUSTIFY_CENTER);
            $p->text("{$paper['item_count']} item(s)\n");
            $p->feed(2);
            $p->cut();
        }

        $bytes = $connector->getData();
        $p->close();

        return $bytes;
    }
}
