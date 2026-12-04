<?php

namespace Tests\Feature\Models;

use App\Enums\ScrapeRunStatus;
use App\Jobs\StartScrapeRun;
use App\Models\ScrapeRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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

    public function test_finishing_does_not_overwrite_an_abandoned_run(): void
    {
        $run = ScrapeRun::factory()->running()->create();
        $run->abandon(5);

        $run->finish();

        $this->assertSame(ScrapeRunStatus::Abandoned, $run->fresh()->status);
    }

    public function test_an_abandoned_run_is_not_started_when_its_job_finally_runs(): void
    {
        Http::fake();
        $run = ScrapeRun::factory()->create();
        $run->abandon(5);

        StartScrapeRun::dispatchSync($run);

        $this->assertSame(ScrapeRunStatus::Abandoned, $run->fresh()->status);
        Http::assertNothingSent();
    }
}
