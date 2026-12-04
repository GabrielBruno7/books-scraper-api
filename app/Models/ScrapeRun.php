<?php

namespace App\Models;

use App\Enums\ScrapeRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'status',
    'batch_id',
    'total_pages',
    'processed_pages',
    'books_created',
    'books_updated',
    'books_unchanged',
    'books_failed',
    'failed_urls',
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

    #[Scope]
    protected function inProgress(Builder $query): void
    {
        $query->whereIn('status', [ScrapeRunStatus::Pending, ScrapeRunStatus::Running]);
    }

    protected function casts(): array
    {
        return [
            'status' => ScrapeRunStatus::class,
            'failed_urls' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
