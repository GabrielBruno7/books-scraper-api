<?php

namespace App\Scraping\Enums;

enum RecordOutcome
{
    case Created;
    case Updated;
    case Unchanged;
}
