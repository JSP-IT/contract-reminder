<?php

namespace App\Directory;

use App\Oidc\SessionTokens;
use App\Oidc\Settings;
use App\Support\SuiteApps;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Searches the directories of the apps in SUITE_DIRECTORY_URL (GET /api/suite/directory, Business Suite integration
 * contract 1), normally the customers of Customer Management and Quotation Calculator, from the server with the signed-in
 * person's own access token. The apps are asked at the same time, each for 5 seconds at most, redirects are not followed,
 * and one that fails does not hide the others. Each app applies the person's own role there. The answers are not
 * trusted: the size, the contract, the types and lengths are checked, entries that do not fit are left out, and only
 * http and https addresses are kept.
 */
final class Directory
{
    public const PATH = '/api/suite/directory';

    /** Seconds to wait for the other app. */
    public const TIMEOUT = 5;

    public const MAX_QUERY = 100;

    public const LIMIT = 20;

    /** The most entries read from one answer: the endpoint's own maximum. */
    public const MAX_ENTRIES = 50;

    /** The largest answer that is read, in bytes. */
    public const MAX_BYTES = 1024 * 1024;

    private const ID = '/^[A-Za-z0-9_.:-]{1,80}$/';

    private const APP = '/^[a-z0-9-]{1,40}$/';

    public function __construct(private readonly SessionTokens $tokens) {}

    /** The search is available: SUITE_DIRECTORY_URL is set and single sign-on is on. */
    public static function enabled(): bool
    {
        return Settings::directoryEnabled();
    }

    public function search(Request $request, string $query, string $locale): DirectoryAnswers
    {
        return $this->ask($request, ['q' => mb_substr(trim($query), 0, self::MAX_QUERY), 'limit' => self::LIMIT], $locale);
    }

    /**
     * The details that the app $app has now for its record $id: one entry, or why there is none. An archived record is
     * given too, and one that was merged into another gives the remaining one.
     */
    public function current(Request $request, string $app, string $id, string $locale): DirectoryResult
    {
        $answers = $this->ask($request, ['ids' => $id], $locale);
        foreach ($answers->ok() as $result) {
            if ($result->app !== $app) {
                continue;
            }
            $asked = array_values(array_filter($result->entries, fn (DirectoryEntry $e) => $e->id === $id || in_array($id, $e->mergedFrom, true)));

            return match (true) {
                // An older version does not know `ids` and answers with other records.
                count($asked) !== count($result->entries) => DirectoryResult::of(DirectoryResult::UNSUPPORTED),
                $asked === [] => DirectoryResult::of(DirectoryResult::GONE),
                default => $result,
            };
        }

        return DirectoryResult::of((new DirectoryAnswers(array_values(array_filter($answers->results, fn (DirectoryResult $r) => ! $r->ok()))))->problem()
            ?? DirectoryResult::UNSUPPORTED);
    }

