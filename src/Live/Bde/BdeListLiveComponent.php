<?php

namespace App\Live\Bde;

use App\Entity\SaleForce;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The "Administrare Retea BDE" list: a table of the sales network with filters.
 * This is the only live component of the list: it owns all state and behaviour. Its template
 * only includes plain Twig partials (filter panel, table, row, pagination) that render HTML.
 *
 * How a Live Component works, in short: the public properties marked #[LiveProp] are the
 * component's state. They are rendered into the HTML, sent back to the server on every
 * interaction, and the template is re-rendered from them. Nothing is kept in the session.
 *
 * Filters behave like the original app's: every "Cauta" adds the typed values to the active filters,
 * several values of the same filter are combined with OR, different filters with AND.
 */
#[AsLiveComponent(template: 'components/bde/live/BdeListLiveComponent.html.twig')]
class BdeListLiveComponent
{
    // Gives the component its default "re-render" action, used when a data-model field changes.
    use DefaultActionTrait;

    // The list filters and the label each one shows on the page. The keys are the names of
    // the LiveProps below; removeFilter() only accepts these names.
    private const FILTER_LABELS = [
        'ids' => 'ID BDE',
        'navisionCodes' => 'Navision Code',
        'names' => 'Nume',
        'emails' => 'Email',
        'phones' => 'Telefon',
        'types' => 'Tip',
        'managers' => 'Manager',
        'limiteColectare' => 'Limita Colectare',
        'marciAngajat' => 'Marca Angajat',
    ];

    // --- Active filters: one list of values per column --------------------------------------
    // writable: true lets the browser change the value; url: true mirrors it in the query
    // string, so a reload or the back button keeps the filters (the original app kept them in the session).

    /** @var string[] */
    #[LiveProp(writable: true, url: true)]
    public array $ids = [];

    /** @var string[] */
    #[LiveProp(writable: true, url: true)]
    public array $navisionCodes = [];

    /** @var string[] */
    #[LiveProp(writable: true, url: true)]
    public array $names = [];

    /** @var string[] */
    #[LiveProp(writable: true, url: true)]
    public array $emails = [];

    /** @var string[] */
    #[LiveProp(writable: true, url: true)]
    public array $phones = [];

    /** @var string[] the type numbers, see SaleForce::TYPE_LABELS */
    #[LiveProp(writable: true, url: true)]
    public array $types = [];

    /** @var string[] parts of manager names */
    #[LiveProp(writable: true, url: true)]
    public array $managers = [];

    /** @var string[] amounts in lei */
    #[LiveProp(writable: true, url: true)]
    public array $limiteColectare = [];

    /** @var string[] */
    #[LiveProp(writable: true, url: true)]
    public array $marciAngajat = [];

    // The Status column: the list shows either the active or the inactive BDEs.
    #[LiveProp(writable: true, url: true)]
    public bool $onlyInactive = false;

    // --- Pagination --------------------------------------------------------------------------

    private const ROWS_PER_PAGE_CHOICES = [10, 25, 50, 100];

    // Not writable: the browser changes the page only through the goToPage() action.
    #[LiveProp(url: true)]
    public int $page = 1;

    // Writable: bound to the "rows per page" dropdown. onUpdated names a method that runs
    // whenever the browser changes this value.
    #[LiveProp(writable: true, url: true, onUpdated: 'onRowsPerPageUpdated')]
    public int $rowsPerPage = 25;

    // --- What is typed in the filter form, before pressing "Cauta" --------------------------

    #[LiveProp(writable: true)]
    public string $newId = '';

    #[LiveProp(writable: true)]
    public string $newNavisionCode = '';

    #[LiveProp(writable: true)]
    public string $newName = '';

    #[LiveProp(writable: true)]
    public string $newEmail = '';

    #[LiveProp(writable: true)]
    public string $newPhone = '';

    #[LiveProp(writable: true)]
    public string $newType = '';

    #[LiveProp(writable: true)]
    public string $newManager = '';

    #[LiveProp(writable: true)]
    public string $newLimitaColectare = '';

    #[LiveProp(writable: true)]
    public string $newMarcaAngajat = '';

    #[LiveProp(writable: false)]
    public string $variabila_de_test = "Salut Iulian";

    #[LiveProp(writable: true)]
    public bool $newOnlyInactive = false;

