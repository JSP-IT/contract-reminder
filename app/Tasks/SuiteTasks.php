<?php

namespace App\Tasks;

use App\Deadlines\Deadline;
use App\Directory\Directory;
use App\Enums\DeadlineType;
use App\Models\Contract;
use App\Models\DeadlineTask;
use App\Models\User;
use App\Oidc\SessionTokens;
use App\Oidc\Settings;
use App\Support\Format;
use App\Support\SuiteApps;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A contract's deadlines as tasks in other apps of JSP-IT Business Suite (SUITE_TASK_URLS), such as a one-off checklist
 * in Business Checklists or a task in an onboarding of Employee Onboarding, through their task endpoints (integration
 * contract 1): where a task can go (GET /api/suite/tasks/targets), sending it (POST /api/suite/tasks) and how it is
 * doing (GET /api/suite/tasks?ids=).
 *
 * Every call goes from the server with the signed-in person's own access token, so the other app applies their own
 * role there: 5 seconds at most, redirects are not followed, and several apps are asked in parallel, one failing never
 * hiding the others. The answers are not trusted: their contract, app, types and lengths are checked, text is shown
 * as plain text and only http and https addresses are linked.
 *
 * Sending is idempotent: the Idempotency-Key `contract-reminder:deadline:<contract>:<type>:<date>:<app>` gives the
 * task created the first time. The status is asked when someone who may change the contract opens its page, at most
 * once a minute for each task and only until the task is done or cancelled. A done review task finishes the review
 * here, once: the review date is removed from the contract if it has not been changed since. The other deadlines
 * have no single "done" (notice may or may not be given, a renewal may or may not be agreed), so their tasks only
 * show their status.
 */
final class SuiteTasks
{
    public const TARGETS_PATH = '/api/suite/tasks/targets';

    public const TASKS_PATH = '/api/suite/tasks';

    /** Seconds to wait for another app. */
    public const TIMEOUT = 5;

    /** Each task is asked about at most once in this many seconds. */
    public const STATUS_INTERVAL = 60;

    /** At most this many task ids in one status request, as the contract allows. */
    public const STATUS_BATCH = 50;

    /** At most this many tasks of a contract are asked about when its page is opened. */
    public const MAX_REFRESH = 100;

    public const MAX_TARGETS = 100;

    public const TITLE_MAX = 160;

    public const DETAIL_MAX = 2000;

    public const SOURCE_TITLE_MAX = 200;

    /** The deadlines that can be sent. A renewal date follows from a missed notice deadline, which is sent instead. */
    public const TYPES = [DeadlineType::Notice, DeadlineType::Decision, DeadlineType::Expiry, DeadlineType::Review];

    public const OK = 'ok';

    /** The session has no usable tokens, or the other app did not accept the token. */
    public const SIGN_IN = 'sign_in';

    /** The person may not add tasks in the other app. */
    public const FORBIDDEN = 'forbidden';

    /** The other app's version has no task endpoints. */
    public const UNSUPPORTED = 'unsupported';

    /** The other app did not answer, or answered something else than the contract says. */
    public const UNREACHABLE = 'unreachable';

    /** The chosen target is gone in the other app. */
    public const NOT_FOUND = 'not_found';

    /** No configured address answers as the chosen app. */
    public const UNKNOWN_APP = 'unknown_app';

    private const ID = '/^[A-Za-z0-9_.:-]{1,80}$/';

    private const APP = '/^[a-z0-9-]{1,40}$/';

    /** Which configured address answered as which app, and the app's name, learned from the answers. */
    private const APPS_CACHE = 'suite-tasks.apps';

    public function __construct(private readonly SessionTokens $tokens) {}

    /** "Send as a task" is available: SUITE_TASK_URLS is set and single sign-on is on. */
    public static function enabled(): bool
    {
        return Settings::tasksEnabled();
    }

    /** Whether the person may send the contract's deadlines as tasks: they may change it and it is not archived. */
    public static function allowed(User $user, Contract $contract): bool
    {
        return self::enabled() && ! $contract->isArchived() && Gate::forUser($user)->allows('update', $contract);
    }

