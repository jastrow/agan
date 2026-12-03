<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'cart_item')]
#[ORM\UniqueConstraint(name: 'uniq_cart_item_cart_article', columns: ['cart_id', 'article_id'])]
#[ORM\Index(name: 'idx_cart_item_article', columns: ['article_id'])]
final class CartItem
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Cart::class, inversedBy: 'items')]
    #[ORM\JoinColumn(name: 'cart_id', nullable: false, onDelete: 'CASCADE')]
    private Cart $cart;

    #[ORM\ManyToOne(targetEntity: Article::class)]
    #[ORM\JoinColumn(name: 'article_id', nullable: false)]
    private Article $article;

    /** Price of the article in cents at the time of adding. */
    #[ORM\Column]
    private int $priceSnapshot;

    #[ORM\Column]
    private \DateTimeImmutable $addedAt;

    /** Create only via Cart::add() so that the invariants of the cart apply. */
    public function __construct(
        Cart $cart,
        Article $article,
        int $priceSnapshot,
        \DateTimeImmutable $addedAt,
    ) {
        $this->id = Uuid::v7();
        $this->cart = $cart;
        $this->article = $article;
        $this->priceSnapshot = $priceSnapshot;
        $this->addedAt = $addedAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getArticle(): Article
    {
        return $this->article;
    }

    public function getPriceSnapshot(): int
    {
        return $this->priceSnapshot;
    }

    public function getAddedAt(): \DateTimeImmutable
    {
        return $this->addedAt;
    }
}