    /** @param array<string, string|int> $query */
    private function ask(Request $request, array $query, string $locale): DirectoryAnswers
    {
        if (! self::enabled()) {
            return new DirectoryAnswers([DirectoryResult::of(DirectoryResult::UNSUPPORTED)]);
        }
        $token = $this->tokens->accessToken($request);
        if ($token === null) {
            return new DirectoryAnswers([DirectoryResult::of(DirectoryResult::SIGN_IN)]);
        }
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (string $url) => $pool->withToken($token)->acceptJson()->withHeaders(['Accept-Language' => $locale])
                ->timeout(self::TIMEOUT)->connectTimeout(self::TIMEOUT)->withoutRedirecting()
                ->withOptions(['progress' => function (int $size, int $read): void {
                    if (max($size, $read) > self::MAX_BYTES) {
                        throw new RuntimeException('The answer is too large.');
                    }
                }])
                ->get($url.self::PATH, $query),
            Settings::directoryUrls(),
        ));

        return new DirectoryAnswers(array_map(self::result(...), array_values($responses)));
    }

    /** The result of an answer: the entries, or the failure that its status means. */
    public static function result(mixed $response): DirectoryResult
    {
        if (! $response instanceof Response) {
            Log::warning('A directory app is not reachable.', ['error' => is_object($response) ? $response::class : gettype($response)]);

            return DirectoryResult::of(DirectoryResult::UNREACHABLE);
        }
        $state = match (true) {
            $response->status() === 200 => DirectoryResult::OK,
            // The token was just checked or renewed, so the other app most likely does not know the person; which app
            // that is cannot be told from the address, so the person is told both.
            $response->status() === 401 => DirectoryResult::SIGN_IN,
            $response->status() === 403 => DirectoryResult::FORBIDDEN,
            in_array($response->status(), [404, 405], true) => DirectoryResult::UNSUPPORTED,
            default => DirectoryResult::UNREACHABLE,
        };
        if ($state !== DirectoryResult::OK) {
            if ($state === DirectoryResult::UNREACHABLE) {
                Log::warning('The directory app answered the search.', ['status' => $response->status()]);
            }

            return DirectoryResult::of($state);
        }

        $result = strlen($response->body()) > self::MAX_BYTES ? null : self::parse($response->json());
        if ($result === null) {
            Log::warning('The directory answer does not have the expected shape.');

            return DirectoryResult::of(DirectoryResult::UNREACHABLE);
        }

        return $result;
    }

    /** A directory answer (contract 1), or null when the answer as a whole is not one. */
    public static function parse(mixed $json): ?DirectoryResult
    {
        if (! is_array($json) || ($json['contract'] ?? null) !== 1 || ! is_string($json['app'] ?? null)
            || preg_match(self::APP, $json['app']) !== 1 || ! is_array($json['items'] ?? null) || ! array_is_list($json['items'])) {
            return null;
        }
        $app = $json['app'];
        $name = self::text($json['name'] ?? null, 100);
        $entries = [];
        foreach (array_slice($json['items'], 0, self::MAX_ENTRIES) as $item) {
            $entry = self::entry($item);
            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return new DirectoryResult(DirectoryResult::OK, $app, SuiteApps::name($app, (string) $name), $entries);
    }

    private static function entry(mixed $item): ?DirectoryEntry
    {
        if (! is_array($item)) {
            return null;
        }
        $id = $item['id'] ?? null;
        $name = self::text($item['name'] ?? null, 200);
        $url = self::webAddress($item['url'] ?? null);
        if (! is_string($id) || preg_match(self::ID, $id) !== 1 || $name === '' || $url === null) {
            return null;
        }

        return new DirectoryEntry(
            $id,
            $name,
            self::text($item['businessId'] ?? null, 50),
            self::text($item['contactPerson'] ?? null, 150),
            self::text($item['email'] ?? null, 255),
            self::text($item['phone'] ?? null, 50),
            self::lines($item['address'] ?? null, 500),
            $url,
            ($item['archived'] ?? null) === true,
            array_values(array_filter(
                is_array($item['mergedFrom'] ?? null) ? $item['mergedFrom'] : [],
                fn (mixed $from) => is_string($from) && preg_match(self::ID, $from) === 1,
            )),
        );
    }

    /** Text of at most $max characters as plain text on one line, or an empty string for anything else. */
    private static function text(mixed $value, int $max): string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max) {
            return '';
        }

        return trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $value));
    }

    /** An address keeps its lines; each line is plain text, and empty lines are dropped. */
    private static function lines(mixed $value, int $max): string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max) {
            return '';
        }
        $lines = array_map(fn (string $line) => self::text($line, $max), preg_split('/\R/u', $value) ?: []);

        return implode("\n", array_values(array_filter($lines, fn (string $line) => $line !== '')));
    }

    /** An absolute http or https address of at most 500 characters, or null. */
    public static function webAddress(mixed $url): ?string
    {
        if (! is_string($url) || mb_strlen($url) > 500 || preg_match('/[\s<>"\\\\]/', $url) === 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) ? $url : null;
    }
}
