<?php

namespace App\Models;

use App\Enums\ScrapeRunStatus;
use App\Events\ScrapeRunFinished;
use App\Events\ScrapeRunStarted;
use App\Scraping\Data\PageScrapeResult;
use App\Scraping\Enums\RecordOutcome;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

#[Fillable([
    'status',
    'batch_id',
    'total_pages',
    'processed_pages',
    'books_created',
    'books_updated',
    'books_unchanged',
    'books_failed',
    'error_message',
    'started_at',
    'finished_at',
])]
class ScrapeRun extends Model
{
    use HasFactory;

    protected $attributes = [
        'status' => ScrapeRunStatus::Pending->value,
    ];

    public function failures(): HasMany
    {
        return $this->hasMany(ScrapeFailure::class);
    }

    public function markAsRunning(int $totalPages): void
    {
        $this->update([
            'status' => ScrapeRunStatus::Running,
            'total_pages' => $totalPages,
            'started_at' => now(),
        ]);

        ScrapeRunStarted::dispatch($this);
    }

    public function registerPageResult(PageScrapeResult $result): void
    {
        DB::transaction(function () use ($result): void {
            $this->recordFailures($result->failureReasonByUrl);

            $this->incrementEach([
                'processed_pages' => 1,
                'books_created' => $result->count(RecordOutcome::Created),
                'books_updated' => $result->count(RecordOutcome::Updated),
                'books_unchanged' => $result->count(RecordOutcome::Unchanged),
                'books_failed' => $result->failureCount(),
            ]);
        });
    }

    public function registerFailedPage(string $url, string $reason): void
    {
        DB::transaction(function () use ($url, $reason): void {
            $this->recordFailures([$url => $reason]);
            $this->increment('processed_pages');
        });
    }

    public function finish(): void
    {
        $this->refresh();

        if ($this->status !== ScrapeRunStatus::Running) {
            return;
        }

        $this->update([
            'status' => $this->finalStatus(),
            'finished_at' => now(),
        ]);

        ScrapeRunFinished::dispatch($this);
    }

    public function markAsFailed(string $reason): void
    {
        $this->update([
            'status' => ScrapeRunStatus::Failed,
            'error_message' => $reason,
            'finished_at' => now(),
        ]);

        ScrapeRunFinished::dispatch($this);
    }

    public function isStale(int $staleAfterMinutes): bool
    {
        return $this->status->isInProgress()
            && $this->updated_at->lte(now()->subMinutes($staleAfterMinutes));
    }

    public function abandon(int $staleAfterMinutes): void
    {
        if ($this->batch_id) {
            Bus::findBatch($this->batch_id)?->cancel();
        }

        $this->update([
            'status' => ScrapeRunStatus::Abandoned,
            'error_message' => sprintf('Abandoned after %d %s without progress.', $staleAfterMinutes, Str::plural('minute', $staleAfterMinutes)),
            'finished_at' => now(),
        ]);

        ScrapeRunFinished::dispatch($this);
    }

    public function booksRecorded(): int
    {
        return $this->books_created + $this->books_updated + $this->books_unchanged;
    }

    public function progressPercentage(): int
    {
        if (! $this->total_pages) {
            return 0;
        }

        return intdiv($this->processed_pages * 100, $this->total_pages);
    }

    public function durationInSeconds(): ?int
    {
        if (! $this->started_at) {
            return null;
        }

        return (int) $this->started_at->diffInSeconds($this->finished_at ?? now());
    }

    #[Scope]
    protected function inProgress(Builder $query): void
    {
        $query->whereIn('status', [ScrapeRunStatus::Pending, ScrapeRunStatus::Running]);
    }

    protected function casts(): array
    {
        return [
            'status' => ScrapeRunStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    private function recordFailures(array $reasonByUrl): void
    {
        foreach ($reasonByUrl as $url => $reason) {
            $this->failures()->create(['url' => $url, 'reason' => $reason]);
        }
    }

    private function finalStatus(): ScrapeRunStatus
    {
        return match (true) {
            $this->failures()->doesntExist() => ScrapeRunStatus::Completed,
            $this->booksRecorded() === 0 => ScrapeRunStatus::Failed,
            default => ScrapeRunStatus::CompletedWithErrors,
        };
    }
}
