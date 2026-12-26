<?php

namespace App\Http\Controllers\Api;

use App\Deadlines\DeadlineBoard;
use App\Deadlines\DeadlineItem;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Oidc\InvalidToken;
use App\Oidc\LinkingRefused;
use App\Oidc\OidcClient;
use App\Oidc\ProviderUnavailable;
use App\Oidc\Settings;
use App\Oidc\UserLinker;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the JSP-IT Business Suite endpoints (integration contract 1) share: the person from the bearer access token, the
 * language from Accept-Language, the uncached JSON answers, the day and time zone of a request and the items of the
 * feed, whose deadline items the agenda shares. The endpoints are there only with single sign-on on.
 */
abstract class SuiteController extends Controller
{
    public const CONTRACT = 1;

    public const MAX_FEED_ITEMS = 50;

    /**
     * Deadlines on the agenda, most important first, with their tone until the day has passed. Renewals only follow a
     * missed notice deadline.
     */
    private const AGENDA_TONES = [
        'notice' => 'danger',
        'decision' => 'danger',
        'expiry' => 'warning',
        'review' => 'warning',
    ];

    public function __construct(private readonly OidcClient $oidc, private readonly UserLinker $linker) {}

    /** The person the access token belongs to, or the error response (401, 403 or 503) to give instead. */
    protected function person(Request $request): User|JsonResponse
    {
        abort_unless(Settings::enabled(), 404);

        $token = $request->bearerToken();
        if ($token === null || trim($token) === '') {
            return $this->error(401, 'missing bearer token', 'Bearer');
        }
        try {
            $claims = $this->oidc->verifyAccessToken(trim($token));
        } catch (ProviderUnavailable) {
            return $this->error(503, 'single sign-on provider is not reachable');
        } catch (InvalidToken) {
            return $this->error(401, 'invalid token', 'Bearer error="invalid_token"');
        }

        $role = UserRole::fromProviderRoles($claims->roles);
        if ($role === null) {
            return $this->error(403, 'no access');
        }
        try {
            $user = $this->linker->link($claims, $role);
        } catch (LinkingRefused) {
            return $this->error(403, 'no access');
        }
        if (! $user->is_active) {
            return $this->error(403, 'no access');
        }

        return $user;
    }

    /** The person of the token if they are an administrator, otherwise the error response (403 for other roles). */
    protected function administrator(Request $request): User|JsonResponse
    {
        $user = $this->person($request);
        if ($user instanceof JsonResponse || $user->isAdmin()) {
            return $user;
        }

        return $this->error(403, 'no access');
    }

    /** The language for the labels: the best match of Accept-Language, or the application's default language. */
    protected function locale(Request $request): string
    {
        return (string) $request->getPreferredLanguage([config('app.locale'), ...array_diff(config('app.supported_locales'), [config('app.locale')])]);
    }

    /** @param array<string, mixed> $data */
    protected function answer(array $data): JsonResponse
    {
        return response()->json(['contract' => self::CONTRACT, 'app' => Settings::clientId(), ...$data])->header('Cache-Control', 'no-store');
    }

    /**
     * The day of the feed: `date` (YYYY-MM-DD) in the IANA time zone `tz`, by default today in the application's time
     * zone. Gives the start of the day in that zone, or the 400 response for an invalid date or time zone.
     */
    protected function day(Request $request): CarbonImmutable|JsonResponse
    {
        $zone = $this->zone($request);
        if ($zone instanceof JsonResponse) {
            return $zone;
        }

        return self::date($request->query('date', CarbonImmutable::now($zone)->toDateString()), $zone) ?? $this->error(400, 'invalid date');
    }

    /**
     * The time zone of the request: the IANA time zone `tz`, by default the application's time zone, or the 400
     * response for an invalid one.
     */
    protected function zone(Request $request): string|JsonResponse
    {
        $zone = $request->query('tz', config('app.timezone'));
        if (! is_string($zone) || ! in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            return $this->error(400, 'invalid tz');
        }

        return $zone;
    }

