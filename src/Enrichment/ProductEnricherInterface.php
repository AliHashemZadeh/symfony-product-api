<?php

namespace App\Enrichment;

use App\Exception\EnrichmentPermanentException;
use App\Exception\EnrichmentTransientException;

interface ProductEnricherInterface
{
    /**
     * @throws EnrichmentTransientException retry later (429, 5xx, 529, timeouts, network)
     * @throws EnrichmentPermanentException do not retry (401/403/400/404/413, invalid output, not configured)
     */
    public function enrich(EnrichmentInput $input): EnrichmentResult;
}
