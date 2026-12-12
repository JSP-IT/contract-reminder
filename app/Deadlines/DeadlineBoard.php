<?php

namespace App\Deadlines;

use App\Enums\ContractStatus;
use App\Enums\DeadlineType;
use App\Models\Contract;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Deadlines across all contracts a user may see, for the dashboard, the deadline list and the calendar. */
final class DeadlineBoard
{
    public function __construct(private readonly DeadlineCalculator $calculator) {}

    /**
     * Open deadlines (passed ones that still need attention included), earliest first.
     *
     * @param  int|null  $withinDays  Only deadlines up to this many days from today; overdue ones are always included.
     * @param  list<DeadlineType>|null  $types
     * @return Collection<int, DeadlineItem>
     */
    public function open(User $user, CarbonImmutable $today, ?int $withinDays = null, ?array $types = null): Collection
    {
        $limit = $withinDays === null ? null : $today->addDays($withinDays);

        return $this->contracts($user)
            ->flatMap(fn (Contract $c) => array_map(fn (Deadline $d) => new DeadlineItem($c, $d), $this->calculator->schedule($c->terms(), $today)->deadlines))
            ->filter(fn (DeadlineItem $i) => ($limit === null || $i->deadline->date->lessThanOrEqualTo($limit))
                && ($types === null || in_array($i->deadline->type, $types, true)))
            ->sortBy(fn (DeadlineItem $i) => [$i->deadline->date->getTimestamp(), $i->contract->title])
            ->values();
    }

    /**
     * All deadlines between two dates, including future renewal terms.
     *
     * @return Collection<int, DeadlineItem>
     */
    public function between(User $user, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return $this->contracts($user)
            ->flatMap(fn (Contract $c) => array_map(fn (Deadline $d) => new DeadlineItem($c, $d), $this->calculator->between($c->terms(), $from, $to)))
            ->sortBy(fn (DeadlineItem $i) => [$i->deadline->date->getTimestamp(), $i->contract->title])
            ->values();
    }

    /** @return Collection<int, Contract> */
    private function contracts(User $user): Collection
    {
        return Contract::query()
            ->visibleTo($user)
            ->current()
            ->whereIn('status', ContractStatus::runningValues())
            ->with(['partner', 'category', 'owner'])
            ->orderBy('title')
            ->get();
    }

    /**
     * The contracts in force that the user may see: active or with notice given, not drafts.
     *
     * @param  Builder<Contract>  $query
     * @return Builder<Contract>
     */
    public static function visibleOpenContracts(Builder $query, User $user): Builder
    {
        return $query->visibleTo($user)->current()->whereIn('status', ContractStatus::runningValues());
    }

    /**
     * The drafts that the user may see, waiting to be checked and activated.
     *
     * @param  Builder<Contract>  $query
     * @return Builder<Contract>
     */
    public static function visibleDrafts(Builder $query, User $user): Builder
    {
        return $query->visibleTo($user)->current()->where('status', ContractStatus::Draft->value);
    }
}
