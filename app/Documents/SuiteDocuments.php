<?php

namespace App\Documents;

use App\Directory\Directory;
use App\Models\Contract;
use App\Models\TrackedDocument;
use App\Models\User;
use App\Oidc\SessionTokens;
use App\Oidc\Settings;
use App\Support\SuiteApps;
use App\Tasks\SuiteTasks;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Documents that a contract requires, such as the insurance certificate or the licence that a partner must keep valid,
 * added to the app of JSP-IT Business Suite that tracks documents' expiry (SUITE_DOCUMENTS_URL, normally Document
 * Expiry Tracker) through its document endpoints (integration contract 1): where a document can go
 * (GET /api/suite/documents/targets), adding it (POST /api/suite/documents) and how it is doing
 * (GET /api/suite/documents?ids=).
 *
 * The calls are made as for "Send as a task" (App\Tasks\SuiteTasks): from the server with the signed-in person's own
 * access token, 5 seconds at most, without following redirects, and the answers are checked and shown as plain text.
 *
 * Adding is idempotent: the form carries a random key, made when the form is shown and kept when it is sent again, and
 * the Idempotency-Key `contract-reminder:document:<contract>:<form key>` gives the document added the first time. The
 * status is asked when someone who may change the contract opens its page, at most once a minute for each document. A
 * document's status changes with time (valid, expiring, expired), so it is asked as long as the document is linked.
 */
final class SuiteDocuments
{
    public const TARGETS_PATH = '/api/suite/documents/targets';

    public const DOCUMENTS_PATH = '/api/suite/documents';

    /** The app that normally tracks documents; it names the feature before the app has answered. */
    public const DEFAULT_APP = 'document-expiry-tracker';

    /** Each document is asked about at most once in this many seconds. */
    public const STATUS_INTERVAL = 60;

    /** At most this many document ids in one status request, as the contract allows. */
    public const STATUS_BATCH = 50;

    /** At most this many documents of a contract are asked about when its page is opened. */
    public const MAX_REFRESH = 100;

    /** The longest title, identifier and holder the document endpoints take. */
    public const FIELD_MAX = 200;

    public const SOURCE_TITLE_MAX = 200;

    /** The random key of the form: 20 lowercase letters and digits. */
    public const FORM_KEY = '/^[a-z0-9]{20}$/';

    /** The other app did not accept the details. */
    public const REJECTED = 'rejected';

    /** The form was sent earlier with other details (the key was used for another document). */
    public const REUSED = 'reused';

    private const ID = '/^[A-Za-z0-9_.:-]{1,80}$/';

    private const APP = '/^[a-z0-9-]{1,40}$/';

    public function __construct(private readonly SessionTokens $tokens) {}

    /** "Add a document" is available: SUITE_DOCUMENTS_URL is set and single sign-on is on. */
    public static function enabled(): bool
    {
        return Settings::documentsEnabled();
    }

    /** Whether the person may add documents of the contract: they may change it and it is not archived. */
    public static function allowed(User $user, Contract $contract): bool
    {
        return self::enabled() && ! $contract->isArchived() && Gate::forUser($user)->allows('update', $contract);
    }

    /** The name of the app that tracks documents, before it has answered. */
    public static function appName(): string
    {
        return SuiteApps::name(self::DEFAULT_APP);
    }

    /** A new random key for the form. */
    public static function newFormKey(): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $key = '';
        for ($i = 0; $i < 20; $i++) {
            $key .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $key;
    }

    /** Asks the app where the person can add a document. */
    public function targets(Request $request): DocumentTargets
    {
        $token = $this->tokens->accessToken($request);
        if ($token === null) {
            return new DocumentTargets(SuiteTasks::SIGN_IN, self::appName());
        }
        try {
            $response = SuiteTasks::request(Http::withOptions([]), $token, app()->getLocale())->get(Settings::documentsUrl().self::TARGETS_PATH);
        } catch (Throwable $e) {
            Log::warning('The app that tracks documents is not reachable.', ['error' => $e::class]);

            return new DocumentTargets(SuiteTasks::UNREACHABLE, self::appName());
        }
        $state = SuiteTasks::state($response);
        if ($state !== SuiteTasks::OK) {
            if ($state === SuiteTasks::UNREACHABLE) {
                Log::warning('The app that tracks documents did not give its targets.', ['status' => $response->status()]);
            }

            return new DocumentTargets($state, self::appName());
        }
        $parsed = SuiteTasks::parseTargets($response->json());
        if ($parsed === null) {
            Log::warning('The document targets answer does not have the expected shape.');

            return new DocumentTargets(SuiteTasks::UNREACHABLE, self::appName());
        }

        return new DocumentTargets(SuiteTasks::OK, $parsed['name'], $parsed['targets']);
    }

