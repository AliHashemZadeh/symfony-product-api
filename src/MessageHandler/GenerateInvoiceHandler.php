<?php

namespace App\MessageHandler;

use App\Message\GenerateInvoice;
use App\Service\InvoiceService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class GenerateInvoiceHandler
{
    public function __construct(
        private InvoiceService  $invoiceService,
        private LoggerInterface $logger
    )
    {
    }

    public function __invoke(GenerateInvoice $generateInvoice): void
    {
        $data = [
            'orderId' => $generateInvoice->getOrderId(),
            'totalAmount' => $generateInvoice->getTotalAmount(),
            'taxAmount' => $generateInvoice->getTaxAmount(),
        ];

        try {
            $this->invoiceService->createInvoice($data);
        } catch (UniqueConstraintViolationException $exception) {
            $this->logger->info('Duplicate GenerateInvoice message ignored, invoice already exists for order.', [
                'orderId' => $generateInvoice->getOrderId(),
            ]);
        }
    }
}
