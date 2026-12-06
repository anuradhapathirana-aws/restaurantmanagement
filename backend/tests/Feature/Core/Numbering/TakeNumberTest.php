<?php

use App\Core\Models\DocumentSequence;
use App\Core\Models\Terminal;
use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->take = app(TakeNumber::class));

it('formats each document type like the prototype', function (DocumentType $type, string $first): void {
    expect($this->take->handle($type))->toBe($first);
})->with([
    'order' => [DocumentType::Order, 'A-0001'],
    'advance' => [DocumentType::Advance, 'ADV-000001'],
    'reservation' => [DocumentType::Reservation, 'RS-0001'],
    'room booking' => [DocumentType::RoomBooking, 'BK-0001'],
    'Z report' => [DocumentType::ZReport, 'Z-0001'],
]);

it('counts up without gaps or repeats', function (): void {
    $numbers = collect(range(1, 25))->map(fn () => $this->take->handle(DocumentType::Order));

    expect($numbers->unique())->toHaveCount(25)
        ->and($numbers->last())->toBe('A-0025');
});

it('continues an existing sequence', function (): void {
    DocumentSequence::query()->create(['doc_type' => 'order', 'scope_type' => 'global', 'scope_id' => '', 'prefix' => 'A-', 'padding' => 4, 'next_number' => 119]);

    expect($this->take->handle(DocumentType::Order))->toBe('A-0119')
        ->and($this->take->handle(DocumentType::Order))->toBe('A-0120');
});

it('keeps a separate receipt sequence per terminal, with its bill prefix', function (): void {
    $pos1 = Terminal::factory()->create(['bill_prefix' => 'B01']);
    $pos2 = Terminal::factory()->create(['bill_prefix' => 'B02']);

    expect($this->take->handle(DocumentType::Receipt, $pos1))->toBe('B01-000001')
        ->and($this->take->handle(DocumentType::Receipt, $pos1))->toBe('B01-000002')
        ->and($this->take->handle(DocumentType::Receipt, $pos2))->toBe('B02-000001');
});

it('rejects a receipt number without a terminal, and an order number with one', function (): void {
    expect(fn () => $this->take->handle(DocumentType::Receipt))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->take->handle(DocumentType::Order, Terminal::factory()->create()))->toThrow(InvalidArgumentException::class);
});

it('gives the number back when the document is rolled back', function (): void {
    try {
        DB::transaction(function (): void {
            $this->take->handle(DocumentType::Order);
            throw new RuntimeException('Send failed');
        });
    } catch (RuntimeException) {
    }

    expect($this->take->handle(DocumentType::Order))->toBe('A-0001');
});
