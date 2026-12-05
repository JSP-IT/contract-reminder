<?php

namespace App\Http\Controllers;

use App\Deadlines\DeadlineBoard;
use App\Deadlines\DeadlineItem;
use App\Enums\DeadlineType;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** All open deadlines as a list. */
class DeadlineController extends Controller
{
    public const RANGES = [30, 90, 365];

    public function __invoke(Request $request, DeadlineBoard $board): View
    {
        $range = in_array($request->integer('range'), self::RANGES, true) ? $request->integer('range') : 90;
        $type = DeadlineType::tryFrom((string) $request->query('type'));
        $mine = $request->query('owner') === 'me';
        $user = $request->user();

        $items = $board->open($user, today(), $range, $type ? [$type] : null)
            ->when($mine, fn ($c) => $c->filter(fn (DeadlineItem $i) => $i->contract->owner_id === $user->id)->values());

        return view('deadlines', [
            'items' => $items,
            'range' => $range,
            'type' => $type,
            'mine' => $mine,
            'today' => today(),
        ]);
    }
}
