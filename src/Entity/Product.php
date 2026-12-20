<?php

namespace App\Entity;

use App\Repository\ProductRepository;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProductRepository::class)]
class Product
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column]
    private ?int $price = null;

    #[ORM\Column]
    private ?int $stock = null;

    #[ORM\Column(type: Types::TEXT)]
    private ?string $description = null;

    #[ORM\Column(name: 'image_key', length: 255, nullable: true)]
    private ?string $imageKey = null;

    // AI-generated fields. Read-only from the API; written only by the enrichment
    // handler through a conditional DBAL UPDATE, never through the ORM.
    #[ORM\Column(name: 'ai_description', type: Types::TEXT, nullable: true)]
    private ?string $aiDescription = null;

    #[ORM\Column(name: 'ai_category', length: 40, nullable: true)]
    private ?string $aiCategory = null;

    /** @var list<string>|null */
    #[ORM\Column(name: 'ai_tags', type: Types::JSON, nullable: true)]
    private ?array $aiTags = null;

    #[ORM\Column(name: 'enriched_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?DateTimeImmutable $enrichedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getPrice(): ?int
    {
        return $this->price;
    }

    public function setPrice(int $price): static
    {
        $this->price = $price;

        return $this;
    }

    public function getStock(): ?int
    {
        return $this->stock;
    }

    public function setStock(int $stock): static
    {
        $this->stock = $stock;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getImageKey(): ?string
    {
        return $this->imageKey;
    }

    public function setImageKey(?string $imageKey): static
    {
        $this->imageKey = $imageKey;

        return $this;
    }

    public function getAiDescription(): ?string
    {
        return $this->aiDescription;
    }

    public function getAiCategory(): ?string
    {
        return $this->aiCategory;
    }

    /**
     * @return list<string>|null
     */
    public function getAiTags(): ?array
    {
        return $this->aiTags;
    }

    public function getEnrichedAt(): ?DateTimeImmutable
    {
        return $this->enrichedAt;
    }
}
