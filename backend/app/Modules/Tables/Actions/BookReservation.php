<?php

namespace App\Modules\Tables\Actions;

use App\Core\Models\Terminal;
use App\Core\Numbering\Actions\TakeNumber;
use App\Core\Numbering\DocumentType;
use App\Core\Settings\ResolvedSettings;
use App\Core\Settings\SettingsRepository;
use App\Models\User;
use App\Modules\Billing\Actions\TakeAdvance;
use App\Modules\Billing\Events\AdvancePrintRequested;
use App\Modules\Billing\Models\Advance;
use App\Modules\Orders\Enums\GuestPrivacy;
use App\Modules\Orders\Support\GuestList;
use App\Modules\Orders\Support\PhoneNumber;
use App\Modules\Tables\Enums\ReservationStatus;
use App\Modules\Tables\Events\ReservationsChanged;
use App\Modules\Tables\Models\TableReservation;
use App\Modules\Tables\Support\Reservations;
use App\Modules\Tables\Support\Seating;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/reservations (spec §8, prototype resv-do): books tables for later and takes the advance.
 *
 * The checks run in the prototype's order and the first one that fails is the message. The tables
 * are locked before the clash check, so two terminals booking the same table at the same time
 * can't both win. Guest details: name and phone are needed; Save to guest list (only when the guest
 * agrees) links a saved guest, otherwise they are kept on this booking only (owner D1).
 *
 * The advance receipt prints after the commit; cash opens the drawer.
 */
final class BookReservation
{
    public const NO_NAME = 'Enter the guest name.';

    public const NO_PHONE = 'Enter a phone number so the guest can be reached.';

    public const NO_TABLE = 'Choose a table.';

    public const TOO_SMALL = 'The selected tables seat %d. Add a table for %d guests.';

    public const PASSED = 'That time has already passed today.';

    public const BAD_TIME = 'Choose a time from the list.';

    public const BAD_GUESTS = 'Choose between 1 and %d guests.';

    /** A booking up to this long ago still counts as today's (the prototype's 30 minutes). */
    public const LATE_MINUTES = 30;

    public function __construct(
        private readonly TakeNumber $numbers,
        private readonly TakeAdvance $advances,
        private readonly GuestList $guests,
        private readonly SettingsRepository $settings,
    ) {}

    /**
     * @param  array{name?: string|null, phone?: string|null, save_guest?: bool|null, date: string, time: string, guests: int,
     *               table_ids?: list<string>|null, note?: string|null, advance?: string|int|float|null, method: string}  $data  validated (BookReservationRequest)
     * @return array{reservation: TableReservation, advance: Advance}
     *
     * @throws ValidationException
     */
    public function handle(Terminal $terminal, User $by, array $data): array
    {
        $s = $this->settings->for($terminal);
        $name = trim((string) ($data['name'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));
        $tableIds = array_values(array_unique($data['table_ids'] ?? []));
        $note = trim((string) ($data['note'] ?? ''));
        $at = self::at($data['date'], $data['time']);
        $guests = (int) $data['guests'];

        self::fail($name === '', 'name', self::NO_NAME);
        self::fail(strlen((string) preg_replace('/\D/', '', $phone)) < 9, 'phone', self::NO_PHONE);
        self::fail($tableIds === [], 'table_ids', self::NO_TABLE);
        self::fail($guests < 1 || $guests > $s->int('reservations.max_guests'), 'guests', sprintf(self::BAD_GUESTS, $s->int('reservations.max_guests')));
        self::fail(! self::onSlot($at, $s), 'time', self::BAD_TIME);

        return DB::transaction(function () use ($terminal, $by, $data, $s, $name, $phone, $tableIds, $note, $at, $guests): array {
            $tables = Seating::lock($terminal->outlet_id, $tableIds);
            $seats = (int) $tables->sum('seats');
            self::fail($seats < $guests, 'table_ids', sprintf(self::TOO_SMALL, $seats, $guests));
            self::fail(Reservations::clashing($tableIds, $at) !== [], 'table_ids', Reservations::CLASH);
            self::fail($at->lessThan(CarbonImmutable::now()->subMinutes(self::LATE_MINUTES)), 'time', self::PASSED);
            self::fail(BigDecimal::of((string) ($data['advance'] ?? 0))->isLessThanOrEqualTo(0), 'advance', TakeAdvance::NO_AMOUNT);

            $reservation = TableReservation::query()->create([
                'outlet_id' => $terminal->outlet_id,
                'number' => $this->numbers->handle(DocumentType::Reservation),
                'status' => ReservationStatus::Booked,
                'guest_privacy' => GuestPrivacy::NotSaved,
                'guest_name' => $name,
                'guest_phone' => $phone,
                'reserved_for' => $at,
                'guests' => $guests,
                'note' => $note === '' ? null : $note,
                'booked_by' => $by->getKey(),
            ]);

            $normalized = PhoneNumber::normalize($phone, $s->int('privacy.phone_country_code'));
            if (($data['save_guest'] ?? false) && $normalized !== null) {
                $customer = $this->guests->save($name, $phone, $normalized, null, $by, ['reservation' => $reservation->number, 'terminal_id' => $terminal->getKey()]);
                $reservation->forceFill(['guest_privacy' => GuestPrivacy::Saved, 'customer_id' => $customer->getKey()])->save();
            }

            Reservations::hold($reservation, $tables, Reservations::holdMinutes($s));
            $advance = $this->advances->handle($reservation, $terminal, $by, $data['method'], (string) $data['advance']);

            activity('tables')->performedOn($reservation)->causedBy($by)->event('reservation_booked')
                ->withProperties([
                    'reservation' => $reservation->number,
                    'reserved_for' => $at->format('Y-m-d H:i'),
                    'guests' => $guests,
                    'tables' => $tables->pluck('code')->all(),
                    'advance' => $advance->number,
                    'amount' => $advance->amount,
                    'terminal' => $terminal->code,
                ])
                ->log("Reservation {$reservation->number} booked, advance {$advance->number}");

            AdvancePrintRequested::dispatch($advance->getKey(), $terminal->getKey(), $by->getKey(), true, $advance->method->opens_drawer);
            ReservationsChanged::dispatch($terminal->outlet_id);

            return ['reservation' => $reservation, 'advance' => $advance];
        });
    }

    /** The booking time in the hotel's time zone. */
    public static function at(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i', "{$date} {$time}", (string) config('app.timezone'))->startOfMinute();
    }

    /** On the slot grid, from the first slot to the last (11:00, 11:30 … 22:30). */
    public static function onSlot(CarbonImmutable $at, ResolvedSettings $s): bool
    {
        $minutes = $at->hour * 60 + $at->minute;
        $first = self::minutes((string) $s->string('reservations.first_slot'));
        $last = self::minutes((string) $s->string('reservations.last_slot'));
        $step = max(1, $s->int('reservations.slot_minutes'));

        return $minutes >= $first && $minutes <= $last && ($minutes - $first) % $step === 0;
    }

    private static function minutes(string $time): int
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h * 60 + $m;
    }

    /** @throws ValidationException */
    private static function fail(bool $failed, string $field, string $message): void
    {
        if ($failed) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
