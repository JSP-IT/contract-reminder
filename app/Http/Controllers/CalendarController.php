<?php

namespace App\Http\Controllers;

use App\Deadlines\DeadlineBoard;
use App\Deadlines\DeadlineItem;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Month calendar of deadlines, including the projected deadlines of future renewal terms. */
class CalendarController extends Controller
{
    public function __invoke(Request $request, DeadlineBoard $board): View
    {
        $month = today()->startOfMonth();
        $requested = (string) $request->query('month', '');
        if (preg_match('/^(19|20|21)\d{2}-(0[1-9]|1[0-2])$/', $requested) === 1) {
            $month = CarbonImmutable::createFromFormat('!Y-m', $requested) ?: $month;
        }

        // Weeks start on Monday. The grid covers whole weeks around the month.
        $gridStart = $month->startOfWeek(CarbonImmutable::MONDAY);
        $gridEnd = $month->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY)->startOfDay();
        $items = $board->between($request->user(), $gridStart, $gridEnd);
        $byDate = $items->groupBy(fn (DeadlineItem $i) => $i->deadline->date->toDateString());

        $weeks = [];
        for ($day = $gridStart; $day->lessThanOrEqualTo($gridEnd); $day = $day->addDay()) {
            $weeks[intdiv((int) $gridStart->diffInDays($day), 7)][] = $day;
        }

        return view('calendar', [
            'month' => $month,
            'weeks' => $weeks,
            'byDate' => $byDate,
            'monthItems' => $items->filter(fn (DeadlineItem $i) => $i->deadline->date->isSameMonth($month))->values(),
            'today' => today(),
        ]);
    }
}
