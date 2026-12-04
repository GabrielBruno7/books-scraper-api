<?php

namespace App\Events;

use App\Models\ScrapeRun;
use Illuminate\Foundation\Events\Dispatchable;

final class ScrapeRunFinished
{
    use Dispatchable;

    public function __construct(public readonly ScrapeRun $run) {}
}
