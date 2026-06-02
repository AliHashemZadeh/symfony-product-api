<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class OldProductController extends AbstractController
{
    #[Route('/old-products', name: 'products', methods: ['GET'])]
    public function index(): Response
    {
        return $this->json([
            ['id' => 1, 'name' => 'Laptop', 'price' => 1200],
            ['id' => 2, 'name' => 'Phone', 'price' => 800],
        ]);
    }

    #[Route('/old-products/{id}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        $products = [
            1 => ['id' => 1, 'name' => 'Laptop', 'price' => 1200],
            2 => ['id' => 2, 'name' => 'Phone', 'price' => 800],
        ];

        if (!isset($products[$id])) {
            return $this->json(['error' => 'Not found'], 404);
        }

        return $this->json($products[$id]);
    }
}
