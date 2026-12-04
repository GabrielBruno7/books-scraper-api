<?php

namespace App\Enums;

enum ScrapeRunStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Completed = 'completed';
    case CompletedWithErrors = 'completed_with_errors';
    case Failed = 'failed';
    case Abandoned = 'abandoned';

    public function isInProgress(): bool
    {
        return in_array($this, [self::Pending, self::Running], true);
    }
}
