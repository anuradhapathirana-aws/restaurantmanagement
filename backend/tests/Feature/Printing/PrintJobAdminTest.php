<?php

use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Models\User;
use App\Modules\Printing\Enums\PrintDocument;
use App\Modules\Printing\Enums\PrintJobStatus;
use App\Modules\Printing\Filament\Resources\PrintJobs\Pages\ListPrintJobs;
use App\Modules\Printing\Jobs\PrintDocumentJob;
use App\Modules\Printing\Models\PrintJob;
use Database\Seeders\CoreSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(CoreSeeder::class);
    Queue::fake();
    $job = fn (PrintJobStatus $status): PrintJob => PrintJob::query()->create([
        'printer_id' => Printer::query()->where('name', 'Kitchen printer')->value('id'),
        'printable_type' => 'kitchen_ticket',
        'printable_id' => (string) Str::ulid(),
        'document' => PrintDocument::Kot,
        'status' => $status,
        'attempts' => 3,
        'last_error' => $status === PrintJobStatus::Failed ? 'Connection refused' : null,
    ]);
    $this->failed = $job(PrintJobStatus::Failed);
    $this->done = $job(PrintJobStatus::Done);
});

it('lists the print jobs and prints a failed one again', function (): void {
    signInAs('manager');

    Livewire::test(ListPrintJobs::class)
        ->assertCanSeeTableRecords([$this->failed, $this->done])
        ->assertActionHidden(TestAction::make('print_again')->table($this->done))
        ->callAction(TestAction::make('print_again')->table($this->failed))
        ->assertNotified('Sent to the printer again.');

    expect($this->failed->fresh()->only(['status', 'last_error']))->toBe(['status' => PrintJobStatus::Queued, 'last_error' => null]);
    Queue::assertPushed(PrintDocumentJob::class, fn (PrintDocumentJob $j): bool => $j->printJobId === $this->failed->id);
});

it('is for managers and admins', function (): void {
    signInAs('manager');
    $this->get('/admin/print-jobs')->assertOk();

    signInAs('cashier');
    $this->get('/admin/print-jobs')->assertForbidden();
});

it('prints a failed job again from the POS alert, for this outlet only', function (): void {
    $terminal = Terminal::query()->where('code', 'POS-01')->sole();
    Sanctum::actingAs($terminal);
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->create(['pin' => '1234']);
    $user->assignRole('cashier');
    $user->outlets()->attach($terminal->outlet_id);
    $headers = ['X-Staff-Session' => $this->postJson('api/auth/pin', ['user_id' => $user->id, 'pin' => '1234'])->json('data.session')];
    $post = fn (PrintJob $job) => $this->postJson("api/print-jobs/{$job->id}/retry", [], [...$headers, 'Idempotency-Key' => (string) Str::ulid()]);

    $post($this->failed)->assertOk()->assertJsonPath('data.status', 'queued');
    $post($this->done)->assertUnprocessable()->assertJsonValidationErrors(['job' => 'Only a failed print can be printed again.']);

    $this->done->printer->forceFill(['outlet_id' => Outlet::factory()->create()->id])->save();
    $post($this->failed->fresh())->assertNotFound();
});
