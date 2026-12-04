<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Throwable;

final class CataloguePageFailed
{
    use Dispatchable;

    public function __construct(
        public readonly int $page,
        public readonly Throwable $reason,
    ) {}
}
