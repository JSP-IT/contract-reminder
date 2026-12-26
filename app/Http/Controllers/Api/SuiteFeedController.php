<?php

namespace App\Http\Controllers\Api;

use App\Deadlines\DeadlineBoard;
use App\Models\Contract;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/feed: the person's day for the "Today" feed of the JSP-IT Business Suite dashboard (integration
 * contract 1). Agenda: the deadlines on the day of the contracts the person can see, as in the calendar, the
 * person's own contracts first. Activity: the contracts the person can see that were added during the day.
 */
class SuiteFeedController extends SuiteController
{
    public function __invoke(Request $request, DeadlineBoard $board): JsonResponse
    {
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $day = $this->day($request);
        if ($day instanceof JsonResponse) {
            return $day;
        }

        $locale = $this->locale($request);

        return $this->feed($day, [...$this->deadlines($user, $board, $day, $day, $locale), ...$this->added($user, $day, $locale)]);
    }

    /**
     * The contracts the person can see that were added during the day, up to now.
     *
     * @return list<array{sort: array<int, int|string>, item: array<string, mixed>}>
     */
    private function added(User $user, CarbonImmutable $day, string $locale): array
    {
        $passed = self::passed($day);
        if ($passed === null) {
            return [];
        }

        return Contract::query()
            ->visibleTo($user)
            ->with('creator')
            ->whereBetween('created_at', $passed)
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(self::MAX_FEED_ITEMS)
            ->get()
            ->map(function (Contract $c) use ($user, $day, $locale) {
                $at = $c->created_at->setTimezone($day->getTimezone());

                return [
                    'sort' => [$at->getTimestamp(), 0, 0, $c->title],
                    'item' => $this->feedItem(
                        'contract:'.$c->id.':added',
                        'activity',
                        $at,
                        false,
                        __('sso.feed.added', ['title' => $c->title], $locale),
                        $c->creator === null ? null : __('sso.feed.added_by', ['name' => $c->creator->name], $locale),
                        'neutral',
                        route('contracts.show', $c, false),
                        in_array($user->id, [$c->owner_id, $c->created_by], true),
                    ),
                ];
            })
            ->values()
            ->all();
    }
}
