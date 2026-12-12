<?php

namespace App\Http\Controllers;

use App\Deadlines\DeadlineBoard;
use App\Deadlines\DeadlineItem;
use App\Enums\DeadlineType;
use App\Enums\Urgency;
use App\Models\Contract;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Deadlines in the "needs attention" list: overdue ones and those within this many days. */
    public const ATTENTION_DAYS = 30;

    /** Automatic renewals shown in the "upcoming renewals" list. */
    public const RENEWAL_DAYS = 90;

    public function __invoke(Request $request, DeadlineBoard $board): View
    {
        $user = $request->user();
        $today = today();
        $actionable = [DeadlineType::Notice, DeadlineType::Decision, DeadlineType::Expiry, DeadlineType::Review];
        $open = $board->open($user, $today, 365, $actionable);
        $urgency = fn (DeadlineItem $i) => $i->deadline->urgency($today);

        $settings = Setting::current();

        return view('dashboard', [
            'today' => $today,
            'attention' => $open->filter(fn (DeadlineItem $i) => $i->deadline->date->lessThanOrEqualTo($today->addDays(self::ATTENTION_DAYS))),
            'renewals' => $board->open($user, $today, self::RENEWAL_DAYS, [DeadlineType::Renewal]),
            'counts' => [
                'overdue' => $open->filter(fn ($i) => $urgency($i) === Urgency::Overdue)->count(),
                'soon' => $open->filter(fn ($i) => in_array($urgency($i), [Urgency::Today, Urgency::Soon], true))->count(),
                'upcoming' => $open->filter(fn ($i) => $urgency($i) === Urgency::Upcoming)->count(),
                'active' => DeadlineBoard::visibleOpenContracts(Contract::query(), $user)->count(),
            ],
            // Drafts made from other apps wait for someone to check and activate them.
            'drafts' => DeadlineBoard::visibleDrafts(Contract::query(), $user)->count(),
            'settings' => $settings,
            'schedulerStale' => $settings->last_reminder_run_at === null || $settings->last_reminder_run_at->lessThan(now()->subHours(36)),
        ]);
    }
}
