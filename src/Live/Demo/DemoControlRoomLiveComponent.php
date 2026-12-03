<?php

namespace App\Live\Demo;

use App\Entity\SaleForce;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * The "control room" of the sales network: totals, two charts, the organisation tree and a
 * table with bulk actions, all drawn from the same data and all owned by this one component.
 *
 * Because one component owns everything, any change (typing in the search box, moving a
 * person, a bulk action) re-renders all of it together: one click, several things move.
 *
 * The template also asks the server for a fresh render every two seconds (data-poll), so a
 * change made in another browser window shows up here without anyone reloading.
 */
#[AsLiveComponent(template: 'components/demo/live/DemoControlRoomLiveComponent.html.twig')]
class DemoControlRoomLiveComponent
{
    use DefaultActionTrait;

    private const TABLE_ROWS = 12;
    private const MANAGER_CHART_BARS = 8;

    // --- Filters: they drive the totals, the charts and the table ---------------------------

    #[LiveProp(writable: true, url: true)]
    public string $search = '';

    /** @var string[] the ticked type numbers, see SaleForce::TYPE_LABELS; empty means all */
    #[LiveProp(writable: true)]
    public array $types = [];

    // --- Organisation tree ------------------------------------------------------------------

    /** @var int[] ids of the people whose branch is open */
    #[LiveProp]
    public array $expandedIds = [];

    // The person being moved to another manager, and the manager chosen in the dropdown.
    #[LiveProp]
    public ?int $movingId = null;

    #[LiveProp(writable: true)]
    public string $moveTargetId = '';

    // --- Bulk actions on the table ----------------------------------------------------------

    /** @var string[] ids of the ticked table rows */
    #[LiveProp(writable: true)]
    public array $selectedIds = [];

    #[LiveProp(writable: true)]
    public string $bulkManagerId = '';

    // What the last action did, shown above the table. A LiveProp so that it survives the
    // automatic refreshes and stays until the next action replaces it.
    #[LiveProp]
    public ?string $message = null;

    /** @var SaleForce[]|null everyone, loaded once per request */
    private ?array $everyone = null;

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    // =========================================================================================
    // Reading: everything below is calculated from one list of all people.
    // =========================================================================================

    /** @return SaleForce[] */
    private function everyone(): array
    {
        if ($this->everyone === null) {
            $this->everyone = $this->entityManager->createQueryBuilder()
                ->select('s', 'manager')
                ->from(SaleForce::class, 's')
                ->leftJoin('s.manager', 'manager')
                ->orderBy('s.name')
                ->getQuery()
                ->getResult();
        }

        return $this->everyone;
    }

    /**
     * The people matching the search box and the type checkboxes.
     *
     * @return SaleForce[]
     */
    public function getFiltered(): array
    {
        $search = mb_strtoupper(trim($this->search));

        $filtered = [];
        foreach ($this->everyone() as $bde) {
            if ($this->types !== [] && !in_array((string) $bde->type, $this->types, true)) {
                continue;
            }
            $searchedText = mb_strtoupper($bde->name . ' ' . $bde->email . ' ' . $bde->navisionCode);
            if ($search !== '' && !str_contains($searchedText, $search)) {
                continue;
            }
            $filtered[] = $bde;
        }

        return $filtered;
    }

    /** The four numbers at the top of the page. */
    public function getTotals(): array
    {
        $totals = ['active' => 0, 'inactive' => 0, 'limit' => 0, 'managers' => []];
        foreach ($this->getFiltered() as $bde) {
            if (!$bde->isActive) {
                ++$totals['inactive'];
                continue;
            }
            ++$totals['active'];
            $totals['limit'] += (int) $bde->limitaColectare;
            if ($bde->manager !== null) {
                $totals['managers'][$bde->manager->id] = true;
            }
        }
        $totals['managers'] = count($totals['managers']);

        return $totals;
    }