    /**
     * Adds the document to the app and links it to the contract. Answers the state (OK or why not), the problems the
     * app found in the details and, when added, the record.
     *
     * @param  array{target: string, title: string, identifier: string, owner: string, expiry: string|null, key: string}  $input
     * @return array{state: string, document: TrackedDocument|null, issues: list<string>}
     */
    public function add(Request $request, Contract $contract, array $input): array
    {
        $fail = fn (string $state, string ...$issues) => ['state' => $state, 'document' => null, 'issues' => array_values($issues)];
        $token = $this->tokens->accessToken($request);
        if ($token === null) {
            return $fail(SuiteTasks::SIGN_IN);
        }
        $body = self::body($contract, $input);
        try {
            $response = SuiteTasks::request(Http::withOptions([]), $token, app()->getLocale())
                ->withHeaders(['Idempotency-Key' => self::idempotencyKey($contract, $input['key'])])
                ->post(Settings::documentsUrl().self::DOCUMENTS_PATH, $body);
        } catch (Throwable $e) {
            Log::warning('The app that tracks documents is not reachable.', ['error' => $e::class]);

            return $fail(SuiteTasks::UNREACHABLE);
        }
        $error = $response->json('error');
        // The targets answer showed that the endpoint is there, so not_found means that the category is gone.
        if ($response->status() === 404 && $error === 'not_found') {
            return $fail(SuiteTasks::NOT_FOUND);
        }
        if ($response->status() === 400 && $error === 'validation') {
            return $fail(self::REJECTED, ...self::issues($response->json('issues')));
        }
        if ($response->status() === 422 && $error === 'idempotency_key_reused') {
            return $fail(self::REUSED);
        }
        $state = SuiteTasks::state($response);
        if ($state !== SuiteTasks::OK) {
            if ($state === SuiteTasks::UNREACHABLE) {
                Log::warning('The app that tracks documents answered the document.', ['status' => $response->status()]);
            }

            return $fail($state);
        }
        $document = self::parseDocument($response->json());
        if ($document === null) {
            Log::warning('The document answer does not have the expected shape.');

            return $fail(SuiteTasks::UNREACHABLE);
        }

        /** @var User $user */
        $user = $request->user();
        $record = $this->remember($contract, $document, $body['title'], self::idempotencyKey($contract, $input['key']), $user);

        return ['state' => SuiteTasks::OK, 'document' => $record, 'issues' => []];
    }

