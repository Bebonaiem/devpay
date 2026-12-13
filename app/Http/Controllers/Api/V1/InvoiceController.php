<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    /** The human whose data is being acted on (client tokens act for their owner). */
    protected function actingUser(Request $request): User
    {
        $actor = $request->user();

        return $actor instanceof OAuthClient ? $actor->user : $actor;
    }

    public function index(Request $request)
    {
        abort_unless($request->user()->tokenCan('invoices:read'), 403);

        return InvoiceResource::collection(
            $this->actingUser($request)->invoices()->latest()->paginate(20)
        );
    }

    public function show(Request $request, Invoice $invoice)
    {
        abort_unless($request->user()->tokenCan('invoices:read'), 403);
        abort_unless($invoice->user_id === $this->actingUser($request)->id, 403);

        return new InvoiceResource($invoice->load('payments'));
    }
}