    /**
     * Chart 1: how many active people of each type match the filters.
     *
     * @return array<array{id: int, label: string, value: int, percent: float}>
     */
    public function getTypeChart(): array
    {
        $bars = [];
        foreach (SaleForce::TYPE_LABELS as $type => $label) {
            $bars[$type] = ['id' => $type, 'label' => $label, 'value' => 0];
        }
        foreach ($this->getFiltered() as $bde) {
            if ($bde->isActive) {
                ++$bars[$bde->type]['value'];
            }
        }

        return $this->withPercent(array_values($bars));
    }

    /**
     * Chart 2: the managers whose direct reports (matching the filters) have the largest
     * collection limits together.
     *
     * @return array<array{id: int, label: string, value: int, percent: float}>
     */
    public function getManagerChart(): array
    {
        $bars = [];
        foreach ($this->getFiltered() as $bde) {
            if (!$bde->isActive || $bde->manager === null) {
                continue;
            }
            $managerId = $bde->manager->id;
            $bars[$managerId] ??= ['id' => $managerId, 'label' => $bde->manager->name, 'value' => 0];
            $bars[$managerId]['value'] += (int) $bde->limitaColectare;
        }

        usort($bars, fn (array $a, array $b) => $b['value'] <=> $a['value']);

        return $this->withPercent(array_slice($bars, 0, self::MANAGER_CHART_BARS));
    }

    /** Adds to each bar its length, as a percentage of the longest bar. */
    private function withPercent(array $bars): array
    {
        $largest = max(1, ...array_column($bars, 'value'), ...[0]);
        foreach ($bars as $i => $bar) {
            $bars[$i]['percent'] = round($bar['value'] * 100 / $largest, 1);
        }

        return $bars;
    }

    /**
     * The first rows of the table.
     *
     * @return SaleForce[]
     */
    public function getTableRows(): array
    {
        return array_slice($this->getFiltered(), 0, self::TABLE_ROWS);
    }

    /**
     * The organisation tree of the active people, as nested arrays:
     * each node is ['bde' => SaleForce, 'headcount' => people below it, 'limit' => its own
     * limit plus the limits below it, 'expanded' => bool, 'children' => nodes (only if expanded)].
     */
    public function getTree(): array
    {
        $roots = [];
        $reportsByManagerId = [];
        foreach ($this->everyone() as $bde) {
            if (!$bde->isActive) {
                continue;
            }
            if ($bde->manager === null || !$bde->manager->isActive) {
                $roots[] = $bde;
            } else {
                $reportsByManagerId[$bde->manager->id][] = $bde;
            }
        }

        // Highest level first: directors at the top.
        usort($roots, fn (SaleForce $a, SaleForce $b) => [$b->type, $a->name] <=> [$a->type, $b->name]);

        $tree = [];
        foreach ($roots as $root) {
            $tree[] = $this->treeNode($root, $reportsByManagerId);
        }

        return $tree;
    }

    private function treeNode(SaleForce $bde, array $reportsByManagerId): array
    {
        $node = [
            'bde' => $bde,
            'headcount' => 0,
            'limit' => (int) $bde->limitaColectare,
            'expanded' => in_array($bde->id, $this->expandedIds, true),
            'children' => [],
        ];

        foreach ($reportsByManagerId[$bde->id] ?? [] as $report) {
            $child = $this->treeNode($report, $reportsByManagerId);
            $node['headcount'] += 1 + $child['headcount'];
            $node['limit'] += $child['limit'];
            if ($node['expanded']) {
                $node['children'][] = $child;
            }
        }

        return $node;
    }

    /**
     * Who the person being moved may be moved to: the active people one level above.
     *
     * @return SaleForce[]
     */
    public function getMoveTargets(): array
    {
        $moving = $this->movingId === null ? null : $this->entityManager->find(SaleForce::class, $this->movingId);
        if ($moving === null) {
            return [];
        }

        return array_filter(
            $this->everyone(),
            fn (SaleForce $bde) => $bde->isActive && $bde->type === $moving->type + 1,
        );
    }

    /**
     * The managers offered by the bulk "move to" dropdown.
     *
     * @return SaleForce[]
     */
    public function getBulkTargets(): array
    {
        return array_filter(
            $this->everyone(),
            fn (SaleForce $bde) => $bde->isActive && $bde->type === SaleForce::TYPE_SALESFORCE_MANAGER,
        );
    }