    /**
     * The contract's current deadlines that can be sent as tasks.
     *
     * @return list<Deadline>
     */
    public static function sendable(Contract $contract): array
    {
        return array_values(array_filter($contract->schedule()->deadlines, fn (Deadline $d) => in_array($d->type, self::TYPES, true)));
    }

    /** The key of a deadline in the address of the form and in the task records: `<type>:<YYYY-MM-DD>`. */
    public static function key(Deadline $deadline): string
    {
        return $deadline->type->value.':'.$deadline->date->toDateString();
    }

    /** The contract's current deadline with the key, if it can be sent. */
    public static function find(Contract $contract, mixed $key): ?Deadline
    {
        foreach (is_string($key) ? self::sendable($contract) : [] as $deadline) {
            if (self::key($deadline) === $key) {
                return $deadline;
            }
        }

        return null;
    }

    /** Asks every configured app, in parallel, where the person can send a task. */
    public function targets(Request $request): TaskTargets
    {
        $token = $this->tokens->accessToken($request);
        if ($token === null) {
            return new TaskTargets(true);
        }

        return $this->ask($token, app()->getLocale());
    }

    /**
     * Sends the contract's deadline as a task to the app's target and records it on the contract. Answers the state
     * (OK or why not) and, when sent, the record.
     *
     * @return array{state: string, name: string, task: DeadlineTask|null}
     */
    public function send(Request $request, Contract $contract, Deadline $deadline, string $app, string $target): array
    {
        $fail = fn (string $state, ?string $name = null) => ['state' => $state, 'name' => $name ?? $this->name($app), 'task' => null];
        if (preg_match(self::APP, $app) !== 1 || preg_match(self::ID, $target) !== 1) {
            return $fail(self::UNKNOWN_APP);
        }
        $token = $this->tokens->accessToken($request);
        if ($token === null) {
            return $fail(self::SIGN_IN);
        }
        $locale = app()->getLocale();
        $base = $this->known()[$app]['url'] ?? null;
        if ($base === null) {
            // The app's address is learned from its targets answer, as when the form was shown.
            $this->ask($token, $locale);
            $base = $this->known()[$app]['url'] ?? null;
        }
        if ($base === null) {
            return $fail(self::UNKNOWN_APP);
        }

        $body = self::body($contract, $deadline, $target);
        try {
            $response = self::request(Http::withOptions([]), $token, $locale)
                ->withHeaders(['Idempotency-Key' => self::idempotencyKey($contract, $deadline, $app)])
                ->post($base.self::TASKS_PATH, $body);
        } catch (Throwable $e) {
            Log::warning('The app that takes tasks is not reachable.', ['app' => $app, 'error' => $e::class]);

            return $fail(self::UNREACHABLE);
        }
        // The targets answer showed that the endpoint is there, so 404 means that the target is gone.
        if ($response->status() === 404) {
            return $fail(self::NOT_FOUND);
        }
        $state = self::state($response);
        if ($state !== self::OK) {
            if ($state === self::UNREACHABLE) {
                Log::warning('The app that takes tasks answered the task.', ['app' => $app, 'status' => $response->status()]);
            }

            return $fail($state);
        }
        $task = self::parseTask($response->json(), $app);
        if ($task === null) {
            Log::warning('The task answer does not have the expected shape.', ['app' => $app]);

            return $fail(self::UNREACHABLE);
        }

        /** @var User $user */
        $user = $request->user();
        $name = $this->name($app);
        $record = $this->remember($contract, $deadline, $app, $name, $task['id'], $task['title'] ?? $body['title'], $task['url'], $user);

        return ['state' => self::OK, 'name' => $name, 'task' => $record];
    }

