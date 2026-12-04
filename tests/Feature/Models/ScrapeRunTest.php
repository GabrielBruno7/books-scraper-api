<?php

namespace Tests\Feature\Models;

use App\Enums\ScrapeRunStatus;
use App\Models\ScrapeRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScrapeRunTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_run_starts_as_pending(): void
    {
        $run = ScrapeRun::create();

        $this->assertSame(ScrapeRunStatus::Pending, $run->fresh()->status);
    }

    public function test_in_progress_only_includes_pending_and_running_runs(): void
    {
        $pending = ScrapeRun::factory()->create();
        $running = ScrapeRun::factory()->running()->create();
        ScrapeRun::factory()->create(['status' => ScrapeRunStatus::Completed]);
        ScrapeRun::factory()->create(['status' => ScrapeRunStatus::Failed]);

        $this->assertEqualsCanonicalizing(
            [$pending->id, $running->id],
            ScrapeRun::inProgress()->pluck('id')->all(),
        );
    }
}
