<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Storage;

class InvoiceService
{
    public function render(Order $order): string
    {
        $order->loadMissing(['items', 'restaurant', 'user']);

        return view('invoices.order', ['order' => $order])->render();
    }

    /** Persist the invoice (used by the queued GenerateInvoice job). Returns the storage path. */
    public function store(int $orderId): string
    {
        $order = Order::findOrFail($orderId);
        $path = 'invoices/'.$order->reference.'.html';
        Storage::disk('local')->put($path, $this->render($order));

        return $path;
    }
}
