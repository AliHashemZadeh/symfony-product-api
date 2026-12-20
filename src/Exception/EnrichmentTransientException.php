<?php

namespace App\Exception;

// Deliberately a plain RuntimeException: it must NOT implement Messenger's
// RecoverableExceptionInterface, which makes Messenger retry past max_retries.
class EnrichmentTransientException extends \RuntimeException
{
}
