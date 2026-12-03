<?php

namespace App\Live\Demo;

use App\Entity\SaleForce;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * A form on the left, a document on the right that fills itself in while you type.
 *
 * There are no actions here at all: every field is a writable LiveProp bound with data-model,
 * and each change re-renders the template. The document, the calculated values and the
 * validation messages are all read from the properties below. Nothing is saved.
 */
#[AsLiveComponent(template: 'components/demo/live/DemoContractLiveComponent.html.twig')]
class DemoContractLiveComponent
{
    use DefaultActionTrait;

    #[LiveProp(writable: true)]
    public string $bdeId = '';

    #[LiveProp(writable: true)]
    public string $merchantName = '';

    #[LiveProp(writable: true)]
    public string $fiscalCode = '';

    #[LiveProp(writable: true)]
    public string $address = '';

    #[LiveProp(writable: true)]
    public string $commissionPercent = '';

    #[LiveProp(writable: true)]
    public string $startDate = '';

    #[LiveProp(writable: true)]
    public string $months = '12';

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * The people offered in the "BDE" dropdown.
     *
     * @return SaleForce[]
     */
    public function getBdeChoices(): array
    {
        return $this->entityManager->getRepository(SaleForce::class)->findBy(
            ['isActive' => true, 'type' => SaleForce::TYPE_SALESFORCE],
            ['name' => 'ASC'],
            40,
        );
    }

    public function getBde(): ?SaleForce
    {
        return $this->bdeId === '' ? null : $this->entityManager->find(SaleForce::class, (int) $this->bdeId);
    }

    /**
     * Validation messages by field name, for the fields that are filled in wrongly.
     * An empty field is not an error here; the document simply shows a gap for it.
     *
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        $errors = [];

        if ($this->fiscalCode !== '' && !preg_match('/^\d{2,10}$/', trim($this->fiscalCode))) {
            $errors['fiscalCode'] = 'Codul fiscal are intre 2 si 10 cifre.';
        }
        if ($this->commissionPercent !== '') {
            if (!is_numeric($this->commissionPercent) || $this->commissionPercent < 0 || $this->commissionPercent > 100) {
                $errors['commissionPercent'] = 'Comisionul este un numar intre 0 si 100.';
            }
        }
        if ($this->startDate !== '' && $this->getStart() === null) {
            $errors['startDate'] = 'Data nu este valida.';
        }
        if (!ctype_digit($this->months) || $this->months < 1 || $this->months > 60) {
            $errors['months'] = 'Durata este intre 1 si 60 de luni.';
        }

        return $errors;
    }

    public function getStart(): ?\DateTimeImmutable
    {
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', $this->startDate);

        return $start === false ? null : $start;
    }

    /** The last day of the contract, once the start date and the duration are both valid. */
    public function getEnd(): ?\DateTimeImmutable
    {
        if ($this->getStart() === null || isset($this->getErrors()['months'])) {
            return null;
        }

        return $this->getStart()->modify('+' . (int) $this->months . ' months')->modify('-1 day');
    }

    /** How many of the six fields are filled in correctly, for the progress bar. */
    public function getCompletedFields(): int
    {
        $errors = $this->getErrors();
        $completed = 0;
        foreach (['bdeId', 'merchantName', 'fiscalCode', 'address', 'commissionPercent', 'startDate'] as $field) {
            if (trim($this->$field) !== '' && !isset($errors[$field])) {
                ++$completed;
            }
        }

        return $completed;
    }
}
