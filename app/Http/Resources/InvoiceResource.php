<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->displayNumber(),
            'user_id' => $this->user_id,
            'order_id' => $this->order_id,
            'service_id' => $this->service_id,
            'type' => $this->type,
            'status' => $this->status,
            'subtotal' => $this->subtotal,
            'setup_fee' => $this->setup_fee,
            'discount' => $this->discount,
            'tax' => $this->tax,
            'total' => $this->total,
            'currency' => $this->currency,
            'coupon_id' => $this->coupon_id,
            'due_date' => $this->due_date,
            'paid_at' => $this->paid_at,
            'gateway' => $this->gateway,
            'gateway_ref' => $this->gateway_ref,
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
