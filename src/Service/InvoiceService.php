<?php

namespace App\Service;

use App\Entity\Invoice;
use App\Repository\InvoiceRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

class InvoiceService
{
    public function __construct(
        private readonly InvoiceRepository      $invoiceRepository,
        private readonly EntityManagerInterface $entityManager,
    )
    {
    }

    /**
     * @return Invoice[]
     */
    public function getAllInvoices(): array
    {
        return $this->invoiceRepository->findAll();
    }

    public function getInvoiceById(int $id): ?Invoice
    {
        return $this->invoiceRepository->find($id);
    }

    /**
     * @param array{orderId: int, totalAmount: string, taxAmount: string} $data
     */
    public function createInvoice(array $data): Invoice
    {
        $invoice = new Invoice();
        $invoice->setOrderId($data['orderId']);
        $invoice->setTotalAmount($data['totalAmount']);
        $invoice->setTaxAmount($data['taxAmount']);
        $invoice->setCreatedAt(new DateTimeImmutable());

        $this->entityManager->persist($invoice);

        $this->entityManager->flush();

        return $invoice;
    }

    public function deleteInvoice(Invoice $invoice): void
    {
        $this->entityManager->remove($invoice);
        $this->entityManager->flush();
    }
}
