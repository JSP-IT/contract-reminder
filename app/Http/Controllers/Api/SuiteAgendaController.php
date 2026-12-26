<?php

namespace App\Http\Controllers\Api;

use App\Deadlines\DeadlineBoard;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/agenda?from=YYYY-MM-DD&to=YYYY-MM-DD&tz=<IANA zone>: the agenda items of the feed for every day of a
 * range (integration contract 1), for the calendars of the JSP-IT Business Suite. The same items, ids and permissions
 * as in the feed: the notice, renewal decision, end and review deadlines of the contracts the person can see.
 *
 * `scope=all` asks for everything that the app's own numbers count. That is what the agenda always has, because the
 * dashboard and the deadline list count every contract the person can see, so the parameter changes nothing here.
 */
class SuiteAgendaController extends SuiteController
{
    /** The longest range, in days including both ends. */
    public const MAX_DAYS = 92;

    public const MAX_ITEMS = 500;

    public function __invoke(Request $request, DeadlineBoard $board): JsonResponse
    {
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }
        $zone = $this->zone($request);
        if ($zone instanceof JsonResponse) {
            return $zone;
        }
        $from = self::date($request->query('from'), $zone);
        if ($from === null) {
            return $this->error(400, 'invalid from');
        }
        $to = self::date($request->query('to'), $zone);
        if ($to === null) {
            return $this->error(400, 'invalid to');
        }
        // Counted in calendar days (in UTC), so that a change to or from summer time does not count.
        $days = (int) round(CarbonImmutable::parse($from->toDateString(), 'UTC')->diffInDays(CarbonImmutable::parse($to->toDateString(), 'UTC'), false)) + 1;
        if ($days < 1 || $days > self::MAX_DAYS) {
            return $this->error(400, 'invalid range');
        }

        // Sorted by time, then by id.
        $rows = array_map(
            fn (array $row) => ['sort' => [$row['sort'][0], $row['item']['id']], 'item' => $row['item']],
            $this->deadlines($user, $board, $from, $to, $this->locale($request)),
        );

        return $this->answer([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'items' => self::sorted($rows, self::MAX_ITEMS),
        ]);
    }
}