    /**
     * Asks the app how the contract's documents are doing and records it, for a person who may change the contract and
     * has a single sign-on token: only documents that were not asked about in the last minute, 50 in a request. A
     * document the app no longer gives (deleted, or not visible to the person) keeps what was known. Never fails for
     * the other app.
     */
    public function refresh(Request $request, Contract $contract): void
    {
        $user = $request->user();
        if (! self::enabled() || ! $user instanceof User || ! SessionTokens::has($request) || ! Gate::forUser($user)->allows('update', $contract)) {
            return;
        }
        $rows = $contract->trackedDocuments()->where('demo', false)
            ->where(fn ($q) => $q->whereNull('status_checked_at')->orWhere('status_checked_at', '<=', now()->subSeconds(self::STATUS_INTERVAL)))
            ->orderByDesc('added_at')->orderByDesc('id')->limit(self::MAX_REFRESH)->get()
            ->filter(fn (TrackedDocument $row) => preg_match(self::ID, $row->document_id) === 1)->values();
        if ($rows->isEmpty()) {
            return;
        }
        $token = $this->tokens->accessToken($request);
        if ($token === null) {
            return;
        }
        $locale = app()->getLocale();
        $url = Settings::documentsUrl();
        // Whatever the answers, each document waits a minute before it is asked about again.
        TrackedDocument::query()->whereKey($rows->modelKeys())->update(['status_checked_at' => now()]);

        $batches = [];
        foreach ($rows->groupBy('app') as $app => $list) {
            foreach ($list->chunk(self::STATUS_BATCH) as $chunk) {
                $batches[] = ['app' => (string) $app, 'rows' => $chunk->values()];
            }
        }
        $responses = Http::pool(function (Pool $pool) use ($batches, $token, $locale, $url): array {
            $requests = [];
            foreach ($batches as $i => $batch) {
                $ids = $batch['rows']->pluck('document_id')->unique()->implode(',');
                $requests[] = SuiteTasks::request($pool->as('batch-'.$i), $token, $locale)->get($url.self::DOCUMENTS_PATH, ['ids' => $ids]);
            }

            return $requests;
        });

        foreach ($batches as $i => $batch) {
            $response = $responses['batch-'.$i] ?? null;
            if (SuiteTasks::state($response) !== SuiteTasks::OK) {
                continue;
            }
            /** @var Response $response */
            $documents = self::parseDocuments($response->json(), $batch['app']);
            if ($documents === null) {
                Log::warning('The document status answer does not have the expected shape.', ['app' => $batch['app']]);

                continue;
            }
            foreach ($batch['rows'] as $row) {
                /** @var TrackedDocument $row */
                $document = $documents[$row->document_id] ?? null;
                if ($document === null) {
                    continue;
                }
                $row->forceFill(['status' => $document['status'], 'expiry_on' => $document['expiry'], 'renewed_on' => $document['renewed']]);
                // The title and address as the app gives them now; one that does not fit keeps the earlier one.
                if ($document['title'] !== null) {
                    $row->title = $document['title'];
                }
                if ($document['url'] !== null) {
                    $row->url = $document['url'];
                }
                $row->save();
            }
        }
    }

    /**
     * Links the document to the contract. The same document again (a form sent twice) keeps the time and person of
     * the first time.
     *
     * @param  array{app: string, id: string, title: string|null, url: string|null, status: string|null, expiry: string|null, renewed: string|null}  $document
     */
    private function remember(Contract $contract, array $document, string $title, string $key, User $user): TrackedDocument
    {
        $find = fn () => TrackedDocument::query()->where('contract_id', $contract->id)
            ->where(fn ($q) => $q->where('idempotency_key', $key)->orWhere(fn ($q) => $q->where('app', $document['app'])->where('document_id', $document['id'])))
            ->first();
        $row = $find() ?? new TrackedDocument;
        if (! $row->exists) {
            $row->forceFill(['contract_id' => $contract->id, 'idempotency_key' => $key, 'added_by' => $user->id, 'added_at' => now(), 'demo' => false]);
        }
        $row->forceFill([
            'app' => $document['app'], 'document_id' => $document['id'], 'title' => $document['title'] ?? $title, 'url' => $document['url'],
            'status' => $document['status'], 'expiry_on' => $document['expiry'], 'renewed_on' => $document['renewed'], 'status_checked_at' => now(),
        ]);
        try {
            $row->save();
        } catch (UniqueConstraintViolationException) {
            // The same form sent at the same time from another request: that one kept it.
            $row = $find() ?? $row;
        }

        return $row;
    }

    /**
     * The request body of POST /api/suite/documents.
     *
     * @param  array{target: string, title: string, identifier: string, owner: string, expiry: string|null, key: string}  $input
     * @return array{target: string, title: string, identifier: string, owner: string, expiryDate: string|null, responsible: string|null, source: array{app: string, title: string, url: string}}
     */
    public static function body(Contract $contract, array $input): array
    {
        $owner = $contract->owner;

        return [
            'target' => $input['target'],
            'title' => $input['title'],
            'identifier' => $input['identifier'],
            'owner' => $input['owner'],
            'expiryDate' => $input['expiry'],
            // The contract's owner is responsible for what it requires; without an active owner the document goes to the sender.
            'responsible' => $owner !== null && $owner->is_active && ! $owner->demo ? $owner->email : null,
            'source' => [
                'app' => self::sourceApp(),
                'title' => SuiteTasks::shorten(trim($contract->title), self::SOURCE_TITLE_MAX),
                'url' => Settings::baseUrl().route('contracts.show', $contract, false),
            ],
        ];
    }

