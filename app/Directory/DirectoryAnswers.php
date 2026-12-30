<?php

namespace App\Directory;

/** What the apps in SUITE_DIRECTORY_URL answered to a search, one result for each, in the order of the setting. */
final readonly class DirectoryAnswers
{
    /** @param list<DirectoryResult> $results */
    public function __construct(public array $results) {}

    /** @return list<DirectoryResult> The apps that answered. */
    public function ok(): array
    {
        return array_values(array_filter($this->results, fn (DirectoryResult $result) => $result->ok()));
    }

    /**
     * What the person should know about the apps that did not answer, or null. One where they have no role, or that has
     * no directory, is left out without a word when another one answers.
     */
    public function problem(): ?string
    {
        $states = array_map(fn (DirectoryResult $result) => $result->state, $this->results);
        $told = [DirectoryResult::SIGN_IN, DirectoryResult::UNREACHABLE];
        if ($this->ok() === []) {
            array_push($told, DirectoryResult::FORBIDDEN, DirectoryResult::UNSUPPORTED);
        }

        return array_values(array_intersect($told, $states))[0] ?? null;
    }

    /** The result that has the entry: that of the app, or any app's when $app is null. */
    public function with(?string $app, string $id): ?DirectoryResult
    {
        foreach ($this->ok() as $result) {
            if (($app === null || $result->app === $app) && $result->find($id) !== null) {
                return $result;
            }
        }

        return null;
    }
}
