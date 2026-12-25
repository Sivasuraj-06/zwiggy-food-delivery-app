<?php

namespace App\Console\Commands;

use App\Services\Payments\PaymentReconciler;
use Illuminate\Console\Command;

class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile';

    protected $description = 'Ask the payment provider about pending payments and repair orders whose webhook was lost.';

    public function handle(PaymentReconciler $reconciler): int
    {
        $s = $reconciler->run();

        $this->info("Checked {$s['checked']}, recovered {$s['recovered']}, failed {$s['failed']}, unreachable {$s['unreachable']}, refunds re-requested {$s['refunds_requeued']}.");

        return self::SUCCESS;
    }
}