    public ?string $filterError = null;

    // Services are autowired through the constructor, like in any Symfony service.
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    #[LiveAction]
    public function schimbaNumele(){
        if($this->variabila_de_test == "Salut Iulian"){
            $this->variabila_de_test = "Salut Sebi";
        }else{
            $this->variabila_de_test = "Salut Iulian";
        }

    }

    /**
     * The rows of the current page. Called from the template as `this.rows`.
     *
     * @return SaleForce[]
     */
    public function getRows(): array
    {
        return $this->filteredQuery()
            ->orderBy('s.type')
            ->addOrderBy('s.name')
            ->setFirstResult(($this->getCurrentPage() - 1) * $this->getRowsPerPage())
            ->setMaxResults($this->getRowsPerPage())
            ->getQuery()
            ->getResult();
    }

    /** How many rows match the filters, on all pages together. */
    public function getTotalRows(): int
    {
        return (int) $this->filteredQuery()->select('COUNT(s.id)')->getQuery()->getSingleScalarResult();
    }

    public function getLastPage(): int
    {
        return max(1, (int) ceil($this->getTotalRows() / $this->getRowsPerPage()));
    }

    /** $page comes from the URL, so it is kept between 1 and the last page. */
    public function getCurrentPage(): int
    {
        return max(1, min($this->page, $this->getLastPage()));
    }

    /** $rowsPerPage comes from the browser, so only the offered choices are accepted. */
    public function getRowsPerPage(): int
    {
        return in_array($this->rowsPerPage, self::ROWS_PER_PAGE_CHOICES, true) ? $this->rowsPerPage : 25;
    }

    public function getRowsPerPageChoices(): array
    {
        return self::ROWS_PER_PAGE_CHOICES;
    }

    /**
     * The query with every active filter applied, shared by the rows and by the row count.
     * Several values of one filter are combined with OR, different filters with AND.
     */
    private function filteredQuery(): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('s', 'manager')
            ->from(SaleForce::class, 's')
            ->leftJoin('s.manager', 'manager')
            ->andWhere('s.isActive = :isActive')
            ->setParameter('isActive', !$this->onlyInactive);

        // Text columns: the row matches when the column contains any of the values.
        $this->whereContainsAny($query, 's.navisionCode', $this->navisionCodes);
        $this->whereContainsAny($query, 's.name', $this->names);
        $this->whereContainsAny($query, 's.email', $this->emails);
        $this->whereContainsAny($query, 's.phone', $this->phones);
        $this->whereContainsAny($query, 'manager.name', $this->managers);
        $this->whereContainsAny($query, 's.marcaAngajat', $this->marciAngajat);

        // Exact columns: the row matches when the column equals any of the values.
        if ($this->ids !== []) {
            $query->andWhere('s.id IN (:ids)')->setParameter('ids', $this->ids);
        }
        if ($this->types !== []) {
            $query->andWhere('s.type IN (:types)')->setParameter('types', $this->types);
        }
        if ($this->limiteColectare !== []) {
            // The amount is stored in bani, the filter is typed in lei.
            $amountsInBani = [];
            foreach ($this->limiteColectare as $amountInLei) {
                $amountsInBani[] = (int) round((float) $amountInLei * 100);
            }
            $query->andWhere('s.limitaColectare IN (:limite)')->setParameter('limite', $amountsInBani);
        }