    /**
     * Asks the other apps how the contract's tasks are doing and records it, for a person who may change the contract
     * and has a single sign-on token: only tasks that are not yet done or cancelled and were not asked about in the last
     * minute, in batches of 50 per app, the apps in parallel. A task the app no longer gives keeps what was known. Never
     * fails for the other apps. Answers the review tasks whose being done removed the contract's review date now.
     *
     * @return list<DeadlineTask>
     */
    public function refresh(Request $request, Contract $contract): array
    {
        $user = $request->user();
        if (! self::enabled() || ! $user instanceof User || ! SessionTokens::has($request) || ! Gate::forUser($user)->allows('update', $contract)) {
            return [];
        }
        $rows = $contract->deadlineTasks()->where('demo', false)
            ->where(fn ($q) => $q->whereNull('task_status')->orWhereNotIn('task_status', [DeadlineTask::DONE, DeadlineTask::CANCELLED]))
            ->where(fn ($q) => $q->whereNull('status_checked_at')->orWhere('status_checked_at', '<=', now()->subSeconds(self::STATUS_INTERVAL)))
            ->orderByDesc('sent_at')->orderByDesc('id')->limit(self::MAX_REFRESH)->get()
            ->filter(fn (DeadlineTask $row) => preg_match(self::ID, $row->task_id) === 1)->values();
        if ($rows->isEmpty()) {
            return [];
        }
        $token = $this->tokens->accessToken($request);
        if ($token === null) {
            return [];
        }
        $locale = app()->getLocale();
        if ($rows->contains(fn (DeadlineTask $row) => ! isset($this->known()[$row->app]))) {
            $this->ask($token, $locale);
        }
        $known = $this->known();
        // Whatever the answers, each task waits a minute before it is asked about again.
        DeadlineTask::query()->whereKey($rows->modelKeys())->update(['status_checked_at' => now()]);

        $batches = [];
        foreach ($rows->groupBy('app') as $app => $list) {
            if (! isset($known[$app])) {
                continue;
            }
            foreach ($list->chunk(self::STATUS_BATCH) as $chunk) {
                $batches[] = ['app' => (string) $app, 'url' => $known[$app]['url'], 'rows' => $chunk->values()];
            }
        }
        if ($batches === []) {
            return [];
        }
        $responses = Http::pool(function (Pool $pool) use ($batches, $token, $locale): array {
            $requests = [];
            foreach ($batches as $i => $batch) {
                $ids = $batch['rows']->pluck('task_id')->unique()->implode(',');
                $requests[] = self::request($pool->as('batch-'.$i), $token, $locale)->get($batch['url'].self::TASKS_PATH, ['ids' => $ids]);
            }

            return $requests;
        });

        $cleared = [];
        foreach ($batches as $i => $batch) {
            $response = $responses['batch-'.$i] ?? null;
            if (self::state($response) !== self::OK) {
                continue;
            }
            /** @var Response $response */
            $statuses = self::parseStatuses($response->json(), $batch['app']);
            if ($statuses === null) {
                Log::warning('The task status answer does not have the expected shape.', ['app' => $batch['app']]);

                continue;
            }
            foreach ($batch['rows'] as $row) {
                /** @var DeadlineTask $row */
                $status = $statuses[$row->task_id] ?? null;
                if ($status === null) {
                    continue;
                }
                $row->forceFill(['task_status' => $status['status'], 'task_done_at' => $status['doneAt']]);
                // The title and address as the app gives them now; one that does not fit keeps the earlier one.
                if ($status['title'] !== null) {
                    $row->task_title = $status['title'];
                }
                if ($status['url'] !== null) {
                    $row->task_url = $status['url'];
                }
                $row->save();
                if ($status['status'] === DeadlineTask::DONE && $this->finish($row)) {
                    $cleared[] = $row;
                }
            }
        }

        return $cleared;
    }

    /**
     * A done task finishes its deadline here, once. Only a review has such a "done": the review date is removed from
     * the contract, if it is still the date that was sent. Answers whether the contract changed.
     */
    private function finish(DeadlineTask $row): bool
    {
        if (DeadlineTask::query()->whereKey($row->id)->where('done_applied', false)->update(['done_applied' => true]) === 0) {
            return false;
        }
        $row->forceFill(['done_applied' => true])->syncOriginalAttribute('done_applied');
        if ($row->deadline_type !== DeadlineType::Review) {
            return false;
        }
        $contract = Contract::query()->find($row->contract_id);
        if ($contract === null || $contract->review_date?->toDateString() !== $row->deadline_on->toDateString()) {
            return false;
        }
        $contract->update(['review_date' => null]);

        return true;
    }

