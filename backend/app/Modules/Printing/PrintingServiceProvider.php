<?php

namespace App\Modules\Printing;

use App\Modules\Billing\Events\AdvancePrintRequested;
use App\Modules\Billing\Events\BillPrinted;
use App\Modules\Billing\Events\CashDrawerOpened;
use App\Modules\Billing\Events\ReceiptIssued;
use App\Modules\Billing\Events\ShiftReportPrinted;
use App\Modules\Kitchen\Events\TicketsReprinted;
use App\Modules\Kitchen\Events\TicketsSent;
use App\Modules\Printing\Listeners\QueueBillingPrints;
use App\Modules\Printing\Listeners\QueueTicketPrints;
use App\Modules\Printing\Models\PrintJob;
use App\Modules\Printing\Policies\PrintJobPolicy;
use App\Modules\Printing\Transport\EscposTransport;
use App\Modules\Printing\Transport\PrinterTransport;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/** Printing (F5): queued ESC/POS print jobs for tickets (F5), bills, receipts and the cash drawer (F10), advance receipts (F8); reports later. */
final class PrintingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PrinterTransport::class, EscposTransport::class);
    }

    public function boot(): void
    {
        Gate::policy(PrintJob::class, PrintJobPolicy::class);
        Event::listen(TicketsSent::class, [QueueTicketPrints::class, 'sent']);
        Event::listen(TicketsReprinted::class, [QueueTicketPrints::class, 'reprinted']);
        Event::listen(BillPrinted::class, [QueueBillingPrints::class, 'bill']);
        Event::listen(ReceiptIssued::class, [QueueBillingPrints::class, 'receipt']);
        Event::listen(AdvancePrintRequested::class, [QueueBillingPrints::class, 'advance']);
        Event::listen(ShiftReportPrinted::class, [QueueBillingPrints::class, 'shiftReport']);
        Event::listen(CashDrawerOpened::class, [QueueBillingPrints::class, 'drawer']);
    }
}