        return $query;
    }

    /** Adds "column contains value 1 OR column contains value 2 ..." to the query. */
    private function whereContainsAny(QueryBuilder $query, string $column, array $values): void
    {
        if ($values === []) {
            return;
        }

        $conditions = [];
        foreach (array_values($values) as $i => $value) {
            $parameter = str_replace('.', '_', $column) . $i;
            $conditions[] = "UPPER($column) LIKE :$parameter";
            $query->setParameter($parameter, '%' . mb_strtoupper($value) . '%');
        }
        $query->andWhere(implode(' OR ', $conditions));
    }

    /**
     * Every active filter value as one flat list, for the cards shown above the table.
     * Called from the template as `this.activeFilters`.
     *
     * @return array<array{filter: string, index: int, label: string, value: string}>
     */
    public function getActiveFilters(): array
    {
        $activeFilters = [];
        foreach (self::FILTER_LABELS as $filter => $label) {
            // $this->$filter reads the LiveProp with that name, e.g. $this->names.
            foreach ($this->$filter as $index => $value) {
                if ($filter === 'types') {
                    $value = SaleForce::TYPE_LABELS[$value] ?? $value;
                }
                $activeFilters[] = ['filter' => $filter, 'index' => $index, 'label' => $label, 'value' => $value];
            }
        }

        return $activeFilters;
    }

    // #[LiveAction] marks a method the browser may call, e.g. from a button or a form submit.
    // "Cauta": every filled field is added to its filter, then the form is emptied.
    #[LiveAction]
    public function search(): void
    {
        $this->filterError = null;

        if (trim($this->newId) !== '' && !ctype_digit(trim($this->newId))) {
            $this->filterError = 'ID BDE trebuie sa fie un numar intreg.';

            return;
        }
        if (trim($this->newLimitaColectare) !== '' && !is_numeric(trim($this->newLimitaColectare))) {
            $this->filterError = 'Limita Colectare trebuie sa fie un numar.';

            return;
        }

        $this->ids = $this->withValue($this->ids, $this->newId);
        $this->navisionCodes = $this->withValue($this->navisionCodes, $this->newNavisionCode);
        $this->names = $this->withValue($this->names, $this->newName);
        $this->emails = $this->withValue($this->emails, $this->newEmail);
        $this->phones = $this->withValue($this->phones, $this->newPhone);
        $this->types = $this->withValue($this->types, $this->newType);
        $this->managers = $this->withValue($this->managers, $this->newManager);
        $this->limiteColectare = $this->withValue($this->limiteColectare, $this->newLimitaColectare);
        $this->marciAngajat = $this->withValue($this->marciAngajat, $this->newMarcaAngajat);
        if ($this->newOnlyInactive) {
            $this->onlyInactive = true;
        }

        $this->page = 1;

        $this->newId = '';
        $this->newNavisionCode = '';
        $this->newName = '';
        $this->newEmail = '';
        $this->newPhone = '';
        $this->newType = '';
        $this->newManager = '';
        $this->newLimitaColectare = '';
        $this->newMarcaAngajat = '';
        $this->newOnlyInactive = false;
    }

    /** Returns the list with the typed value added, unless it is empty or already there. */
    private function withValue(array $values, string $newValue): array
    {
        $newValue = trim($newValue);
        if ($newValue !== '' && !in_array($newValue, $values, true)) {
            $values[] = $newValue;
        }

        return $values;
    }

    /**
     * Called when BdeImportLiveComponent emits "bdeImported" (another component on the page).
     * A listener is a LiveAction too: the browser calls it, and the component re-renders,
     * so the table shows the imported rows. Nothing else to do here.
     */
    #[LiveListener('bdeImported')]
    public function onBdeImported(): void
    {
    }

    // The page links. The pager sends the page number it wants.
    #[LiveAction]
    public function goToPage(#[LiveArg] int $page): void
    {
        $this->page = max(1, min($page, $this->getLastPage()));
    }

    // Runs when the browser sends a value for $rowsPerPage (see onUpdated on that property).
    // The browser sends the dropdown's value with every request, changed or not, so the page
    // is only reset when the value really differs from the previous one.
    public function onRowsPerPageUpdated(int $previousRowsPerPage): void
    {
        if ($previousRowsPerPage !== $this->rowsPerPage) {
            $this->page = 1;
        }
    }

    // The "x" on a filter card. #[LiveArg] reads an argument sent by the button (live_action()).
    // $filter comes from the browser, so it is checked against the known filter names.
    #[LiveAction]
    public function removeFilter(#[LiveArg] string $filter, #[LiveArg] int $index): void
    {
        if (!isset(self::FILTER_LABELS[$filter])) {
            return;
        }

        $values = $this->$filter;
        unset($values[$index]);
        $this->$filter = array_values($values);
        $this->page = 1;
    }

    #[LiveAction]
    public function removeInactiveFilter(): void
    {
        $this->onlyInactive = false;
        $this->page = 1;
    }

    #[LiveAction]
    public function clearFilters(): void
    {
        foreach (array_keys(self::FILTER_LABELS) as $filter) {
            $this->$filter = [];
        }
        $this->onlyInactive = false;
        $this->page = 1;
    }
}
