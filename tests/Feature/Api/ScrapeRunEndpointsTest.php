<?php

namespace Tests\Feature\Api;

use App\Enums\ScrapeRunStatus;
use App\Jobs\ScrapeCataloguePage;
use App\Jobs\StartScrapeRun;
use App\Models\ScrapeRun;
use App\Scraping\Data\PageScrapeResult;
use App\Scraping\Enums\RecordOutcome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ScrapeRunEndpointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_starting_a_scrape_queues_it_and_answers_accepted(): void
    {
        $response = $this->postJson('/scrape');

        $run = ScrapeRun::sole();
        $response
            ->assertAccepted()
            ->assertHeader('Location', route('scrape-runs.show', $run))
            ->assertJsonPath('data.id', $run->id)
            ->assertJsonPath('data.status', 'pending');
        Queue::assertPushed(StartScrapeRun::class, fn (StartScrapeRun $job): bool => $job->run->is($run));
    }

    public function test_a_scrape_cannot_start_while_another_is_in_progress(): void
    {
        $running = ScrapeRun::factory()->running()->create();

        $this->postJson('/scrape')
            ->assertConflict()
            ->assertJsonPath('message', 'A scrape is already in progress.')
            ->assertJsonPath('scrape_run.id', $running->id);

        $this->assertSame(1, ScrapeRun::count());
        Queue::assertNothingPushed();
    }

    public function test_a_new_scrape_can_start_after_the_previous_one_finished(): void
    {
        ScrapeRun::factory()->create(['status' => ScrapeRunStatus::Completed]);

        $this->postJson('/scrape')->assertAccepted();

        $this->assertSame(2, ScrapeRun::count());
    }

    public function test_a_run_without_progress_for_too_long_is_abandoned_and_a_new_one_starts(): void
    {
        config(['scraper.stale_after_minutes' => 5]);
        $batch = Bus::batch([new ScrapeCataloguePage(1, 1)])->dispatch();
        $stuck = ScrapeRun::factory()->running()->create(['batch_id' => $batch->id]);
        $this->travel(6)->minutes();

        $response = $this->postJson('/scrape')->assertAccepted();

        $stuck->refresh();
        $this->assertSame(ScrapeRunStatus::Abandoned, $stuck->status);
        $this->assertSame('Abandoned after 5 minutes without progress.', $stuck->error_message);
        $this->assertNotNull($stuck->finished_at);
        $this->assertTrue(Bus::findBatch($batch->id)->cancelled());
        $this->assertNotSame($stuck->id, $response->json('data.id'));
    }

    public function test_a_pending_run_that_never_started_is_abandoned_too(): void
    {
        $neverStarted = ScrapeRun::factory()->create();
        $this->travel(config('scraper.stale_after_minutes') + 1)->minutes();

        $this->postJson('/scrape')->assertAccepted();

        $this->assertSame(ScrapeRunStatus::Abandoned, $neverStarted->fresh()->status);
    }

    public function test_a_run_with_recent_progress_still_blocks_a_new_one(): void
    {
        $running = ScrapeRun::factory()->running()->create();
        $this->travel(config('scraper.stale_after_minutes') + 1)->minutes();
        $running->registerPageResult(new PageScrapeResult([RecordOutcome::Created], []));

        $this->postJson('/scrape')->assertConflict();

        $this->assertSame(ScrapeRunStatus::Running, $running->fresh()->status);
    }

    public function test_it_shows_the_status_and_progress_of_a_scrape(): void
    {
        $run = ScrapeRun::factory()->running()->create([
            'total_pages' => 50,
            'processed_pages' => 20,
            'books_created' => 390,
            'books_failed' => 1,
        ]);
        $run->failures()->create(['url' => 'https://books.toscrape.com/broken', 'reason' => 'HTTP status 500']);

        $this->getJson("/scrape/{$run->id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'running')
            ->assertJsonPath('data.progress', ['total_pages' => 50, 'processed_pages' => 20, 'percentage' => 40])
            ->assertJsonPath('data.books.created', 390)
            ->assertJsonPath('data.books.failed', 1)
            ->assertJsonPath('data.failures.0.url', 'https://books.toscrape.com/broken');
    }

    public function test_an_unknown_scrape_is_not_found(): void
    {
        $this->getJson('/scrape/999')->assertNotFound();
    }
}