    /** `<app>:document:<contract>:<form key>`, or with a hash of it when that is longer than 80 characters. */
    public static function idempotencyKey(Contract $contract, string $formKey): string
    {
        $key = self::sourceApp().':document:'.$contract->id.':'.$formKey;

        return strlen($key) <= 80 ? $key : substr(self::sourceApp(), 0, 20).':document:'.substr(hash('sha256', $key), 0, 40);
    }

    /** This app's id for the other apps: the client id when it is a valid app id (at most 40 characters). */
    private static function sourceApp(): string
    {
        $id = Settings::clientId();

        return preg_match(self::APP, $id) === 1 ? $id : 'contract-reminder';
    }

    /**
     * The document in an answer of POST, or null when its shape is wrong. A title that does not fit is left out, and an
     * address that is not http or https too; an unknown status or a date that is not a date is unknown.
     *
     * @return array{app: string, id: string, title: string|null, url: string|null, status: string|null, expiry: string|null, renewed: string|null}|null
     */
    public static function parseDocument(mixed $json): ?array
    {
        if (! is_array($json) || ($json['contract'] ?? null) !== 1 || ! is_string($json['app'] ?? null) || preg_match(self::APP, $json['app']) !== 1) {
            return null;
        }

        return self::document($json['document'] ?? null, $json['app']);
    }

    /**
     * A document status answer, by document id, or null when its shape is wrong. Documents of a wrong shape are left out.
     *
     * @return array<string, array{app: string, id: string, title: string|null, url: string|null, status: string|null, expiry: string|null, renewed: string|null}>|null
     */
    public static function parseDocuments(mixed $json, string $app): ?array
    {
        if (! is_array($json) || ($json['contract'] ?? null) !== 1 || ($json['app'] ?? null) !== $app || ! is_array($json['documents'] ?? null) || ! array_is_list($json['documents'])) {
            return null;
        }
        $documents = [];
        foreach (array_slice($json['documents'], 0, self::STATUS_BATCH) as $item) {
            $document = self::document($item, $app);
            if ($document !== null && ! isset($documents[$document['id']])) {
                $documents[$document['id']] = $document;
            }
        }

        return $documents;
    }

    /** @return array{app: string, id: string, title: string|null, url: string|null, status: string|null, expiry: string|null, renewed: string|null}|null */
    private static function document(mixed $document, string $app): ?array
    {
        if (! is_array($document)) {
            return null;
        }
        $id = $document['id'] ?? null;
        if (is_int($id) && $id > 0) {
            $id = (string) $id;
        }
        if (! is_string($id) || preg_match(self::ID, $id) !== 1) {
            return null;
        }
        $title = SuiteTasks::plain($document['title'] ?? null, self::FIELD_MAX);
        $status = $document['status'] ?? null;

        return [
            'app' => $app,
            'id' => $id,
            'title' => $title !== null && $title !== '' ? $title : null,
            'url' => Directory::webAddress($document['url'] ?? null),
            'status' => in_array($status, TrackedDocument::STATUSES, true) ? $status : null,
            'expiry' => self::date($document['expiryDate'] ?? null),
            'renewed' => self::date($document['renewedOn'] ?? null),
        ];
    }

    /** A YYYY-MM-DD date from 1900 to 2199, or null. */
    private static function date(mixed $value): ?string
    {
        if (! is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            || $value < '1900-01-01' || $value > '2199-12-31') {
            return null;
        }

        return $value;
    }

    /**
     * The messages of the problems the other app found, as plain text: at most five.
     *
     * @return list<string>
     */
    private static function issues(mixed $issues): array
    {
        $messages = [];
        foreach (is_array($issues) && array_is_list($issues) ? array_slice($issues, 0, 20) : [] as $issue) {
            $message = is_array($issue) ? SuiteTasks::plain($issue['message'] ?? null, 300) : null;
            if ($message !== null && $message !== '' && ! in_array($message, $messages, true)) {
                $messages[] = $message;
            }
        }

        return array_slice($messages, 0, 5);
    }
}
