<?php

namespace App\Live\Bde;

use App\Entity\SaleForce;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * "Import" button and panel: paste BDE rows as CSV, they are created or updated by email.
 *
 * A simplified take on the original app's import: one line per person,
 * "name,email,phone,role,manager email", role being bdem / rm / bdm / sd.
 * Unlike the original app it does not deactivate everyone missing from the import.
 *
 * A separate live component from the table: it has its own state and its own requests.
 * After a successful import it emits an event that BdeListLiveComponent listens to.
 */
#[AsLiveComponent(template: 'components/bde/live/BdeImportLiveComponent.html.twig')]
class BdeImportLiveComponent
{
    use DefaultActionTrait;
    // Gives $this->emit(), used to tell other components on the page that something happened.
    use ComponentToolsTrait;

    #[LiveProp]
    public bool $isOpen = false;

    #[LiveProp(writable: true)]
    public string $csv = '';

    /** @var string[] problems found in the pasted lines */
    public array $errors = [];

    public ?string $successMessage = null;

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    #[LiveAction]
    public function toggle(): void
    {
        $this->isOpen = !$this->isOpen;
    }

    #[LiveAction]
    public function import(): void
    {
        // 1. Read and check every line first; import nothing if one line is wrong.
        $rows = [];
        $lines = preg_split('/\R/', trim($this->csv));
        foreach ($lines as $lineIndex => $line) {
            if (trim($line) === '') {
                continue;
            }

            $columns = array_map('trim', str_getcsv($line));
            $lineNumber = $lineIndex + 1;

            if (count($columns) < 4) {
                $this->errors[] = "Linia $lineNumber: sunt necesare cel putin nume, email, telefon, rol.";
                continue;
            }

            [$name, $email, $phone, $role] = $columns;
            $managerEmail = $columns[4] ?? '';

            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->errors[] = "Linia $lineNumber: nume sau email invalid.";
                continue;
            }

            $type = match (strtolower($role)) {
                'bdem' => SaleForce::TYPE_SALESFORCE,
                'rm' => SaleForce::TYPE_RM,
                'bdm' => SaleForce::TYPE_BUSINESS_DEV_MANAGER,
                'sd' => SaleForce::TYPE_SALES_DIRECTOR,
                default => null,
            };
            if ($type === null) {
                $this->errors[] = "Linia $lineNumber: rolul \"$role\" nu exista (bdem, rm, bdm, sd).";
                continue;
            }

            $rows[] = ['name' => $name, 'email' => $email, 'phone' => $phone, 'type' => $type, 'managerEmail' => $managerEmail];
        }

        if ($rows === [] && $this->errors === []) {
            $this->errors[] = 'Nu a fost introdusa nicio linie.';
        }
        if ($this->errors !== []) {
            return;
        }

        // 2. Create or update each person, found by email.
        $repository = $this->entityManager->getRepository(SaleForce::class);
        foreach ($rows as $row) {
            $bde = $repository->findOneBy(['email' => $row['email']]) ?? new SaleForce();
            $bde->email = $row['email'];
            $bde->name = $row['name'];
            $bde->phone = $row['phone'] === '' ? null : $row['phone'];
            $bde->type = $row['type'];
            $bde->isActive = true;
            $this->entityManager->persist($bde);
        }
        $this->entityManager->flush();

        // 3. Link managers by email, now that every imported person exists.
        foreach ($rows as $row) {
            $bde = $repository->findOneBy(['email' => $row['email']]);
            $bde->manager = $row['managerEmail'] === '' ? null : $repository->findOneBy(['email' => $row['managerEmail']]);
        }
        $this->entityManager->flush();

        $this->successMessage = count($rows) . ' BDE importati.';
        $this->csv = '';

        // Any live component on the page with #[LiveListener('bdeImported')] re-renders.
        $this->emit('bdeImported');
    }
}
