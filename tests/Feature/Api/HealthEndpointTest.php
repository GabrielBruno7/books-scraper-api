<?php

namespace Tests\Feature\Api;

use App\Enums\ScrapeRunStatus;
use App\Health\HealthCheck;
use App\Models\ScrapeRun;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class HealthEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reports_database_queue_and_last_scrape(): void
    {
        $run = ScrapeRun::factory()->create(['status' => ScrapeRunStatus::Completed, 'finished_at' => now()]);
        DB::table('failed_jobs')->insert([
            'uuid' => 'a-failed-job',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'boom',
        ]);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('database', 'ok')
            ->assertJsonPath('queue', ['pending_jobs' => 0, 'failed_jobs' => 1])
            ->assertJsonPath('last_scrape_run.id', $run->id)
            ->assertJsonPath('last_scrape_run.status', 'completed');
    }

    public function test_it_has_no_last_scrape_before_the_first_one(): void
    {
        $this->getJson('/health')->assertOk()->assertJsonPath('last_scrape_run', null);
    }

    public function test_it_answers_service_unavailable_when_the_database_is_down(): void
    {
        $unreachableDatabase = Mockery::mock(ConnectionInterface::class);
        $unreachableDatabase->shouldReceive('table')->andThrow(new RuntimeException('Connection refused'));
        $this->app->instance(HealthCheck::class, new HealthCheck($unreachableDatabase));

        $this->getJson('/health')
            ->assertServiceUnavailable()
            ->assertJsonPath('database', 'unreachable');
    }
}
