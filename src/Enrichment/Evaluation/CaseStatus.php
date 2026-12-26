<?php

namespace App\Enrichment\Evaluation;

enum CaseStatus: string
{
    case Scored = 'scored';
    case InvalidOutput = 'invalid output';
    case NotScored = 'not scored';
}
