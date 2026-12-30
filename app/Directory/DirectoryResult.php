<?php

namespace App\Directory;

/** What came of a search in another app's directory: the entries, or why there are none. */
final readonly class DirectoryResult
{
    public const OK = 'ok';

    /** The session has no usable tokens, or the other app did not accept the token: sign in again. */
    public const SIGN_IN = 'sign_in';

    /** The person has no role in the other app. */
    public const FORBIDDEN = 'forbidden';

    /** The other app's version has no directory. */
    public const UNSUPPORTED = 'unsupported';

    /** The other app did not answer, or answered something else than a directory. */
    public const UNREACHABLE = 'unreachable';

    /** The other app has no such record any more, or the person may not see it. */
    public const GONE = 'gone';

    /** @param list<DirectoryEntry> $entries */
    public function __construct(public string $state, public string $app = '', public string $appName = '', public array $entries = []) {}

    public static function of(string $state): self
    {
        return new self($state);
    }

    public function ok(): bool
    {
        return $this->state === self::OK;
    }

    /** The entry with the id, or null. */
    public function find(string $id): ?DirectoryEntry
    {
        foreach ($this->entries as $entry) {
            if ($entry->id === $id) {
                return $entry;
            }
        }

        return null;
    }
}
