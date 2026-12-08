<?php

namespace App\Modules\Menu;

/**
 * A dish as an order line copies it at the time of sale (CLAUDE.md, Money): its price for the
 * order type at the outlet, its tax, where it is made, and the options it may take.
 */
final readonly class SellableItem
{
    /**
     * @param  array<string, array{name: string, min: int, max: int|null, options: array<string, array{name: string, price_delta: string}>}>  $groups  by group id
     */
    public function __construct(
        public string $id,
        public string $code,
        public string $name,
        public string $ticketName,
        public bool $isBuffetCover,
        public ?string $stationId,
        public string $price,
        public string $taxRateId,
        public string $taxRate,
        public array $groups,
    ) {}

    /**
     * The chosen options, in the dish's group order, or null when they don't fit the dish:
     * an unknown or switched-off option, or too few or too many in a group.
     *
     * @param  list<string>  $modifierIds
     * @return list<array{id: string, group_name: string, name: string, price_delta: string}>|null
     */
    public function options(array $modifierIds): ?array
    {
        $wanted = array_flip($modifierIds);
        $chosen = [];
        foreach ($this->groups as $group) {
            $picked = array_intersect_key($group['options'], $wanted);
            if (count($picked) < $group['min'] || ($group['max'] !== null && count($picked) > $group['max'])) {
                return null;
            }
            foreach ($picked as $id => $option) {
                $chosen[] = ['id' => $id, 'group_name' => $group['name'], 'name' => $option['name'], 'price_delta' => $option['price_delta']];
                unset($wanted[$id]);
            }
        }

        return $wanted === [] ? $chosen : null;
    }
}
