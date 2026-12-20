<?php

namespace App\Exception;

// Unparseable or invalid model output, truncation (max_tokens) or a refusal.
class InvalidEnrichmentOutputException extends EnrichmentPermanentException
{
}
