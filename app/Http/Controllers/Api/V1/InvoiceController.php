<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->tokenCan('invoices:read'), 403);

        return $request->user()->invoices()->latest()->paginate(20);
    }

    public function show(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->tokenCan('invoices:read'), 403);
        abort_unless($invoice->user_id === $request->user()->id, 403);

        return $invoice->load('payments');
    }
}
