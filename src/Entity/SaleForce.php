<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * One member of the sales network (a "BDE"): sales force, managers, directors.
 * Same columns as the original app's sales_force table, minus the ones the list/details screens never show.
 */
#[ORM\Entity]
#[ORM\Table(name: 'sales_force')]
class SaleForce
{
    public const TYPE_SALESFORCE = 1;
    public const TYPE_SALESFORCE_MANAGER = 2;
    public const TYPE_RM = 3;
    public const TYPE_BUSINESS_DEV_MANAGER = 4;
    public const TYPE_SALES_DIRECTOR = 5;

    public const TYPE_LABELS = [
        self::TYPE_SALESFORCE => 'Sales Force',
        self::TYPE_SALESFORCE_MANAGER => 'Sales Force Manager',
        self::TYPE_RM => 'Regional Manager',
        self::TYPE_BUSINESS_DEV_MANAGER => 'Business Development Manager',
        self::TYPE_SALES_DIRECTOR => 'Sales Director',
    ];

    /** The role every type gets automatically when saved. */
    public const ROLE_BY_TYPE = [
        self::TYPE_SALESFORCE => 'ROLE_BDE',
        self::TYPE_SALESFORCE_MANAGER => 'ROLE_ARM',
        self::TYPE_RM => 'ROLE_RM',
        self::TYPE_BUSINESS_DEV_MANAGER => 'ROLE_BDM',
        self::TYPE_SALES_DIRECTOR => 'ROLE_SD',
    ];

    /** The extra roles a user can tick on the details screen. */
    public const ADDITIONAL_ROLES = [
        'ROLE_BDE' => 'BDE',
        'ROLE_AFTERSALES' => 'After Sales',
        'ROLE_ARM' => 'ARM',
        'ROLE_ASM' => 'ASM',
        'ROLE_TELESALES' => 'Tele Sales',
        'ROLE_STUDENTS' => 'Students',
        'ROLE_KAM' => 'KAM',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 255)]
    public string $name = '';

    #[ORM\Column(length: 255, unique: true)]
    public string $email = '';

    #[ORM\Column(length: 255, nullable: true)]
    public ?string $phone = null;

    #[ORM\Column]
    public int $type = self::TYPE_SALESFORCE;

    /** The direct manager (the original app calls it "regionalManager" whatever the level). */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true)]
    public ?SaleForce $manager = null;

    #[ORM\Column]
    public bool $isActive = true;

    #[ORM\Column(nullable: true, unique: true)]
    public ?string $navisionCode = null;

    /** Stored in bani (1/100 lei), like the original app. */
    #[ORM\Column(nullable: true)]
    public ?int $limitaColectare = null;

    #[ORM\Column(nullable: true)]
    public ?string $marcaAngajat = null;

    #[ORM\Column(type: 'json')]
    public array $roles = [];

    /** Set by the /demo page whenever it changes a row, so other open windows can highlight it. */
    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $updatedAt = null;

    /** True for a few seconds after a change. The /demo page flashes such rows. */
    public function isChangedRecently(): bool
    {
        return $this->updatedAt !== null && $this->updatedAt > new \DateTimeImmutable('-4 seconds');
    }

    public function getTypeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? '-';
    }
}
