<?php

namespace App\Events;

use App\Models\Service;
use Illuminate\Foundation\Events\Dispatchable;

class ServiceCreated
{
    use Dispatchable;

    public function __construct(public Service $service) {}
}
