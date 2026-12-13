<?php

namespace App\Http\Controllers\Api;

use App\Deadlines\Deadline;
use App\Deadlines\ReminderPlanner;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\Setting;
use App\Models\User;
use App\Oidc\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/suite/notifications?since=: the person's notifications for the bell of the JSP-IT Business Suite dashboard
 * (integration contract 1). They are the deadline reminders that the reminder emails send, one notification per
 * deadline, for the same people: the contract's owner, and the administrators for a contract without an active owner
 * or other recipients. Unlike the emails, they do not depend on email: they are there whether the email was sent,
 * failed, or email reminders are off.
 *
 * - A reminder step of a notice, renewal decision, end or review date (the contract's reminder days, or the default
 *   ones, as the emails use them): id `reminder:<contract>:<type>:<date>`, time the start of the day the step was
 *   reached (but not before the contract was added), severity `warning`, `danger` on the day itself. Each later step
 *   gives the same id a later time, so the dashboard shows it as unread again.
 * - A date that has passed while the deadline still needs attention (the contract has not been ended, notice not given
 *   or the review date not moved): id `reminder:<contract>:<type>:<date>:passed`, time the start of the next day,
 *   severity `danger`.
 *
 * A contract without reminder days has no notifications, as it has no reminder emails.
 *
 * The endpoint follows the JSP-IT interoperability standard 1.0.0: errors are {"error", "message"} with the message in
 * the language of Accept-Language.
 */
class SuiteNotificationsController extends SuiteController
{
    public const MAX_ITEMS = 100;

    /** Days back without `since`. */
    public const DEFAULT_DAYS = 30;

    /** The kinds of notification, one for each kind of deadline that has reminders. */
    public const KINDS = [
        'notice' => 'notice_reminder',
        'decision' => 'decision_reminder',
        'expiry' => 'expiry_reminder',
        'review' => 'review_reminder',
    ];

    /** RFC 3339 date and time, e.g. 2026-11-12T08:00:00Z or 2026-11-12T10:00:00.5+02:00. */
    private const SINCE = '/^(\d{4})-(\d{2})-(\d{2})[Tt](\d{2}):(\d{2}):(\d{2})(\.\d{1,9})?([Zz]|[+-](\d{2}):(\d{2}))$/';

    public function __invoke(Request $request, ReminderPlanner $planner): JsonResponse
    {
        $locale = $this->locale($request);
        $user = $this->person($request);
        if ($user instanceof JsonResponse) {
            return $this->refusal($user, $locale);
        }
        $since = self::since($request->query('since'));
        if ($since === false) {
            return $this->problem(400, 'validation', __('sso.notifications.since', [], $locale));
        }
        $since ??= CarbonImmutable::now()->subDays(self::DEFAULT_DAYS);

        $kinds = array_map(fn (string $kind) => ['id' => $kind, 'label' => __('sso.notifications.kinds.'.$kind, [], $locale)], array_values(self::KINDS));

        return $this->answer(['kinds' => $kinds, 'items' => $this->items($user, $planner, $since, $locale)]);
    }

