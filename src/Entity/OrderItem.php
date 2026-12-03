<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'order_item')]
#[ORM\UniqueConstraint(name: 'uniq_order_item_order_article', columns: ['order_id', 'article_id'])]
#[ORM\Index(name: 'idx_order_item_article', columns: ['article_id'])]
final class OrderItem
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Order::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'order_id', nullable: false, onDelete: 'CASCADE')]
    private Order $order;

    #[ORM\ManyToOne(targetEntity: Article::class)]
    #[ORM\JoinColumn(name: 'article_id', nullable: false)]
    private Article $article;

    /** Order price in cents (current article price at order start). */
    #[ORM\Column]
    private int $price;

    /** Price snapshot from the cart in cents, only to display deviations. */
    #[ORM\Column]
    private int $cartPrice;

    public function __construct(Order $order, Article $article, int $price, int $cartPrice)
    {
        $this->id = Uuid::v7();
        $this->order = $order;
        $this->article = $article;
        $this->price = $price;
        $this->cartPrice = $cartPrice;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOrder(): Order
    {
        return $this->order;
    }

    public function getArticle(): Article
    {
        return $this->article;
    }

    public function getPrice(): int
    {
        return $this->price;
    }

    public function getCartPrice(): int
    {
        return $this->cartPrice;
    }
}
