<?php

namespace App\Tests\Functional;

use App\Message\GenerateInvoice;
use App\MessageHandler\GenerateInvoiceHandler;
use App\Repository\InvoiceRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class GenerateInvoiceHandlerTest extends KernelTestCase
{
    public function testHandlerIsIdempotentForDuplicateOrderId(): void
    {
        self::bootKernel();

        $handler = self::getContainer()->get(GenerateInvoiceHandler::class);

        /** @var InvoiceRepository $invoiceRepository */
        $invoiceRepository = self::getContainer()->get(InvoiceRepository::class);

        $orderId = 999999999;

        $existing = $invoiceRepository->findOneBy(['orderId' => $orderId]);

        if ($existing !== null) {
            self::getContainer()->get('doctrine.orm.entity_manager')->remove($existing);
            self::getContainer()->get('doctrine.orm.entity_manager')->flush();
        }

        $message = new GenerateInvoice($orderId, '108.90', '18.90');

        $handler($message);

        $invoicesAfterFirstCall = $invoiceRepository->findBy(['orderId' => $orderId]);
        $this->assertCount(1, $invoicesAfterFirstCall, 'Expected exactly one invoice after the first call.');

        $handler($message);

        self::getContainer()->get('doctrine')->resetManager();
        $invoiceRepository = self::getContainer()->get(InvoiceRepository::class);

        $invoicesAfterSecondCall = $invoiceRepository->findBy(['orderId' => $orderId]);
        $this->assertCount(
            1,
            $invoicesAfterSecondCall,
            'Expected still exactly one invoice after a duplicate call — idempotency guard failed.'
        );

        self::getContainer()->get('doctrine.orm.entity_manager')->remove($invoicesAfterSecondCall[0]);
        self::getContainer()->get('doctrine.orm.entity_manager')->flush();
    }
}