    /** Asks every configured app for its targets, in parallel, and learns which address is which app. */
    private function ask(string $token, string $locale): TaskTargets
    {
        $urls = Settings::taskUrls();
        $responses = Http::pool(function (Pool $pool) use ($urls, $token, $locale): array {
            $requests = [];
            foreach ($urls as $i => $url) {
                $requests[] = self::request($pool->as('url-'.$i), $token, $locale)->get($url.self::TARGETS_PATH);
            }

            return $requests;
        });

        $signIn = false;
        $sources = [];
        $apps = [];
        foreach ($urls as $i => $url) {
            $response = $responses['url-'.$i] ?? null;
            $state = self::state($response);
            $fallback = $this->nameForUrl($url);
            if ($state === self::SIGN_IN) {
                $signIn = true;

                continue;
            }
            if ($state !== self::OK) {
                if ($state === self::UNREACHABLE) {
                    Log::warning('An app that takes tasks did not give its targets.', ['url' => $url, 'status' => $response instanceof Response ? $response->status() : null]);
                }
                $sources[] = new TaskSource(null, $fallback, $state);

                continue;
            }
            /** @var Response $response */
            $parsed = self::parseTargets($response->json());
            if ($parsed === null) {
                Log::warning('The targets answer does not have the expected shape.', ['url' => $url]);
                $sources[] = new TaskSource(null, $fallback, self::UNREACHABLE);

                continue;
            }
            // The first address that answers as an app is that app; another one that claims to be it is left out.
            if (isset($apps[$parsed['app']])) {
                Log::warning('Two SUITE_TASK_URLS answer as the same app.', ['url' => $url, 'app' => $parsed['app']]);
                $sources[] = new TaskSource(null, $fallback, self::UNSUPPORTED);

                continue;
            }
            $apps[$parsed['app']] = ['url' => $url, 'name' => $parsed['name']];
            $sources[] = new TaskSource($parsed['app'], $parsed['name'], self::OK, $parsed['targets']);
        }
        if ($apps !== []) {
            Cache::put(self::APPS_CACHE, array_merge($this->known(), $apps), now()->addDay());
        }

        return new TaskTargets($signIn, $sources);
    }

    /**
     * The apps learned from earlier answers whose address is still configured.
     *
     * @return array<string, array{url: string, name: string}>
     */
    private function known(): array
    {
        $cached = Cache::get(self::APPS_CACHE);
        $urls = Settings::taskUrls();
        $known = [];
        foreach (is_array($cached) ? $cached : [] as $app => $entry) {
            if (is_string($app) && is_array($entry) && is_string($entry['url'] ?? null) && is_string($entry['name'] ?? null) && in_array($entry['url'], $urls, true)) {
                $known[$app] = ['url' => $entry['url'], 'name' => $entry['name']];
            }
        }

        return $known;
    }

    /** The JSP-IT app of the id, or the name that another app last gave itself. */
    private function name(string $app): string
    {
        return SuiteApps::name($app, $this->known()[$app]['name'] ?? '');
    }

    /** A name for a configured address: the app that answered there, else the JSP-IT app its host names, else the host. */
    private function nameForUrl(string $url): string
    {
        foreach ($this->known() as $app => $entry) {
            if ($entry['url'] === $url) {
                return SuiteApps::name($app, $entry['name']);
            }
        }
        $host = (string) parse_url($url, PHP_URL_HOST);
        $name = SuiteApps::name($host);

        return $name !== $host ? $name : ($host !== '' ? $host : $url);
    }

    /**
     * Records the task on the contract. The same task again (a repeated key) keeps the time, person and status of the
     * first sending; a new task there (the old one was deleted) replaces the record.
     */
    private function remember(Contract $contract, Deadline $deadline, string $app, string $name, string $id, string $title, ?string $url, User $user): DeadlineTask
    {
        $find = fn () => DeadlineTask::query()->where('contract_id', $contract->id)->where('deadline_type', $deadline->type->value)
            ->where('deadline_on', $deadline->date->toDateString())->where('app', $app)->first();
        $row = $find() ?? new DeadlineTask;
        if (! $row->exists || $row->task_id !== $id) {
            $row->forceFill([
                'contract_id' => $contract->id, 'deadline_type' => $deadline->type, 'deadline_on' => $deadline->date, 'app' => $app,
                'task_id' => $id, 'task_status' => null, 'task_done_at' => null, 'status_checked_at' => null, 'done_applied' => false,
                'sent_by' => $user->id, 'sent_at' => now(), 'demo' => false,
            ]);
        }
        $row->forceFill(['app_name' => $name, 'task_title' => $title, 'task_url' => $url]);
        try {
            $row->save();
        } catch (UniqueConstraintViolationException) {
            // The same deadline sent at the same time from another request: that one kept it.
            $row = $find() ?? $row;
        }

        return $row;
    }

