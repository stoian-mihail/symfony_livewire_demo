<?php

namespace App\Live\Bde;

use App\Entity\SaleForce;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * "Detalii BDE": create or edit one member of the sales network.
 *
 * Changing "Rol" re-renders the form on the server, which recomputes which managers
 * can be picked and which additional roles are offered. In the original app this took two AJAX
 * endpoints (/bde/getmanagers, /bde/getrolesbytype) and a jQuery file.
 *
 * Extends AbstractController only to get addFlash() and redirectToRoute().
 */
#[AsLiveComponent(template: 'components/bde/live/BdeDetailsLiveComponent.html.twig')]
class BdeDetailsLiveComponent extends AbstractController
{
    use DefaultActionTrait;

    /** Null when adding a new BDE. Not writable: the browser cannot switch which record is edited. */
    #[LiveProp]
    public ?int $id = null;

    #[LiveProp(writable: true)]
    public string $name = '';

    #[LiveProp(writable: true)]
    public string $email = '';

    #[LiveProp(writable: true)]
    public string $phone = '';

    // onUpdated: run onTypeUpdated() whenever the browser changes this value.
    #[LiveProp(writable: true, onUpdated: 'onTypeUpdated')]
    public ?int $type = null;

    #[LiveProp(writable: true)]
    public ?int $managerId = null;

    /** In lei, as typed. Saved in bani. */
    #[LiveProp(writable: true)]
    public string $limitaColectare = '';

    #[LiveProp(writable: true)]
    public string $marcaAngajat = '';

    #[LiveProp(writable: true)]
    public bool $isActive = false;

    /** @var string[] the ticked additional roles */
    #[LiveProp(writable: true)]
    public array $roles = [];

    /** @var string[] validation messages from the last save attempt */
    public array $errors = [];

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /** Runs once, when the page first renders the component with {id: ...}. */
    public function mount(?int $id = null): void
    {
        if ($id === null) {
            return;
        }

        $bde = $this->entityManager->find(SaleForce::class, $id);
        if ($bde === null) {
            throw $this->createNotFoundException();
        }

        $this->id = $bde->id;
        $this->name = $bde->name;
        $this->email = $bde->email;
        $this->phone = (string) $bde->phone;
        $this->type = $bde->type;
        $this->managerId = $bde->manager?->id;
        $this->limitaColectare = $bde->limitaColectare === null ? '' : number_format($bde->limitaColectare / 100, 2, '.', '');
        $this->marcaAngajat = (string) $bde->marcaAngajat;
        $this->isActive = $bde->isActive;
        $this->roles = array_values(array_intersect($bde->roles, array_keys(SaleForce::ADDITIONAL_ROLES)));
    }

    /**
     * Who can be the manager, depending on the selected type.
     *
     * @return SaleForce[]
     */
    public function getManagerChoices(): array
    {
        $managerTypes = match ($this->type) {
            SaleForce::TYPE_SALESFORCE => [SaleForce::TYPE_RM, SaleForce::TYPE_SALESFORCE_MANAGER],
            SaleForce::TYPE_SALESFORCE_MANAGER => [SaleForce::TYPE_RM],
            SaleForce::TYPE_RM => [SaleForce::TYPE_BUSINESS_DEV_MANAGER],
            SaleForce::TYPE_BUSINESS_DEV_MANAGER => [SaleForce::TYPE_SALES_DIRECTOR],
            default => [],
        };

        if ($managerTypes === []) {
            return [];
        }

        return $this->entityManager->createQueryBuilder()
            ->select('s')
            ->from(SaleForce::class, 's')
            ->andWhere('s.type IN (:types)')
            ->andWhere('s.isActive = true')
            ->setParameter('types', $managerTypes)
            ->orderBy('s.type')
            ->addOrderBy('s.name')
            ->getQuery()
            ->getResult();
    }

    /**
     * Which additional roles can be ticked, depending on the selected type.
     *
     * @return array<string, string> role => label
     */
    public function getRoleChoices(): array
    {
        $roles = SaleForce::ADDITIONAL_ROLES;

        if ($this->type === SaleForce::TYPE_SALESFORCE_MANAGER) {
            unset($roles['ROLE_BDE'], $roles['ROLE_AFTERSALES'], $roles['ROLE_STUDENTS'], $roles['ROLE_TELESALES']);
        } elseif (in_array($this->type, [SaleForce::TYPE_RM, SaleForce::TYPE_BUSINESS_DEV_MANAGER, SaleForce::TYPE_SALES_DIRECTOR], true)) {
            unset($roles['ROLE_BDE'], $roles['ROLE_STUDENTS'], $roles['ROLE_ARM'], $roles['ROLE_ASM']);
        } else {
            // Sales Force, or no type chosen yet
            unset($roles['ROLE_ARM'], $roles['ROLE_ASM']);
        }

        return $roles;
    }