    // =========================================================================================
    // Actions: what the buttons on the page call.
    // =========================================================================================

    // The arrow in front of a tree node: opens or closes its branch.
    #[LiveAction]
    public function toggleBranch(#[LiveArg] int $id): void
    {
        if (in_array($id, $this->expandedIds, true)) {
            $this->expandedIds = array_values(array_diff($this->expandedIds, [$id]));
        } else {
            $this->expandedIds[] = $id;
        }
    }

    // "muta" on a tree node: shows the dropdown of possible managers on that node.
    #[LiveAction]
    public function startMove(#[LiveArg] int $id): void
    {
        $this->movingId = $id;
        $this->moveTargetId = '';
    }

    #[LiveAction]
    public function cancelMove(): void
    {
        $this->movingId = null;
        $this->moveTargetId = '';
    }

    #[LiveAction]
    public function confirmMove(): void
    {
        $moving = $this->movingId === null ? null : $this->entityManager->find(SaleForce::class, $this->movingId);
        $target = $this->entityManager->find(SaleForce::class, (int) $this->moveTargetId);

        // Both ids come from the browser, so the move is checked again here.
        if ($moving === null || $target === null || !$target->isActive || $target->type !== $moving->type + 1) {
            $this->message = 'Alege un manager din lista.';

            return;
        }

        $moving->manager = $target;
        $moving->updatedAt = new \DateTimeImmutable();
        $this->entityManager->flush();

        // Open the new manager's branch, and every branch above it, so the moved person is visible.
        for ($ancestor = $target; $ancestor !== null; $ancestor = $ancestor->manager) {
            if (!in_array($ancestor->id, $this->expandedIds, true)) {
                $this->expandedIds[] = $ancestor->id;
            }
        }
        $this->message = sprintf('%s a fost mutat la %s.', $moving->name, $target->name);
        $this->cancelMove();
    }

    #[LiveAction]
    public function bulkDeactivate(): void
    {
        $this->setActiveOnSelected(false);
    }

    #[LiveAction]
    public function bulkActivate(): void
    {
        $this->setActiveOnSelected(true);
    }

    private function setActiveOnSelected(bool $isActive): void
    {
        $changed = 0;
        foreach ($this->selectedPeople() as $bde) {
            if ($bde->isActive !== $isActive) {
                $bde->isActive = $isActive;
                $bde->updatedAt = new \DateTimeImmutable();
                ++$changed;
            }
        }
        $this->entityManager->flush();

        $this->message = sprintf('%d %s.', $changed, $isActive ? 'activati' : 'dezactivati');
        $this->selectedIds = [];
    }

    #[LiveAction]
    public function bulkMove(): void
    {
        $target = $this->entityManager->find(SaleForce::class, (int) $this->bulkManagerId);
        if ($target === null || !$target->isActive || $target->type !== SaleForce::TYPE_SALESFORCE_MANAGER) {
            $this->message = 'Alege un manager din lista.';

            return;
        }

        $moved = 0;
        $skipped = 0;
        foreach ($this->selectedPeople() as $bde) {
            // Only people one level below the manager can report to them.
            if ($bde->type !== SaleForce::TYPE_SALESFORCE) {
                ++$skipped;
                continue;
            }
            $bde->manager = $target;
            $bde->updatedAt = new \DateTimeImmutable();
            ++$moved;
        }
        $this->entityManager->flush();

        $this->message = sprintf('%d mutati la %s', $moved, $target->name)
            . ($skipped > 0 ? sprintf(', %d sariti (nu sunt Sales Force).', $skipped) : '.');
        $this->selectedIds = [];
        $this->bulkManagerId = '';
    }

    /** @return SaleForce[] the people whose table rows are ticked */
    private function selectedPeople(): array
    {
        if ($this->selectedIds === []) {
            return [];
        }

        return $this->entityManager->getRepository(SaleForce::class)->findBy(['id' => $this->selectedIds]);
    }
}
