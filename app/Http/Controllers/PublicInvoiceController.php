<?php

namespace App\Http\Controllers;

use App\Services\Billing;
use Illuminate\Support\Facades\DB;

/** Read-only public invoice/receipt page, opened from WhatsApp links. */
class PublicInvoiceController extends Controller
{
    public function show(string $number, \Illuminate\Http\Request $request)
    {
        $inv = DB::table('invoices')->where('number', $number)->first();
        abort_unless($inv, 404);
        $billing = app(Billing::class);
        abort_unless(hash_equals($billing->invoiceToken($inv), (string) $request->query('t')), 404);
        abort_if($inv->status === 'void', 404);

        $view = $billing->invoiceView($inv);
        return view('invoice.show', [
            'inv' => $view,
            'business' => $this->hx()->business(),
            'methods' => $billing->methods(),
        ]);
    }

    private function hx(): \App\Services\HxDemo
    {
        return app(\App\Services\HxDemo::class);
    }
}
