<?php

namespace App\Exception;

// Deliberately a plain RuntimeException: it must NOT implement Messenger's
// UnrecoverableExceptionInterface. The handler wraps it in
// UnrecoverableMessageHandlingException so the domain stays free of Messenger.
class EnrichmentPermanentException extends \RuntimeException
{
}
