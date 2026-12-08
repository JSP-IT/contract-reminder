<?php

namespace App\Http\Controllers\Api;

use App\Deadlines\DeadlineBoard;
use App\Deadlines\DeadlineItem;
use App\Enums\DeadlineType;
use App\Enums\Urgency;
use App\Models\Contract;
use App\Models\User;
use App\Oidc\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/summary: the numbers that the JSP-IT Business Suite dashboard shows for this application (integration
 * contract 1). The caller sends the person's access token from the provider; the numbers are counted with the
 * person's own permissions, exactly as the dashboard and the deadline list count them.
 */
class SuiteSummaryController extends SuiteController
{
    /** Days ahead that the "within 30 days" items count, like the dashboard's "needs attention" list. */
    public const DAYS = 30;

    public function __invoke(Request $request, DeadlineBoard $board): JsonResponse
    {
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $user;
        }

        return $this->answer(['items' => $this->items($user, $board, $this->locale($request))]);
    }

    /** @return list<array{id: string, label: string, value: int, tone: string, url: string}> */
    private function items(User $user, DeadlineBoard $board, string $locale): array
    {
        $today = today();
        // The same deadlines as on the dashboard: those that need action, overdue ones included.
        $open = $board->open($user, $today, self::DAYS, [DeadlineType::Notice, DeadlineType::Decision, DeadlineType::Expiry, DeadlineType::Review]);
        $urgency = fn (DeadlineItem $i) => $i->deadline->urgency($today);
        $overdue = $open->filter(fn (DeadlineItem $i) => $urgency($i) === Urgency::Overdue)->count();
        $upcoming = $open->reject(fn (DeadlineItem $i) => $urgency($i) === Urgency::Overdue);
        $notice = $upcoming->filter(fn (DeadlineItem $i) => $i->deadline->type === DeadlineType::Notice)->count();
        $active = DeadlineBoard::visibleOpenContracts(Contract::query(), $user)->count();

        $base = Settings::baseUrl();
        $item = fn (string $id, int $value, string $tone, string $path) => [
            'id' => $id,
            'label' => __('sso.summary.'.$id, [], $locale),
            'value' => $value,
            'tone' => $value === 0 ? 'neutral' : $tone,
            'url' => $base.$path,
        ];

        return [
            $item('overdue', $overdue, 'danger', route('deadlines', ['range' => self::DAYS], false)),
            $item('notice_due', $notice, 'warning', route('deadlines', ['range' => self::DAYS, 'type' => DeadlineType::Notice->value], false)),
            $item('due_soon', $upcoming->count(), 'warning', route('deadlines', ['range' => self::DAYS], false)),
            $item('active_contracts', $active, 'neutral', route('contracts.index', [], false)),
        ];
    }
}