    /**
     * The request body of POST /api/suite/tasks for the deadline, in the person's language.
     *
     * @return array{target: string, title: string, detail: string, due: string|null, assignee: string|null, source: array{app: string, title: string, url: string}}
     */
    public static function body(Contract $contract, Deadline $deadline, string $target): array
    {
        $type = $deadline->type->value;
        $title = trim((string) __('tasks.task.title.'.$type, ['title' => $contract->title]));
        $short = self::shorten($title, self::TITLE_MAX);
        $detail = implode("\n\n", array_filter([
            $short === $title ? '' : $title,
            (string) __('tasks.task.deadline', ['type' => $deadline->type->label(), 'date' => Format::date($deadline->date), 'help' => (string) __('contracts.show.deadline_help.'.$type)]),
            $contract->partner !== null ? (string) __('tasks.task.partner', ['name' => $contract->partner->name]) : '',
            trim((string) $contract->reference) !== '' ? (string) __('tasks.task.reference', ['reference' => trim((string) $contract->reference)]) : '',
        ], fn (string $part) => $part !== ''));
        $owner = $contract->owner;

        return [
            'target' => $target,
            'title' => $short,
            'detail' => self::shorten($detail, self::DETAIL_MAX),
            // The task endpoints take this century's dates.
            'due' => $deadline->date->year >= 2000 && $deadline->date->year < 2100 ? $deadline->date->toDateString() : null,
            // The owner is responsible for the deadlines; without an active owner the task goes to the sender.
            'assignee' => $owner !== null && $owner->is_active && ! $owner->demo ? $owner->email : null,
            'source' => [
                'app' => self::sourceApp(),
                'title' => self::shorten(trim($contract->title), self::SOURCE_TITLE_MAX),
                'url' => Settings::baseUrl().route('contracts.show', $contract, false),
            ],
        ];
    }

    /** `<app>:deadline:<contract>:<type>:<date>:<target app>`, or a hash of it when that is longer than 80 characters. */
    public static function idempotencyKey(Contract $contract, Deadline $deadline, string $app): string
    {
        $key = self::sourceApp().':deadline:'.$contract->id.':'.self::key($deadline).':'.$app;

        return strlen($key) <= 80 ? $key : self::sourceApp().':deadline:'.substr(hash('sha256', $key), 0, 40);
    }

    /** This app's id for the other apps: the client id when it is a valid app id. */
    private static function sourceApp(): string
    {
        $id = Settings::clientId();

        return preg_match(self::APP, $id) === 1 ? $id : 'contract-reminder';
    }

    /** What an answer's status means. */
    public static function state(mixed $response): string
    {
        if (! $response instanceof Response) {
            return self::UNREACHABLE;
        }

        return match (true) {
            in_array($response->status(), [200, 201], true) => self::OK,
            $response->status() === 401 => self::SIGN_IN,
            $response->status() === 403 => self::FORBIDDEN,
            in_array($response->status(), [404, 405], true) => self::UNSUPPORTED,
            default => self::UNREACHABLE,
        };
    }

    /**
     * A targets answer, or null when its shape is wrong. Targets of a wrong shape are left out.
     *
     * @return array{app: string, name: string, targets: list<array{id: string, title: string, detail: string}>}|null
     */
    public static function parseTargets(mixed $json): ?array
    {
        if (! is_array($json) || ($json['contract'] ?? null) !== 1 || ! is_string($json['app'] ?? null) || preg_match(self::APP, $json['app']) !== 1
            || ! is_array($json['targets'] ?? null) || ! array_is_list($json['targets'])) {
            return null;
        }
        $name = self::text($json['name'] ?? null, 100);
        $targets = [];
        $seen = [];
        foreach (array_slice($json['targets'], 0, self::MAX_TARGETS) as $target) {
            if (! is_array($target) || ! is_string($target['id'] ?? null) || preg_match(self::ID, $target['id']) !== 1 || isset($seen[$target['id']])) {
                continue;
            }
            $title = self::plain($target['title'] ?? null, 300);
            $detail = ($target['detail'] ?? null) === null ? '' : self::plain($target['detail'], 500);
            if ($title === null || $title === '' || $detail === null) {
                continue;
            }
            $seen[$target['id']] = true;
            $targets[] = ['id' => $target['id'], 'title' => $title, 'detail' => $detail];
        }

        return ['app' => $json['app'], 'name' => SuiteApps::name($json['app'], (string) $name), 'targets' => $targets];
    }

