<?php

declare(strict_types=1);

namespace App\Entity;

use App\Order\OrderStatus;
use App\Repository\OrderRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** No personal data: assignment only via the optional customer (guests order without an account). */
#[ORM\Entity(repositoryClass: OrderRepository::class)]
#[ORM\Table(name: 'orders')]
#[ORM\Index(name: 'idx_orders_customer_status', columns: ['customer_id', 'status'])]
final class Order
{
    /** Duration of the ordering process and reservation (ISO 8601 interval). */
    public const string RESERVATION_DURATION = 'PT60M';
    public const int MAX_ITEMS = Cart::MAX_ITEMS;

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /** No onDelete: customers are only soft-deleted, completed orders are kept. */
    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', nullable: true)]
    private ?Customer $customer;

    #[ORM\Column(length: 20, enumType: OrderStatus::class)]
    private OrderStatus $status = OrderStatus::InProgress;

    /** Sum of the order prices in cents. */
    #[ORM\Column]
    private int $total = 0;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    /** @var Collection<int, OrderItem> */
    #[ORM\OneToMany(targetEntity: OrderItem::class, mappedBy: 'order', cascade: ['persist'])]
    private Collection $items;

    public function __construct(?Customer $customer, \DateTimeImmutable $now)
    {
        $now = self::truncateToSeconds($now);

        $this->id = Uuid::v7();
        $this->customer = $customer;
        $this->createdAt = $now;
        $this->expiresAt = $now->add(new \DateInterval(self::RESERVATION_DURATION));
        $this->items = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function getStatus(): OrderStatus
    {
        return $this->status;
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    /**
     * @return Collection<int, OrderItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    /**
     * The business check of the article (sold, reserved, ...) lies with the service; only the invariants here.
     *
     * @throws \LogicException on duplicate or reached limit
     */
    public function addItem(Article $article, int $price, int $cartPrice): OrderItem
    {
        foreach ($this->items as $item) {
            if ($item->getArticle()->getId()->equals($article->getId())) {
                throw new \LogicException('Die Ware ist bereits in der Bestellung.');
            }
        }
        if ($this->items->count() >= self::MAX_ITEMS) {
            throw new \LogicException('Die Bestellung enthält bereits die maximale Anzahl an Positionen.');
        }

        $item = new OrderItem(order: $this, article: $article, price: $price, cartPrice: $cartPrice);
        $this->items->add($item);
        $this->total += $price;

        return $item;
    }

    /**
     * The check for expiry and the selling of the articles lie with the service.
     *
     * @throws \LogicException if the order is no longer `in_bestellung`
     */
    public function complete(\DateTimeImmutable $now): void
    {
        $this->finish(newStatus: OrderStatus::Completed, now: $now);
    }

    /**
     * Releases the reservations of its own articles; foreign reservations stay untouched.
     *
     * @throws \LogicException if the order is no longer `in_bestellung`
     */
    public function cancel(\DateTimeImmutable $now): void
    {
        $this->finish(newStatus: OrderStatus::Canceled, now: $now);

        foreach ($this->items as $item) {
            $item->getArticle()->release($this);
        }
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt <= $now;
    }

    private function finish(OrderStatus $newStatus, \DateTimeImmutable $now): void
    {
        if ($this->status !== OrderStatus::InProgress) {
            throw new \LogicException('Nur eine laufende Bestellung kann beendet werden.');
        }

        $this->status = $newStatus;
        $this->completedAt = self::truncateToSeconds($now);
    }

    /** The columns are TIMESTAMP(0); PostgreSQL would otherwise round and entity and DB would drift apart. */
    private static function truncateToSeconds(\DateTimeImmutable $dateTime): \DateTimeImmutable
    {
        return $dateTime->setTimestamp($dateTime->getTimestamp());
    }
}