    /** When the type changes, drop a manager or roles that are no longer allowed. */
    public function onTypeUpdated(): void
    {
        $managerIds = array_map(fn (SaleForce $manager) => $manager->id, $this->getManagerChoices());
        if (!in_array($this->managerId, $managerIds, true)) {
            // the original app's dropdown has no empty option, so the browser picks the first manager
            $this->managerId = $managerIds[0] ?? null;
        }

        $this->roles = array_values(array_intersect($this->roles, array_keys($this->getRoleChoices())));
    }

    #[LiveAction]
    public function save(): ?Response
    {
        $this->validate();
        if ($this->errors !== []) {
            return null; // re-render the form with the errors
        }

        $bde = $this->id === null ? new SaleForce() : $this->entityManager->find(SaleForce::class, $this->id);

        $bde->name = trim($this->name);
        $bde->email = trim($this->email);
        $bde->phone = $this->phone === '' ? null : $this->phone;
        $bde->type = $this->type;
        $bde->manager = $this->managerId === null ? null : $this->entityManager->find(SaleForce::class, $this->managerId);
        $bde->marcaAngajat = $this->marcaAngajat === '' ? null : $this->marcaAngajat;
        $bde->isActive = $this->isActive;

        // The limit can only be set on an existing BDE (the field is disabled when adding).
        if ($this->id !== null && $this->limitaColectare !== '') {
            $bde->limitaColectare = (int) round((float) $this->limitaColectare * 100);
        }

        // Same rule as the original app: add the role that comes with the type, except for (manager) sales
        // force who already have additional roles ticked.
        $roles = $this->roles;
        $typeHasOwnRole = !in_array($this->type, [SaleForce::TYPE_SALESFORCE, SaleForce::TYPE_SALESFORCE_MANAGER], true);
        if ($typeHasOwnRole || $roles === []) {
            $roles[] = SaleForce::ROLE_BY_TYPE[$this->type];
        }
        $bde->roles = array_values(array_unique($roles));

        if ($bde->navisionCode === null) {
            // the original app takes the next value of a database sequence; the demo just counts.
            $lastId = (int) $this->entityManager->createQuery('SELECT MAX(s.id) FROM ' . SaleForce::class . ' s')->getSingleScalarResult();
            $bde->navisionCode = sprintf('BDE%05d', $lastId + 1);
        }

        $this->entityManager->persist($bde);
        $this->entityManager->flush();

        $this->addFlash('success', 'Informatiile s-au salvat cu success !');

        // Like the original app: after adding a new BDE you land on an empty form again.
        return $this->redirectToRoute('bde_details', ['id' => $this->id]);
    }

    private function validate(): void
    {
        if (trim($this->name) === '') {
            $this->errors[] = 'Camp Nume este obligatoriu !';
        }

        if (trim($this->email) === '') {
            $this->errors[] = 'Camp Email este obligatoriu !';
        } elseif (!filter_var(trim($this->email), FILTER_VALIDATE_EMAIL)) {
            $this->errors[] = 'Adresa de email nu este valida !';
        } else {
            $sameEmail = $this->entityManager->getRepository(SaleForce::class)->findOneBy(['email' => trim($this->email)]);
            if ($sameEmail !== null && $sameEmail->id !== $this->id) {
                $this->errors[] = 'Adresa de email a mai fost inregistrata !';
            }
        }

        if ($this->type === null || !array_key_exists($this->type, SaleForce::TYPE_LABELS)) {
            $this->errors[] = 'Selectati un rol !';
        }

        // The manager list is required whenever it has options (the original app sets "required" in JS).
        // The browser can send any id, so check it is one of the offered managers.
        $managerIds = array_map(fn (SaleForce $manager) => $manager->id, $this->getManagerChoices());
        if ($managerIds !== [] && !in_array($this->managerId, $managerIds, true)) {
            $this->errors[] = 'Selectati un manager !';
        }
    }
}
