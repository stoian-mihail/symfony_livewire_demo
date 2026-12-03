<?php

namespace App\Command;

use App\Entity\SaleForce;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Recreates var/data.db with a fake sales network: 2 directors, 5 BDMs, 15 RMs,
 * 30 sales force managers and 320 sales force. All names, emails and phones are invented.
 */
#[AsCommand(name: 'app:seed-bde', description: 'Recreate the SQLite database with fake BDE data')]
class SeedBdeCommand extends Command
{
    private const FIRST_NAMES = [
        'Andrei', 'Alexandru', 'Mihai', 'Ionut', 'Cristian', 'Bogdan', 'Florin', 'Gabriel', 'Razvan', 'Adrian',
        'Vlad', 'Catalin', 'Marius', 'Stefan', 'Radu', 'Daniel', 'Sorin', 'Ciprian', 'Ovidiu', 'Paul',
        'Elena', 'Ioana', 'Maria', 'Andreea', 'Alexandra', 'Cristina', 'Mihaela', 'Diana', 'Roxana', 'Alina',
        'Simona', 'Raluca', 'Oana', 'Bianca', 'Larisa', 'Monica', 'Gabriela', 'Irina', 'Corina', 'Adina',
    ];

    private const LAST_NAMES = [
        'Popescu', 'Ionescu', 'Popa', 'Radu', 'Dumitru', 'Stan', 'Stoica', 'Gheorghe', 'Matei', 'Ciobanu',
        'Constantin', 'Munteanu', 'Rusu', 'Lazar', 'Marin', 'Moldovan', 'Florea', 'Dinu', 'Barbu', 'Nistor',
        'Tudor', 'Ene', 'Serban', 'Dobre', 'Mihai', 'Toma', 'Cristea', 'Neagu', 'Oprea', 'Voicu',
        'Craciun', 'Sandu', 'Preda', 'Enache', 'Ilie', 'Vasile', 'Diaconu', 'Pavel', 'Avram', 'Zamfir',
    ];

    /** Running counter, used for unique emails and Navision codes. */
    private int $number = 0;

    public function __construct(private EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        mt_srand(42);

        $schemaTool = new SchemaTool($this->entityManager);
        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        $directors = $this->createMany(2, SaleForce::TYPE_SALES_DIRECTOR, []);
        $bdms = $this->createMany(5, SaleForce::TYPE_BUSINESS_DEV_MANAGER, $directors);
        $rms = $this->createMany(15, SaleForce::TYPE_RM, $bdms);
        $salesForceManagers = $this->createMany(30, SaleForce::TYPE_SALESFORCE_MANAGER, $rms);
        $this->createMany(320, SaleForce::TYPE_SALESFORCE, array_merge($rms, $salesForceManagers));

        $this->entityManager->flush();
        $output->writeln('Seeded 372 BDE rows into var/data.db');

        return Command::SUCCESS;
    }

    /**
     * @param SaleForce[] $possibleManagers
     *
     * @return SaleForce[]
     */
    private function createMany(int $count, int $type, array $possibleManagers): array
    {
        $created = [];

        for ($i = 0; $i < $count; $i++) {
            $this->number++;
            $firstName = self::FIRST_NAMES[mt_rand(0, count(self::FIRST_NAMES) - 1)];
            $lastName = self::LAST_NAMES[mt_rand(0, count(self::LAST_NAMES) - 1)];

            $bde = new SaleForce();
            $bde->name = $lastName . ' ' . $firstName;
            $bde->email = strtolower($firstName . '.' . $lastName) . $this->number . '@example.ro';
            $bde->phone = '07' . mt_rand(20000000, 99999999);
            $bde->type = $type;
            $bde->manager = $possibleManagers === [] ? null : $possibleManagers[mt_rand(0, count($possibleManagers) - 1)];
            $bde->isActive = mt_rand(1, 100) > 15;
            $bde->navisionCode = sprintf('BDE%05d', $this->number);
            $bde->limitaColectare = mt_rand(0, 3) === 0 ? null : mt_rand(5, 200) * 100 * 100;
            $bde->marcaAngajat = mt_rand(0, 4) === 0 ? null : (string) mt_rand(10000, 99999);
            $bde->roles = [SaleForce::ROLE_BY_TYPE[$type]];

            $this->entityManager->persist($bde);
            $created[] = $bde;
        }

        return $created;
    }
}