    /**
     * The `since` parameter: the time, null when it is not given, or false when it is not an RFC 3339 date and time.
     * A `+` that a caller forgot to encode arrives as a space and is read as `+`.
     */
    public static function since(mixed $value): CarbonImmutable|false|null
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            return false;
        }
        $value = (string) preg_replace('/ (\d{2}:\d{2})$/', '+$1', $value);
        if (preg_match(self::SINCE, $value, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59 || (isset($m[9]) && ((int) $m[9] > 23 || (int) $m[10] > 59))) {
            return false;
        }

        return CarbonImmutable::parse(strtoupper($value));
    }

    /**
     * The person's notifications from $since up to now, newest first, at most MAX_ITEMS.
     *
     * @return list<array<string, mixed>>
     */
    private function items(User $user, ReminderPlanner $planner, CarbonImmutable $since, string $locale): array
    {
        $zone = (string) config('app.timezone');
        $now = CarbonImmutable::now($zone);
        $today = $now->startOfDay();
        $settings = Setting::current();
        $rows = [];

        foreach ($this->contracts($user) as $contract) {
            $offsets = $contract->reminderOffsets($settings);
            if ($offsets === []) {
                continue;
            }
            foreach ($contract->schedule($today)->deadlines as $deadline) {
                if (! isset(self::KINDS[$deadline->type->value])) {
                    continue;
                }
                $row = $this->notification($user, $contract, $deadline, $offsets, $planner, $today, $locale);
                if ($row !== null && $row['at']->greaterThanOrEqualTo($since) && $row['at']->lessThanOrEqualTo($now)) {
                    $rows[] = $row;
                }
            }
        }

        usort($rows, fn (array $a, array $b) => [$b['at']->getTimestamp(), $a['item']['id']] <=> [$a['at']->getTimestamp(), $b['item']['id']]);

        return array_map(fn (array $row) => $row['item'], array_slice($rows, 0, self::MAX_ITEMS));
    }

    /**
     * The notification of a deadline today, or null when no reminder step has been reached yet.
     *
     * @param  list<int>  $offsets
     * @return array{at: CarbonImmutable, item: array<string, mixed>}|null
     */
    private function notification(User $user, Contract $contract, Deadline $deadline, array $offsets, ReminderPlanner $planner, CarbonImmutable $today, string $locale): ?array
    {
        $type = $deadline->type->value;
        $date = CarbonImmutable::parse($deadline->date->toDateString(), $today->getTimezone())->startOfDay();
        $daysLeft = $deadline->daysFrom($today);
        if ($daysLeft < 0) {
            $passed = true;
            $at = $date->addDay();
            $severity = 'danger';
        } else {
            $offset = $planner->dueOffset($date, $offsets, $today);
            if ($offset === null) {
                return null;
            }
            $passed = false;
            // A contract added after the step was reached got its reminder when it was added.
            $at = $date->subDays($offset)->max($contract->created_at->setTimezone($today->getTimezone()));
            $severity = $daysLeft === 0 ? 'danger' : 'warning';
        }

        $dateText = $locale === 'fi' ? $date->format('j.n.Y') : $date->format('j M Y');
        $title = __('sso.notifications.'.($passed ? 'passed' : 'due').'.'.$type, ['date' => $dateText, 'title' => $contract->title], $locale);
        $detail = implode(' · ', array_filter([
            $contract->partner?->name,
            $contract->owner_id === $user->id ? null : __('sso.notifications.no_owner', [], $locale),
        ]));

        $item = [
            'id' => 'reminder:'.$contract->id.':'.$type.':'.$date->toDateString().($passed ? ':passed' : ''),
            'kind' => self::KINDS[$type],
            'severity' => $severity,
            'title' => self::clip($title, 160),
        ];
        if ($detail !== '') {
            $item['detail'] = self::clip($detail, 200);
        }

        return ['at' => $at, 'item' => $item + ['time' => $at->toRfc3339String(), 'url' => Settings::baseUrl().route('contracts.show', $contract, false)]];
    }

    /**
     * The running contracts whose reminders reach the person, as the reminder emails choose their recipients: the
     * person's own contracts, and for an administrator the real contracts that have no active owner and no other
     * addresses to remind. Every one of them the person can open in the application.
     *
     * @return list<Contract>
     */
    private function contracts(User $user): array
    {
        return Contract::query()
            ->current()
            ->whereIn('status', ContractStatus::runningValues())
            ->where(function (Builder $query) use ($user) {
                $query->where('owner_id', $user->id);
                if ($user->isAdmin()) {
                    $query->orWhere(fn (Builder $q) => $q->where('demo', false)->where(fn (Builder $q) => $q
                        ->whereNull('owner_id')
                        ->orWhereHas('owner', fn (Builder $owner) => $owner->where('is_active', false)->orWhere('demo', true))));
                }
            })
            ->with(['partner'])
            ->orderBy('id')
            ->get()
            ->filter(fn (Contract $c) => $c->owner_id === $user->id
                || array_filter($c->notifyEmailList(), fn (string $email) => ! str_ends_with($email, '.invalid')) === [])
            ->values()
            ->all();
    }

    /** The answer of person() (401, 403 or 503) in the shape of the interoperability standard. */
    private function refusal(JsonResponse $response, string $locale): JsonResponse
    {
        $challenge = $response->headers->get('WWW-Authenticate');
        $code = str_contains((string) $challenge, 'invalid_token') ? 'invalid_token' : 'unauthorized';

        return match ($response->getStatusCode()) {
            401 => $this->problem(401, $code, __('sso.drafts.errors.'.$code, [], $locale), $challenge),
            503 => $this->problem(503, 'unavailable', __('sso.drafts.errors.unavailable', [], $locale)),
            default => $this->problem(403, 'forbidden', __('sso.directory.forbidden', [], $locale)),
        };
    }

    private function problem(int $status, string $code, string $message, ?string $challenge = null): JsonResponse
    {
        $response = response()->json(['error' => $code, 'message' => $message], $status)->header('Cache-Control', 'no-store');

        return $challenge === null ? $response : $response->header('WWW-Authenticate', $challenge);
    }
}