    /** The start of the day $date (YYYY-MM-DD) in the time zone, or null when $date is not a valid date. */
    protected static function date(mixed $date, string $zone): ?CarbonImmutable
    {
        if (! is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return CarbonImmutable::parse($date, $zone)->startOfDay();
    }

    /**
     * The part of the day that has passed, for activity, as stored times (the application's time zone) to compare
     * with in queries; null when the day has not started yet.
     *
     * @return array{string, string}|null
     */
    protected static function passed(CarbonImmutable $day): ?array
    {
        $until = CarbonImmutable::now()->min($day->addDay()->subSecond());

        return $until->lessThan($day) ? null : [self::stored($day), self::stored($until)];
    }

    /** A time as stored in the database: in the application's time zone. */
    protected static function stored(CarbonImmutable $time): string
    {
        return $time->setTimezone((string) config('app.timezone'))->toDateTimeString();
    }

    /**
     * The agenda items of the days from $from to $to (the starts of the days in the requested time zone): the
     * notice, renewal decision, end and review deadlines of the contracts the person can see, as in the calendar, all
     * day. Renewal dates are left out, as on the dashboard. The feed and the agenda endpoint share these items, so an
     * item has the same id in both: the contract, the kind of deadline and the date.
     *
     * A passed deadline is `danger` as long as the dashboard counts it as overdue. What no longer needs attention, such
     * as the notice deadline of a term that has been renewed since, is `neutral`. The person's own are the contracts
     * they own, as in the deadline list's "only mine".
     *
     * The sort key puts the person's own contracts first within a day, then the most important kind of deadline.
     *
     * @return list<array{sort: array<int, int|string>, item: array<string, mixed>}>
     */
    protected function deadlines(User $user, DeadlineBoard $board, CarbonImmutable $from, CarbonImmutable $to, string $locale): array
    {
        // Deadlines are calendar dates.
        $calendar = fn (CarbonImmutable $day) => CarbonImmutable::parse($day->toDateString())->startOfDay();
        $order = array_keys(self::AGENDA_TONES);
        $today = today();

        return $board->between($user, $calendar($from), $calendar($to))
            ->filter(fn (DeadlineItem $i) => isset(self::AGENDA_TONES[$i->deadline->type->value]))
            ->map(function (DeadlineItem $i) use ($user, $from, $order, $today, $locale) {
                $type = $i->deadline->type->value;
                $date = $i->deadline->date->toDateString();
                $time = CarbonImmutable::parse($date, $from->getTimezone())->startOfDay();
                $mine = $i->contract->owner_id === $user->id;
                $tone = match (true) {
                    $i->deadline->date->greaterThan($today) => self::AGENDA_TONES[$type],
                    ! $i->isOpen($today) => 'neutral',
                    $i->deadline->date->lessThan($today) => 'danger',
                    default => self::AGENDA_TONES[$type],
                };

                return [
                    'sort' => [$time->getTimestamp(), $mine ? 0 : 1, (int) array_search($type, $order, true), $i->contract->title],
                    'item' => $this->feedItem(
                        'deadline:'.$i->contract->id.':'.$type.':'.$date,
                        'agenda',
                        $time,
                        true,
                        __('sso.feed.'.$type, ['title' => $i->contract->title], $locale),
                        implode(' · ', array_filter([
                            $i->contract->partner?->name,
                            $i->contract->owner === null ? null : __('sso.feed.owner', ['name' => $i->contract->owner->name], $locale),
                        ])),
                        $tone,
                        route('contracts.show', $i->contract, false),
                        $mine,
                    ),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The items of the rows in the order of their sort keys (the time first), at most $max. When there are more, the
     * person's own items are kept before the others' (the payments of the cash flow are nobody's own).
     *
     * @param  list<array{sort: array<int, int|string>, item: array<string, mixed>}>  $rows
     * @return list<array<string, mixed>>
     */
    protected static function sorted(array $rows, int $max): array
    {
        $order = fn (array $a, array $b) => $a['sort'] <=> $b['sort'];
        usort($rows, $order);
        if (count($rows) > $max) {
            usort($rows, fn (array $a, array $b) => ($b['item']['mine'] ?? false) <=> ($a['item']['mine'] ?? false));
            $rows = array_slice($rows, 0, $max);
            usort($rows, $order);
        }

        return array_map(fn (array $row) => $row['item'], $rows);
    }

    /**
     * The feed answer: the items in the order of their sort keys (the time first), at most MAX_FEED_ITEMS.
     *
     * @param  list<array{sort: array<int, int|string>, item: array<string, mixed>}>  $rows
     */
    protected function feed(CarbonImmutable $day, array $rows): JsonResponse
    {
        return $this->answer(['date' => $day->toDateString(), 'items' => self::sorted($rows, self::MAX_FEED_ITEMS)]);
    }

    /**
     * An item of the feed. The times are given in the requested time zone; $path is the item's page in the application,
     * and $mine tells whether the item is the person's own.
     *
     * @return array<string, mixed>
     */
    protected function feedItem(string $id, string $kind, CarbonImmutable $time, bool $allDay, string $title, ?string $detail, string $tone, string $path, bool $mine, ?CarbonImmutable $end = null): array
    {
        $item = ['id' => $id, 'kind' => $kind, 'time' => $time->toRfc3339String()];
        if ($end !== null) {
            $item['end'] = $end->toRfc3339String();
        }
        $item += ['allDay' => $allDay, 'title' => self::clip($title, 160)];
        if ($detail !== null && trim($detail) !== '') {
            $item['detail'] = self::clip($detail, 200);
        }

        return $item + ['tone' => $tone, 'url' => Settings::baseUrl().$path, 'mine' => $mine];
    }

    /** Plain text on one line, at most $max characters. */
    protected static function clip(string $text, int $max): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)).'…';
    }

    protected function error(int $status, string $message, ?string $challenge = null): JsonResponse
    {
        $response = response()->json(['message' => $message], $status)->header('Cache-Control', 'no-store');

        return $challenge === null ? $response : $response->header('WWW-Authenticate', $challenge);
    }
}