    /**
     * The created task in a task answer, or null when its shape is wrong. A title that does not fit is left out, and
     * an address that is not http or https too.
     *
     * @return array{id: string, title: string|null, url: string|null}|null
     */
    public static function parseTask(mixed $json, string $app): ?array
    {
        if (! is_array($json) || ($json['contract'] ?? null) !== 1 || ($json['app'] ?? null) !== $app || ! is_array($json['task'] ?? null)) {
            return null;
        }
        $id = $json['task']['id'] ?? null;
        if (is_int($id) && $id > 0) {
            $id = (string) $id;
        }
        if (! is_string($id) || preg_match(self::ID, $id) !== 1) {
            return null;
        }
        $title = self::text($json['task']['title'] ?? null, 200);

        return ['id' => $id, 'title' => $title !== '' ? $title : null, 'url' => Directory::webAddress($json['task']['url'] ?? null)];
    }

    /**
     * A task status answer, by task id, or null when its shape is wrong. Tasks of a wrong shape are left out; `doneAt`
     * is kept only for a done task, in the application's time zone.
     *
     * @return array<string, array{status: string, doneAt: CarbonImmutable|null, title: string|null, url: string|null}>|null
     */
    public static function parseStatuses(mixed $json, string $app): ?array
    {
        if (! is_array($json) || ($json['contract'] ?? null) !== 1 || ($json['app'] ?? null) !== $app || ! is_array($json['tasks'] ?? null) || ! array_is_list($json['tasks'])) {
            return null;
        }
        $tasks = [];
        foreach (array_slice($json['tasks'], 0, self::STATUS_BATCH) as $task) {
            if (! is_array($task) || ! is_string($task['id'] ?? null) || preg_match(self::ID, $task['id']) !== 1 || isset($tasks[$task['id']])
                || ! in_array($task['status'] ?? null, DeadlineTask::STATUSES, true)) {
                continue;
            }
            $title = self::text($task['title'] ?? null, 200);
            $tasks[$task['id']] = [
                'status' => $task['status'],
                'doneAt' => $task['status'] === DeadlineTask::DONE ? self::time($task['doneAt'] ?? null) : null,
                'title' => $title !== '' ? $title : null,
                'url' => Directory::webAddress($task['url'] ?? null),
            ];
        }

        return $tasks;
    }

    /** An RFC 3339 time with an offset, in the application's time zone, or null. */
    private static function time(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(\.\d{1,9})?(Z|[+-]\d{2}:\d{2})$/', $value, $m) !== 1) {
            return null;
        }
        try {
            return CarbonImmutable::parse($m[1].substr($m[2], 0, 7).$m[3])->setTimezone((string) config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }

    /** Text of at most $max characters as plain text on one line, or an empty string for anything else. */
    private static function text(mixed $value, int $max): string
    {
        return self::plain($value, $max) ?? '';
    }

    /** Text of at most $max characters as plain text on one line, or null when it is not such text. */
    public static function plain(mixed $value, int $max): ?string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max) {
            return null;
        }

        return trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $value));
    }

    /** The text shortened to $max characters, ending with an ellipsis when it was longer. */
    public static function shorten(string $text, int $max): string
    {
        return mb_strlen($text) <= $max ? $text : rtrim(mb_substr($text, 0, $max - 1)).'…';
    }

    /**
     * A call to another suite app with the person's token: JSON, in their language, 5 seconds at most, without following
     * redirects. Also used for the document endpoints (see App\Documents\SuiteDocuments).
     */
    public static function request(PendingRequest $request, string $token, string $locale): PendingRequest
    {
        return $request->withToken($token)->acceptJson()->withHeaders(['Accept-Language' => $locale])
            ->timeout(self::TIMEOUT)->connectTimeout(self::TIMEOUT)->withoutRedirecting();
    }
}
