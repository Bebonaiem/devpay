<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $properties = (array) ($this->properties ?? []);
        $connection = array_intersect_key($properties, array_flip([
            'connection', 'ip', 'port', 'server_name', 'ptero_identifier',
        ]));

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'product_id' => $this->product_id,
            'order_item_id' => $this->order_item_id,
            'coupon_id' => $this->coupon_id,
            'cycle' => $this->cycle,
            'status' => $this->status,
            'server_type' => $this->server_type,
            'ptero_server_id' => $this->ptero_server_id,
            'ptero_user_id' => $this->ptero_user_id,
            'connection' => $connection,
            'product' => new ProductSummaryResource($this->whenLoaded('product')),
            'expires_at' => $this->expires_at,
            'suspended_at' => $this->suspended_at,
            'terminated_at' => $this->terminated_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
