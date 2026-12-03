<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\CartRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: CartRepository::class)]
#[ORM\Table(name: 'cart')]
#[ORM\UniqueConstraint(name: 'uniq_cart_customer', columns: ['customer_id'])]
final class Cart
{
    public const int MAX_ITEMS = 50;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\OneToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: false, onDelete: 'CASCADE')]
    private Customer $customer;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, CartItem> */
    #[ORM\OneToMany(
        targetEntity: CartItem::class,
        mappedBy: 'cart',
        cascade: ['persist'],
        orphanRemoval: true,
    )]
    #[ORM\OrderBy(['addedAt' => 'ASC', 'id' => 'ASC'])]
    private Collection $items;

    public function __construct(Customer $customer, \DateTimeImmutable $createdAt)
    {
        $this->id = Uuid::v7();
        $this->customer = $customer;
        $this->createdAt = $createdAt;
        $this->items = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    /**
     * @return Collection<int, CartItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function contains(Uuid $articleId): bool
    {
        foreach ($this->items as $item) {
            if ($item->getArticle()->getId()->equals($articleId)) {
                return true;
            }
        }

        return false;
    }

    public function itemCount(): int
    {
        return $this->items->count();
    }

    /**
     * The business check (sold, deleted, ...) lies with the AddToCartRule; only the invariants here.
     *
     * @throws \LogicException on duplicate or reached limit
     */
    public function add(Article $article, int $priceSnapshot, \DateTimeImmutable $addedAt): CartItem
    {
        if ($this->contains($article->getId())) {
            throw new \LogicException('Die Ware ist bereits im Warenkorb.');
        }
        if ($this->itemCount() >= self::MAX_ITEMS) {
            throw new \LogicException('Der Warenkorb enthält bereits die maximale Anzahl an Positionen.');
        }

        $item = new CartItem(
            cart: $this,
            article: $article,
            priceSnapshot: $priceSnapshot,
            addedAt: $addedAt,
        );
        $this->items->add($item);

        return $item;
    }

    /** @return bool false if the item does not belong to this cart */
    public function remove(Uuid $itemId): bool
    {
        foreach ($this->items as $item) {
            if ($item->getId()->equals($itemId)) {
                $this->items->removeElement($item);

                return true;
            }
        }

        return false;
    }

    /**
     * Removes the items of the given articles (orphanRemoval); unknown articles are ignored.
     *
     * @param list<Uuid> $articleIds
     */
    public function removeArticles(array $articleIds): void
    {
        foreach ($this->items as $item) {
            foreach ($articleIds as $articleId) {
                if ($item->getArticle()->getId()->equals($articleId)) {
                    $this->items->removeElement($item);
                    break;
                }
            }
        }
    }
}
